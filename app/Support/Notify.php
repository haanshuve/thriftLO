<?php

namespace App\Support;

use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

class Notify
{
    /**
     * Kirim notifikasi setelah perubahan status tersimpan. SMTP yang gagal tidak boleh membatalkan
     * persetujuan/penolakan yang sudah terjadi, jadi kegagalannya hanya dicatat (tanpa isi pesan).
     */
    public static function quietly(mixed $notifiables, BaseNotification $notification): void
    {
        try {
            Notification::send($notifiables, $notification);
        } catch (Throwable $e) {
            Log::error('Notifikasi gagal dikirim', ['notification' => $notification::class, 'error' => $e::class]);
        }
    }
}
