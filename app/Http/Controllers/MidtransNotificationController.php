<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\SubscriptionPayment;
use App\Payments\MidtransSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/*
 * Webhook notifikasi Midtrans untuk biaya booking COD. Rute publik tanpa CSRF; keasliannya dijamin
 * signature_key. Idempotent: Midtrans bisa mengirim notifikasi yang sama berkali-kali, dan transisi
 * status di Booking hanya terjadi sekali (baris dikunci, status awal dicek ulang).
 * Respons 2xx = notifikasi diterima (Midtrans berhenti mengirim ulang).
 * Isi respons sengaja generik (tidak menyebut alasan penolakan atau status internal booking);
 * detailnya hanya dicatat di log server.
 */
class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // Midtrans mengirim JSON; form-encoded hanya cadangan. Angka JSON (mis. gross_amount 2000.00 tanpa
        // kutip) dikembalikan ke teks aslinya supaya ".00" tidak hilang sebelum signature dihitung.
        $received = $request->json()->all() ?: $request->all();
        $payload = MidtransSignature::normalize($received, (string) $request->getContent());
        $orderId = is_string($payload['order_id'] ?? null) ? $payload['order_id'] : null;

        if (!MidtransSignature::isValid($payload, MidtransSignature::secret())) {
            Log::warning('Notifikasi Midtrans ditolak: signature tidak valid', ['order_id' => $orderId]);
            // TODO(midtrans-signature-debug): log diagnostik SEMENTARA, hapus setelah penyebab ditemukan
            Log::warning('Diagnostik signature Midtrans (sementara)', self::signatureDiagnostics($received, $payload));

            return self::forbidden();
        }

        // Langganan penjual (order_id TL-SUB-...): jalur mark paid yang sama dengan persetujuan admin
        if ($subscription = SubscriptionPayment::where('payment_order_id', $orderId)->first()) {
            return $this->handleSubscription($subscription, $payload);
        }

        $booking = Booking::where('payment_order_id', $orderId)->first();
        if (!$booking) {
            // Mis. tombol "test notification" di dashboard Midtrans
            Log::info('Notifikasi Midtrans untuk order yang tidak dikenal', ['order_id' => $orderId]);

            return self::accepted();
        }

        // Nominal harus persis biaya booking yang ditagihkan
        if ((int) round((float) $payload['gross_amount']) !== (int) $booking->booking_fee) {
            Log::error('Notifikasi Midtrans: nominal tidak sesuai biaya booking', [
                'order_id' => $orderId, 'gross_amount' => $payload['gross_amount'], 'booking_fee' => $booking->booking_fee,
            ]);

            return self::unprocessable();
        }

        $status = (string) ($payload['transaction_status'] ?? '');

        // transaction_status tidak ikut ditandatangani, status_code ikut. Pembayaran sukses dari Midtrans
        // selalu status_code 200, jadi payload pending (201) yang diubah jadi settlement ditolak di sini.
        if (in_array($status, ['settlement', 'capture'], true) && $payload['status_code'] !== '200') {
            Log::warning('Notifikasi Midtrans ditolak: status_code tidak sesuai transaction_status', [
                'order_id' => $orderId, 'transaction_status' => $status, 'status_code' => $payload['status_code'],
            ]);

            return self::unprocessable();
        }

        $result = match (true) {
            $status === 'settlement',
            $status === 'capture' && ($payload['fraud_status'] ?? null) === 'accept' => $booking->markFeePaid(),
            in_array($status, ['expire', 'cancel', 'deny'], true)                       => $booking->failPayment($status) ? 'released' : 'ignored',
            $status === 'failure'                                                        => $booking->failPayment('deny') ? 'released' : 'ignored',
            // pending: QR baru dibuat, belum ada yang berubah. refund: biaya booking tidak pernah dikembalikan.
            default                                                                      => 'ignored',
        };

        if ($result === 'late_forfeited') {
            Log::warning('Settlement Midtrans datang setelah booking dilepas; biaya booking dicatat milik platform', [
                'order_id' => $orderId, 'booking_id' => $booking->id,
            ]);
        }

        Log::info('Notifikasi Midtrans diproses', ['order_id' => $orderId, 'transaction_status' => $status, 'result' => $result]);

        return self::accepted();
    }

    /**
     * TODO(midtrans-signature-debug): SEMENTARA, hapus bersama pemanggilnya setelah penyebab
     * "signature tidak valid" ditemukan.
     * Hanya awalan 10 karakter hash, panjang kunci, dan tanda spasi/kutip di tepi nilai kunci.
     * Kunci dan hash penuh TIDAK PERNAH dicatat.
     *
     * @param array $received payload seperti hasil json_decode (tipe asli)
     * @param array $payload  payload setelah MidtransSignature::normalize (yang dipakai menghitung)
     */
    private static function signatureDiagnostics(array $received, array $payload): array
    {
        $prefix = fn ($value) => is_string($value) ? substr($value, 0, 10) : null;
        $field = fn (string $name) => [
            'value' => is_scalar($payload[$name] ?? null) ? $payload[$name] : null,
            'type_received' => get_debug_type($received[$name] ?? null),
            'type_used' => get_debug_type($payload[$name] ?? null),
        ];
        $signable = is_string($payload['order_id'] ?? null) && is_string($payload['status_code'] ?? null)
            && is_string($payload['gross_amount'] ?? null);
        $expected = fn ($key) => $signable && is_string($key) && $key !== ''
            ? substr(MidtransSignature::make($payload['order_id'], $payload['status_code'], $payload['gross_amount'], $key), 0, 10)
            : null;
        $keyInfo = fn ($key) => [
            'length' => is_string($key) ? strlen($key) : 0,
            'edge_whitespace_or_quote' => is_string($key) && preg_match('/^[\s"\']|[\s"\']$/', $key) === 1,
        ];
        $signatureKey = config('midtrans.signature_key');
        $serverKey = config('midtrans.server_key');

        return [
            'order_id' => $field('order_id'),
            'status_code' => $field('status_code'),
            'gross_amount' => $field('gross_amount'),
            'payload_fields' => array_keys($received),
            'content_type' => request()->header('Content-Type'),
            'received_signature_prefix' => $prefix($received['signature_key'] ?? null),
            'received_signature_length' => is_string($received['signature_key'] ?? null) ? strlen($received['signature_key']) : 0,
            'expected_prefix_with_signature_key' => $expected($signatureKey),
            'expected_prefix_with_server_key' => $expected($serverKey),
            'signature_key' => $keyInfo($signatureKey),
            'server_key' => $keyInfo($serverKey),
        ];
    }

    // Settlement -> SubscriptionPayment::markPaid (idempotent); expire/cancel/deny/failure -> tagihan gagal
    private function handleSubscription(SubscriptionPayment $subscription, array $payload): JsonResponse
    {
        $orderId = $subscription->payment_order_id;

        if ((int) round((float) $payload['gross_amount']) !== (int) $subscription->amount) {
            Log::error('Notifikasi Midtrans: nominal tidak sesuai tagihan langganan', [
                'order_id' => $orderId, 'gross_amount' => $payload['gross_amount'], 'amount' => $subscription->amount,
            ]);

            return self::unprocessable();
        }

        $status = (string) ($payload['transaction_status'] ?? '');

        if (in_array($status, ['settlement', 'capture'], true) && $payload['status_code'] !== '200') {
            Log::warning('Notifikasi Midtrans ditolak: status_code tidak sesuai transaction_status', [
                'order_id' => $orderId, 'transaction_status' => $status, 'status_code' => $payload['status_code'],
            ]);

            return self::unprocessable();
        }

        $result = match (true) {
            $status === 'settlement',
            $status === 'capture' && ($payload['fraud_status'] ?? null) === 'accept' => $subscription->markPaid(),
            in_array($status, ['expire', 'cancel', 'deny'], true)                       => $subscription->fail($status) ? 'failed' : 'ignored',
            $status === 'failure'                                                        => $subscription->fail('deny') ? 'failed' : 'ignored',
            default                                                                      => 'ignored',
        };

        Log::info('Notifikasi Midtrans langganan diproses', ['order_id' => $orderId, 'transaction_status' => $status, 'result' => $result]);

        return self::accepted();
    }

    // Diterima (termasuk notifikasi ganda yang tidak mengubah apa pun): Midtrans berhenti mengirim ulang
    private static function accepted(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    private static function forbidden(): JsonResponse
    {
        return response()->json(['message' => 'Forbidden'], 403);
    }

    private static function unprocessable(): JsonResponse
    {
        return response()->json(['message' => 'Unprocessable'], 422);
    }
}
