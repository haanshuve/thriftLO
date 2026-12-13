<?php

namespace App\Notifications;

use App\Models\QrisPayment;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Ke pemilik tagihan: pembayaran disetujui admin (booking aktif, langganan diperpanjang, atau pesanan Kirim dibayar)
class QrisPaymentApproved extends Notification
{
    public function __construct(public readonly QrisPayment $payment)
    {
    }

    // Email + catatan di tabel notifications (in-app), untuk pemilik yang sudah meninggalkan halaman bayar
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'qris_payment_id' => $this->payment->id,
            'jenis'           => $this->payment->typeLabel(),
            'total'           => $this->payment->total_amount,
            ...$this->payment->successSummary(),
        ];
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

        if ($this->payment->isOrder()) {
            return (new MailMessage)
                ->subject('Pembayaran pesanan diterima')
                ->line('Pembayaran Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' untuk "' . ($this->payment->order?->product?->title ?? 'barang') . '" sudah diverifikasi.')
                ->line('Dana ditahan thriftLO (escrow) dan baru diteruskan ke penjual setelah kamu konfirmasi barang diterima.')
                ->action('Buka Tiket Saya', route('bookings.index'));
        }

        $booking = $this->payment->booking;

        return (new MailMessage)
            ->subject('Pembayaran biaya booking diterima')
            ->line('Pembayaran Rp' . number_format($this->payment->total_amount, 0, ',', '.') . ' untuk "' . ($booking?->product?->title ?? 'barang') . '" sudah diverifikasi.')
            ->line('Barangnya dikunci buat kamu. Tunjukkan token ' . $booking?->qr_token . ' saat ketemuan COD.')
            ->action('Buka Tiket Saya', route('bookings.index'));
    }
}
