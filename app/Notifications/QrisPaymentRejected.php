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
            ->subject('Bukti bayar biaya booking ditolak')
            ->line('Bukti bayar Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' ditolak admin.')
            ->line('Alasan: ' . $this->payment->reject_reason);

        return $this->payment->canUploadProof()
            ? $mail->line('Kamu masih bisa mengunggah bukti yang benar sebelum batas waktunya.')
                ->action('Unggah ulang bukti', route('booking.pay', $this->payment->booking_id))
            : $mail->line('Batas waktu pembayaran sudah lewat, jadi booking-nya dilepas.');
    }
}
