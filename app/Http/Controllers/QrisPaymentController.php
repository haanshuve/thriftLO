<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Order;
use App\Models\QrisPayment;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\QrisProofSubmitted;
use App\Payments\QrisStaticGateway;
use App\Support\Notify;
use App\Support\PaymentSuccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// Sisi pemilik tagihan PAYMENT_DRIVER=qris_static (pembeli untuk biaya booking dan pesanan Kirim,
// penjual untuk langganan): unggah bukti bayar, lihat bukti sendiri, gambar QR statis.
class QrisPaymentController extends Controller
{
    public function uploadProof(Request $request, Booking $booking)
    {
        return $this->storeProof($request, $booking->qrisPayment);
    }

    // Tagihan langganan penjual: alur unggah yang sama dengan biaya booking
    public function uploadSubscriptionProof(Request $request, SubscriptionPayment $subscriptionPayment)
    {
        return $this->storeProof($request, $subscriptionPayment->qrisPayment);
    }

    // Pesanan Kirim (harga barang + ongkir): alur unggah yang sama
    public function uploadOrderProof(Request $request, Order $order)
    {
        return $this->storeProof($request, $order->qrisPayment);
    }

    private function storeProof(Request $request, ?QrisPayment $payment)
    {
        abort_unless($payment, 404);
        Gate::authorize('uploadProof', $payment);

        $maxKb = (int) config('payment.qris_static.proof_max_kb');
        $request->validate([
            'bukti' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png', 'max:' . $maxKb],
        ], [
            'bukti.required' => 'Pilih foto/tangkapan layar bukti bayar dulu.',
            'bukti.image'    => 'Bukti bayar harus berupa gambar JPG atau PNG.',
            'bukti.mimes'    => 'Bukti bayar harus berupa gambar JPG atau PNG.',
            'bukti.max'      => 'Ukuran bukti bayar maksimal ' . intdiv($maxKb, 1024) . ' MB.',
            'bukti.uploaded' => 'Bukti bayar gagal diunggah. Pastikan ukurannya maksimal ' . intdiv($maxKb, 1024) . ' MB.',
        ]);

        if (!$payment->submitProof($request->file('bukti'))) {
            return redirect($payment->payUrl())
                ->with('error', 'Bukti bayar tidak bisa diunggah lagi: pembayaran ini sudah diverifikasi atau sudah lewat batas waktu.');
        }

        Notify::quietly(User::where('role', 'admin')->get(), new QrisProofSubmitted($payment));

        return redirect($payment->payUrl())
            ->with('success', 'Bukti bayar terkirim. Admin akan memverifikasinya; kamu dapat email begitu disetujui.');
    }

    /**
     * Polling halaman bayar: status ringan, tanpa menulis ke database (kedaluwarsa dihitung dari expires_at;
     * penandaannya tetap oleh scheduler thriftlo:qris-expire).
     */
    public function status(QrisPayment $qrisPayment): JsonResponse
    {
        Gate::authorize('viewStatus', $qrisPayment);

        $status = $qrisPayment->pollStatus();

        return response()->json([
            'status'           => $status,
            'alasan_tolak'     => $status === 'rejected' ? $qrisPayment->reject_reason : null,
            'redirect_url'     => $status === 'paid' ? $qrisPayment->successUrl() : null,
            // Tombol "Bayar ulang" (ditolak) / "Buat tagihan baru" (kedaluwarsa)
            'tagihan_baru_url' => in_array($status, ['rejected', 'expired'], true) ? $qrisPayment->retryUrl() : null,
        ])->header('Cache-Control', 'no-store');
    }

    // Tujuan redirect_url: tandai sudah diberi tahu, pasang banner "Pembayaran berhasil", lalu ke halaman yang tepat
    public function success(QrisPayment $qrisPayment)
    {
        Gate::authorize('viewStatus', $qrisPayment);

        if ($qrisPayment->status !== QrisPayment::PAID) {
            return redirect($qrisPayment->payUrl());
        }

        $qrisPayment->load(['booking.product', 'order.product', 'user']);
        PaymentSuccess::markNotified($qrisPayment);

        return redirect($qrisPayment->destinationUrl())
            ->with(PaymentSuccess::FLASH_KEY, [$qrisPayment->successSummary()]);
    }

    // Bukti bayar dari disk privat; hanya pembeli pemiliknya dan admin
    public function proof(QrisPayment $qrisPayment)
    {
        Gate::authorize('view', $qrisPayment);

        $disk = Storage::disk(config('payment.qris_static.proof_disk'));
        abort_unless($qrisPayment->proof_path && $disk->exists($qrisPayment->proof_path), 404);

        return $disk->response($qrisPayment->proof_path, null, [
            'Cache-Control'          => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // Gambar QR statis asli merchant (QRIS_MODE=static_unique)
    public function staticImage(QrisPayment $qrisPayment)
    {
        Gate::authorize('view', $qrisPayment);

        $path = QrisStaticGateway::staticImagePath();
        abort_unless($path !== null && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'webp'], true), 404);

        return response()->file($path, [
            'Cache-Control'          => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
