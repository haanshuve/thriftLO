<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/*
 * Tagihan langganan penjual (tipe "subscription"). Dibuat pending saat penjual menekan
 * Bayar/Perpanjang, lewat PAYMENT_DRIVER yang aktif (qris_static atau midtrans). Masa aktif
 * HANYA bertambah lewat markPaid(), yang dipanggil oleh persetujuan admin (QrisPayment::approve)
 * atau webhook settlement Midtrans; sama seperti Booking::markFeePaid untuk biaya booking.
 * Baris lama berstatus paid (source simulasi/migrasi) tetap dihitung sebagai pendapatan.
 */
class SubscriptionPayment extends Model
{
    public const PENDING = 'pending';
    public const PAID = 'paid';
    public const EXPIRED = 'expired';
    public const FAILED = 'failed';

    // Sama dengan booking: QR Midtrans bisa dibayar sedikit setelah batas yang dihitung di sini
    public const PAYMENT_EXPIRY_GRACE_SECONDS = Booking::PAYMENT_EXPIRY_GRACE_SECONDS;

    public const ORDER_ID_PREFIX = 'TL-SUB-';

    protected $fillable = [
        'user_id', 'idempotency_key', 'amount', 'days', 'status', 'paid_at', 'period_ends_at', 'source',
        'payment_order_id', 'payment_status', 'payment_qr_string', 'payment_expires_at',
    ];

    protected $attributes = [
        'status' => self::PAID,
    ];

    protected function casts(): array
    {
        return [
            'amount'             => 'integer',
            'days'               => 'integer',
            'paid_at'            => 'datetime',
            'period_ends_at'     => 'datetime',
            'payment_expires_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // Hanya kalau dibayar lewat PAYMENT_DRIVER=qris_static
    public function qrisPayment()
    {
        return $this->hasOne(QrisPayment::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    // Tagihan pending yang masih bisa dibayar: belum lewat batas, atau buktinya sedang diverifikasi admin
    public static function openFor(User $user): ?self
    {
        return self::with('qrisPayment')
            ->where('user_id', $user->id)
            ->where('status', self::PENDING)
            ->latest('id')
            ->get()
            ->first(fn (self $payment) => $payment->qrisPayment?->status === QrisPayment::SUBMITTED
                || $payment->payment_expires_at === null
                || $payment->payment_expires_at->copy()->addSeconds(self::PAYMENT_EXPIRY_GRACE_SECONDS)->isFuture());
    }

    /**
     * Lunas: perpanjang masa aktif penjual. Masih aktif -> +days dari tanggal berakhir; sudah habis ->
     * +days dari sekarang (User::extendSubscription). Idempotent: yang sudah paid tidak diproses ulang.
     * Settlement Midtrans yang datang setelah tagihan dianggap kedaluwarsa tetap diperpanjang, karena
     * uangnya benar-benar masuk.
     *
     * @return string paid | already_paid
     */
    public function markPaid(): string
    {
        return DB::transaction(function () {
            $locked = self::whereKey($this->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === self::PAID) {
                $this->setRawAttributes($locked->getAttributes(), true);

                return 'already_paid';
            }

            // Kunci penjual: dua pembayaran yang lunas bersamaan sama-sama menambah masa aktif
            $seller = User::whereKey($locked->user_id)->lockForUpdate()->firstOrFail();
            $seller->extendSubscription($locked->days);

            $locked->forceFill([
                'status'         => self::PAID,
                'paid_at'        => now(),
                'period_ends_at' => $seller->subscription_expires_at,
                'payment_status' => 'settlement',
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return 'paid';
        });
    }

    /**
     * Tagihan gagal/kedaluwarsa: masa aktif tidak berubah. Idempotent.
     * Bukti QRIS yang sedang diverifikasi admin menahan tagihan tetap pending.
     */
    public function fail(string $paymentStatus): bool
    {
        return DB::transaction(function () use ($paymentStatus) {
            $locked = self::whereKey($this->id)->lockForUpdate()->first();
            if ($locked?->status !== self::PENDING) {
                return false;
            }

            $qris = QrisPayment::where('subscription_payment_id', $locked->id)->lockForUpdate()->first();
            if ($qris?->status === QrisPayment::SUBMITTED) {
                return false;
            }

            $locked->forceFill([
                'status'         => $paymentStatus === 'expire' ? self::EXPIRED : self::FAILED,
                'payment_status' => $paymentStatus,
            ])->save();

            if ($qris && in_array($qris->status, QrisPayment::UNPAID_STATUSES, true)) {
                $qris->forceFill(['status' => $paymentStatus === 'expire' ? QrisPayment::EXPIRED : QrisPayment::FAILED])->save();
            }

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    // Cadangan kalau webhook expire tidak datang, sama seperti Booking::releaseExpiredPayments
    public static function expireOverdue(): int
    {
        return self::where('status', self::PENDING)
            ->where('payment_expires_at', '<', now()->subSeconds(self::PAYMENT_EXPIRY_GRACE_SECONDS))
            ->get()
            ->filter(fn (self $payment) => $payment->fail('expire'))
            ->count();
    }

    /**
     * Status untuk halaman langganan penjual.
     *
     * @return string awaiting_payment | awaiting_verification | rejected | expired | failed | paid
     */
    public function displayStatus(): string
    {
        return match ($this->status) {
            self::PENDING => match ($this->qrisPayment?->status) {
                QrisPayment::SUBMITTED => 'awaiting_verification',
                QrisPayment::REJECTED  => 'rejected',
                default                => 'awaiting_payment',
            },
            self::EXPIRED => 'expired',
            self::FAILED  => 'failed',
            default       => 'paid',
        };
    }
}
