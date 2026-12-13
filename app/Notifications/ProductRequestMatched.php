<?php

namespace App\Notifications;

use App\Models\ProductRequest;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Ke penjual: ada pembeli yang mencari barang di kategori yang sedang ia jual (One to Buy)
class ProductRequestMatched extends Notification
{
    public function __construct(public readonly ProductRequest $productRequest)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $req = $this->productRequest;

        return (new MailMessage)
            ->subject('Ada pembeli mencari: ' . $req->nama_barang)
            ->line('Seorang pembeli sedang mencari "' . $req->nama_barang . '" dengan budget maksimal Rp' . number_format((float) $req->budget_maksimal, 0, ',', '.') . '.')
            ->line('Kamu punya barang di kategori yang sama. Kalau stokmu cocok, tawarkan lewat chat.')
            ->action('Lihat request', $this->url());
    }

    public function url(): string
    {
        return route('requests.index') . '#request-' . $this->productRequest->id;
    }
}
