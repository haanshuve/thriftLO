<?php

namespace App\Notifications;

use App\Models\QrisPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Ke pembeli: bukti bayar ditolak admin, dengan alasannya
class QrisPaymentRejected extends Notification
{
    public function __construct(public readonly QrisPayment $payment)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Bukti bayar ' . match (true) {
                $this->payment->isOrder()        => 'pesanan',
                $this->payment->isSubscription() => 'langganan',
                default                          => 'biaya booking',
            } . ' ditolak')
            ->line('Bukti bayar Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' ditolak admin.')
            ->line('Alasan: ' . $this->payment->reject_reason);

        return $this->payment->canUploadProof()
            ? $mail->line('Kamu masih bisa mengunggah bukti yang benar sebelum batas waktunya.')
                ->action('Unggah ulang bukti', $this->payment->payUrl())
            : $mail->line(match (true) {
                $this->payment->isOrder()        => 'Batas waktu pembayaran sudah lewat, jadi pesanan dibatalkan dan barangnya dilepas.',
                $this->payment->isSubscription() => 'Batas waktu pembayaran sudah lewat, jadi tagihan ini kedaluwarsa dan masa aktif tidak berubah.',
                default                          => 'Batas waktu pembayaran sudah lewat, jadi booking-nya dilepas.',
            });
    }
}
