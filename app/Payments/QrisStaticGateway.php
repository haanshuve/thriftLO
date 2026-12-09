<?php

namespace App\Payments;

use App\Models\Booking;
use App\Models\Order;
use App\Models\QrisPayment;
use App\Models\SubscriptionPayment;
use App\Services\Qris\InvalidQrisPayload;
use App\Services\Qris\StaticToDynamic;

/*
 * QRIS statis merchant (GoPay Merchant). Tidak ada API dan tidak ada webhook: tagihan = baris
 * qris_payments berstatus pending, lunas setelah admin menyetujui bukti bayar (QrisPayment::approve,
 * yang memakai Booking::markFeePaid seperti webhook Midtrans). Dipakai untuk biaya booking COD,
 * langganan penjual, dan pesanan Kirim.
 */
class QrisStaticGateway implements BookingFeeGateway, SubscriptionChargeGateway, OrderChargeGateway
{
    public function isSimulation(): bool
    {
        return false;
    }

    public function createQrisCharge(Booking $booking): QrisCharge
    {
        return $this->charge($booking);
    }

    public function createSubscriptionCharge(SubscriptionPayment $payment): QrisCharge
    {
        return $this->charge($payment);
    }

    // Pesanan Kirim: nominal = harga barang + ongkir (+ kode unik)
    public function createOrderCharge(Order $order): QrisCharge
    {
        return $this->charge($order);
    }

    private function charge(Booking|SubscriptionPayment|Order $payable): QrisCharge
    {
        $mode = self::mode();

        if ($mode === QrisPayment::MODE_DYNAMIC) {
            try {
                StaticToDynamic::validate((string) config('payment.qris_static.payload'));
            } catch (InvalidQrisPayload $e) {
                // Pesan InvalidQrisPayload tidak pernah memuat isi payload
                throw new PaymentException('QRIS_STATIC_PAYLOAD tidak valid: ' . $e->getMessage(), 0, $e);
            }
        } elseif (self::staticImagePath() === null) {
            throw new PaymentException('QRIS_MODE=static_unique tapi file QRIS_STATIC_IMAGE tidak ditemukan.');
        }

        $expiresAt = now()->addHours(max(1, (int) config('payment.qris_static.expire_hours')));
        QrisPayment::open($payable, $mode, self::usesUniqueCode(), $expiresAt);

        return new QrisCharge(QrisPayment::BOOKING_QR_MARKER, $expiresAt);
    }

    /** @throws PaymentException kalau QRIS_MODE tidak dikenal */
    public static function mode(): string
    {
        $mode = (string) config('payment.qris_static.mode');
        if (!in_array($mode, QrisPayment::MODES, true)) {
            throw new PaymentException("QRIS_MODE \"{$mode}\" tidak dikenal. Isi dynamic atau static_unique.");
        }

        return $mode;
    }

    // static_unique hanya bisa dicocokkan lewat nominal, jadi kode unik selalu dipakai di mode itu
    public static function usesUniqueCode(): bool
    {
        return (bool) config('payment.qris_static.unique_code')
            || config('payment.qris_static.mode') === QrisPayment::MODE_STATIC_UNIQUE;
    }

    // Path absolut gambar QR statis asli, atau null kalau tidak diisi/tidak ada
    public static function staticImagePath(): ?string
    {
        $path = trim((string) config('payment.qris_static.image'));
        if ($path === '') {
            return null;
        }

        $isAbsolute = str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
        $full = $isAbsolute ? $path : base_path($path);

        return is_file($full) ? $full : null;
    }
}
