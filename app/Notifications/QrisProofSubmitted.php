<?php

namespace App\Notifications;

use App\Models\QrisPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Ke admin: ada bukti bayar QRIS baru yang perlu diverifikasi
class QrisProofSubmitted extends Notification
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
        return (new MailMessage)
            ->subject('Bukti bayar QRIS baru: Rp' . number_format($this->payment->total_amount, 0, ',', '.'))
            ->line('Ada bukti bayar baru (' . $this->payment->typeLabel() . ') sebesar Rp' . number_format($this->payment->total_amount, 0, ',', '.') . '.')
            ->line('Cocokkan nominalnya dengan mutasi di GoPay Merchant sebelum menyetujui.')
            ->action('Buka verifikasi pembayaran', route('admin.qris'));
    }
}
