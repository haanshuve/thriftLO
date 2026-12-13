<?php

namespace App\Policies;

use App\Models\QrisPayment;
use App\Models\User;

// Pembeli pemilik: lihat & unggah bukti. Admin: lihat bukti & verifikasi. Selain itu ditolak (403).
class QrisPaymentPolicy
{
    public function view(User $user, QrisPayment $payment): bool
    {
        return $this->owns($user, $payment) || $user->isAdmin();
    }

    // Status polling halaman bayar dan pindah halaman setelah lunas: hanya pemilik tagihan (admin pun tidak)
    public function viewStatus(User $user, QrisPayment $payment): bool
    {
        return $this->owns($user, $payment);
    }

    public function uploadProof(User $user, QrisPayment $payment): bool
    {
        return $this->owns($user, $payment);
    }

    public function verify(User $user, ?QrisPayment $payment = null): bool
    {
        return $user->isAdmin();
    }

    private function owns(User $user, QrisPayment $payment): bool
    {
        return (int) $payment->user_id === (int) $user->id;
    }
}
