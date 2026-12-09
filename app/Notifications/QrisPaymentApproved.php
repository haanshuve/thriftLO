<?php

namespace App\Notifications;

use App\Models\QrisPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Ke pembeli: pembayaran biaya booking disetujui admin, booking aktif
class QrisPaymentApproved extends Notification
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
        if ($this->payment->isSubscription()) {
            $endsAt = $this->payment->subscriptionPayment?->period_ends_at;

            return (new MailMessage)
                ->subject('Pembayaran langganan diterima')
                ->line('Pembayaran langganan Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' sudah diverifikasi.')
                ->line('Langganan Unlimited aktif sampai ' . $endsAt?->locale('id')->translatedFormat('j F Y, H:i') . ' WIB.')
                ->action('Buka halaman langganan', route('subscription.show'));
        }

        $booking = $this->payment->booking;

        return (new MailMessage)
            ->subject('Pembayaran biaya booking diterima')
            ->line('Pembayaran Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' untuk "' . ($booking?->product?->title ?? 'barang') . '" sudah diverifikasi.')
            ->line('Barangnya dikunci buat kamu. Tunjukkan token ' . $booking?->qr_token . ' saat ketemuan COD.')
            ->action('Buka Tiket Saya', route('bookings.index'));
    }
}
