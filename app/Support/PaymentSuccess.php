<?php

namespace App\Support;

use App\Models\QrisPayment;
use App\Models\User;

/**
 * Banner "Pembayaran berhasil" untuk pembayaran QRIS yang disetujui admin. Pemilik yang masih di
 * halaman bayar melihat overlay lalu pindah lewat QrisPaymentController::success; yang sudah pergi
 * melihat banner ini sekali di halaman berikutnya. Keduanya mengisi notified_at, jadi tidak ada yang tampil dua kali.
 */
class PaymentSuccess
{
    public const FLASH_KEY = 'payment_success';

    /**
     * Ambil pembayaran lunas yang belum pernah diberitahukan ke pemiliknya, lalu tandai sudah diberi tahu.
     * Penandaan per baris bersyarat (notified_at masih kosong), jadi dua permintaan bersamaan tidak
     * sama-sama menampilkan banner yang sama.
     *
     * @return list<array{title: string, message: string, action_url: string, action_label: string}>
     */
    public static function pullFor(User $user): array
    {
        $payments = QrisPayment::where('user_id', $user->id)
            ->where('status', QrisPayment::PAID)
            ->whereNull('notified_at')
            ->with(['booking.product', 'order.product', 'user'])
            ->orderBy('id')
            ->get();

        $banners = [];
        foreach ($payments as $payment) {
            if (self::markNotified($payment)) {
                $banners[] = $payment->successSummary();
            }
        }

        return $banners;
    }

    // true kalau permintaan ini yang menandainya (belum pernah diberi tahu sebelumnya)
    public static function markNotified(QrisPayment $payment): bool
    {
        return QrisPayment::whereKey($payment->id)->whereNull('notified_at')->update(['notified_at' => now()]) === 1;
    }
}
