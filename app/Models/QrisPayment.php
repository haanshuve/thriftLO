<?php

namespace App\Models;

use App\Payments\PaymentException;
use App\Services\Qris\StaticToDynamic;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Pembayaran lewat QRIS statis merchant (PAYMENT_DRIVER=qris_static) untuk salah satu tagihan:
 * biaya booking COD (booking_id) atau langganan penjual (subscription_payment_id).
 * Alur: pending -> (pembeli unggah bukti) submitted -> (admin) paid | rejected -> (unggah ulang) submitted.
 * pending/rejected yang lewat expires_at -> expired, booking dilepas. submitted tidak pernah kedaluwarsa
 * otomatis: pembeli sudah mengaku membayar, jadi admin yang memutuskan.
 *
 * Kunci baris selalu berurutan tagihan (booking/langganan) -> qris_payment (sama dengan
 * Booking::failPayment dan SubscriptionPayment::fail) supaya
 * persetujuan, penolakan, unggah bukti, dan kedaluwarsa yang bersamaan tidak saling deadlock.
 */
class QrisPayment extends Model
{
    public const MODE_DYNAMIC = 'dynamic';
    public const MODE_STATIC_UNIQUE = 'static_unique';
    public const MODES = [self::MODE_DYNAMIC, self::MODE_STATIC_UNIQUE];

    public const PENDING = 'pending';
    public const SUBMITTED = 'submitted';
    public const PAID = 'paid';
    public const REJECTED = 'rejected';
    public const EXPIRED = 'expired';
    public const FAILED = 'failed';

    // Masih berjalan: nominalnya dipegang (active_total) supaya tidak dipakai pembayaran lain
    public const OPEN_STATUSES = [self::PENDING, self::SUBMITTED, self::REJECTED];

    // Belum ada bukti yang menunggu: boleh unggah bukti, dan kedaluwarsa setelah expires_at
    public const UNPAID_STATUSES = [self::PENDING, self::REJECTED];

    public const MAX_UNIQUE_CODE = 99;

    // Nilai bookings.payment_qr_string untuk booking QRIS statis. QR-nya dirender dari config,
    // payload merchant tidak disalin ke database.
    public const BOOKING_QR_MARKER = 'qris_static';

    protected $fillable = [
        'booking_id',
        'subscription_payment_id',
        'user_id',
        'mode',
        'base_amount',
        'unique_code',
        'total_amount',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'base_amount'       => 'integer',
            'unique_code'       => 'integer',
            'total_amount'      => 'integer',
            'active_total'      => 'integer',
            'expires_at'        => 'datetime',
            'proof_uploaded_at' => 'datetime',
            'reviewed_at'       => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Hanya nominal berkode unik yang dijaga unik; tanpa kode unik semua total sama (= biaya booking)
        static::saving(function (QrisPayment $payment) {
            $payment->active_total = $payment->unique_code > 0 && in_array($payment->status, self::OPEN_STATUSES, true)
                ? $payment->total_amount
                : null;
        });
    }

    public function booking()
    {
        return $this->belongsTo(Booking::class);
    }

    public function subscriptionPayment()
    {
        return $this->belongsTo(SubscriptionPayment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isSubscription(): bool
    {
        return $this->subscription_payment_id !== null;
    }

    // Label jenis tagihan untuk admin dan notifikasi
    public function typeLabel(): string
    {
        return $this->isSubscription() ? 'Langganan penjual' : 'Booking COD';
    }

    // Tagihan yang dibayar: Booking atau SubscriptionPayment
    public function payable(): Booking|SubscriptionPayment|null
    {
        return $this->isSubscription() ? $this->subscriptionPayment : $this->booking;
    }

    // Kunci baris tagihan (harus sebelum baris qris_payment) dan kembalikan versi terbarunya
    private function lockPayable(): Booking|SubscriptionPayment|null
    {
        return $this->isSubscription()
            ? SubscriptionPayment::whereKey($this->subscription_payment_id)->lockForUpdate()->first()
            : Booking::whereKey($this->booking_id)->lockForUpdate()->first();
    }

    private static function payableIsAwaiting(Booking|SubscriptionPayment|null $payable): bool
    {
        return $payable instanceof Booking ? $payable->isAwaitingPayment() : (bool) $payable?->isPending();
    }

    // Tagihan gagal/kedaluwarsa; ikut menutup pembayaran QRIS ini di dalam kunci yang sama
    private function failPayable(string $paymentStatus): bool
    {
        $payable = $this->payable();

        return $payable instanceof Booking ? $payable->failPayment($paymentStatus) : (bool) $payable?->fail($paymentStatus);
    }

    // URL halaman bayar pemilik tagihan (untuk notifikasi dan redirect)
    public function payUrl(): string
    {
        return $this->isSubscription()
            ? route('subscription.payment', $this->subscription_payment_id)
            : route('booking.pay', $this->booking_id);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Buat pembayaran pending untuk booking atau langganan. Kode unik dipilih acak dari 1-99 yang totalnya belum
     * dipakai pembayaran aktif lain; unique index active_total menjadi pengaman terakhir kalau dua
     * booking memilih kode yang sama bersamaan.
     *
     * @throws PaymentException kalau semua kode unik untuk nominal ini sedang dipakai
     */
    public static function open(Booking|SubscriptionPayment $payable, string $mode, bool $withUniqueCode, CarbonInterface $expiresAt): self
    {
        $isBooking = $payable instanceof Booking;
        $base = $isBooking ? (int) $payable->booking_fee : (int) $payable->amount;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = $withUniqueCode ? self::pickUniqueCode($base) : 0;

            try {
                return self::create([
                    'booking_id'              => $isBooking ? $payable->id : null,
                    'subscription_payment_id' => $isBooking ? null : $payable->id,
                    'user_id'                 => $payable->user_id,
                    'mode'                    => $mode,
                    'base_amount'             => $base,
                    'unique_code'             => $code,
                    'total_amount'            => $base + $code,
                    'status'                  => self::PENDING,
                    'expires_at'              => $expiresAt,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // Kode yang sama baru saja diambil booking lain: pilih ulang
                if (!$withUniqueCode) {
                    throw $e;
                }
            }
        }

        throw new PaymentException('Kode unik QRIS tidak bisa dipilih (bentrok berulang).');
    }

    private static function pickUniqueCode(int $base): int
    {
        $taken = self::whereBetween('active_total', [$base + 1, $base + self::MAX_UNIQUE_CODE])
            ->pluck('active_total')
            ->map(fn ($total) => (int) $total - $base)
            ->all();

        $free = array_values(array_diff(range(1, self::MAX_UNIQUE_CODE), $taken));
        if ($free === []) {
            throw new PaymentException('Semua kode unik QRIS untuk nominal ini sedang dipakai pembayaran lain.');
        }

        return $free[random_int(0, count($free) - 1)];
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function canUploadProof(): bool
    {
        return in_array($this->status, self::UNPAID_STATUSES, true) && $this->expires_at->isFuture();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::PENDING   => 'Menunggu pembayaran',
            self::SUBMITTED => 'Menunggu verifikasi admin',
            self::PAID      => 'Disetujui',
            self::REJECTED  => 'Bukti ditolak',
            self::EXPIRED   => 'Kedaluwarsa',
            self::FAILED    => 'Gagal',
            default         => (string) $this->status,
        };
    }

    /**
     * Isi QR dinamis (nominal terkunci) untuk dirender. Jangan dicetak ke log.
     *
     * @throws \App\Services\Qris\InvalidQrisPayload
     */
    public function qrPayload(): string
    {
        return StaticToDynamic::convert((string) config('payment.qris_static.payload'), $this->total_amount);
    }

    /**
     * Simpan bukti bayar (disk privat) dan ubah status menjadi submitted.
     * Mengembalikan false kalau pembayaran sudah tidak menerima bukti (kedaluwarsa, sudah diverifikasi).
     */
    public function submitProof(UploadedFile $file): bool
    {
        $diskName = (string) config('payment.qris_static.proof_disk');
        $path = $file->storeAs(
            (string) config('payment.qris_static.proof_directory'),
            Str::ulid() . '.' . strtolower((string) $file->extension()),
            ['disk' => $diskName]
        );

        if ($path === false) {
            return false;
        }

        $previous = null;
        $saved = DB::transaction(function () use ($path, &$previous) {
            $payable = $this->lockPayable();
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if (!self::payableIsAwaiting($payable) || !$locked?->canUploadProof()) {
                return false;
            }

            $previous = $locked->proof_path;
            $locked->forceFill([
                'status'            => self::SUBMITTED,
                'proof_path'        => $path,
                'proof_uploaded_at' => now(),
                'reject_reason'     => null,
                'reviewed_by'       => null,
                'reviewed_at'       => null,
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        // Bukti lama (setelah ditolak) diganti; file yang tidak terpakai tidak ditinggal
        Storage::disk($diskName)->delete($saved ? array_filter([$previous]) : [$path]);

        return $saved;
    }

    /**
     * Admin menyetujui: tagihan lunas lewat jalur yang sama dengan webhook Midtrans
     * (Booking::markFeePaid untuk biaya booking, SubscriptionPayment::markPaid untuk langganan).
     * Idempotent: persetujuan kedua tidak memproses ulang.
     *
     * @return string paid | already_paid | invalid
     */
    public function approve(User $admin): string
    {
        return DB::transaction(function () use ($admin) {
            $payable = $this->lockPayable();
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if ($locked?->status === self::PAID) {
                return 'already_paid';
            }
            if ($locked?->status !== self::SUBMITTED) {
                return 'invalid';
            }

            $result = $payable instanceof Booking ? $payable->markFeePaid() : $payable?->markPaid();
            if (!in_array($result, ['paid', 'late_forfeited', 'already_paid'], true)) {
                return 'invalid';
            }

            $locked->forceFill([
                'status'      => self::PAID,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return 'paid';
        });
    }

    /**
     * Admin menolak bukti. Pemilik tagihan boleh mengunggah bukti baru selama belum lewat expires_at;
     * kalau sudah lewat, tagihannya langsung kedaluwarsa (booking dilepas).
     */
    public function reject(User $admin, string $reason): bool
    {
        $rejected = DB::transaction(function () use ($admin, $reason) {
            $this->lockPayable();
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if ($locked?->status !== self::SUBMITTED) {
                return false;
            }

            $locked->forceFill([
                'status'        => self::REJECTED,
                'reject_reason' => $reason,
                'reviewed_by'   => $admin->id,
                'reviewed_at'   => now(),
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($rejected && $this->expires_at->isPast()) {
            $this->failPayable('expire');
            $this->refresh();
        }

        return $rejected;
    }

    /**
     * pending/rejected yang lewat expires_at -> expired, booking dilepas / tagihan langganan kedaluwarsa. Tidak menyentuh yang
     * sudah paid atau masih menunggu verifikasi (submitted).
     */
    public static function expireOverdue(): int
    {
        $expired = 0;

        $overdue = self::whereIn('status', self::UNPAID_STATUSES)->where('expires_at', '<', now())
            ->with(['booking', 'subscriptionPayment'])->get();

        foreach ($overdue as $payment) {
            if (self::payableIsAwaiting($payment->payable())) {
                // failPayment/fail mengubah status pembayaran ini juga, di dalam kunci yang sama
                $expired += $payment->failPayable('expire') ? 1 : 0;

                continue;
            }

            // Tagihannya sudah tidak menunggu pembayaran (data lama/manual): tutup pembayarannya saja
            $expired += DB::transaction(function () use ($payment) {
                $locked = self::whereKey($payment->id)->lockForUpdate()->first();
                if (!$locked || !in_array($locked->status, self::UNPAID_STATUSES, true)) {
                    return 0;
                }
                $locked->forceFill(['status' => self::EXPIRED])->save();

                return 1;
            });
        }

        return $expired;
    }
}
