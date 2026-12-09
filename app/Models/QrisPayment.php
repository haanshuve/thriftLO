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
 * Pembayaran biaya booking lewat QRIS statis merchant (PAYMENT_DRIVER=qris_static).
 * Alur: pending -> (pembeli unggah bukti) submitted -> (admin) paid | rejected -> (unggah ulang) submitted.
 * pending/rejected yang lewat expires_at -> expired, booking dilepas. submitted tidak pernah kedaluwarsa
 * otomatis: pembeli sudah mengaku membayar, jadi admin yang memutuskan.
 *
 * Kunci baris selalu berurutan booking -> qris_payment (sama dengan Booking::failPayment) supaya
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

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Buat pembayaran pending untuk booking. Kode unik dipilih acak dari 1-99 yang totalnya belum
     * dipakai pembayaran aktif lain; unique index active_total menjadi pengaman terakhir kalau dua
     * booking memilih kode yang sama bersamaan.
     *
     * @throws PaymentException kalau semua kode unik untuk nominal ini sedang dipakai
     */
    public static function open(Booking $booking, string $mode, bool $withUniqueCode, CarbonInterface $expiresAt): self
    {
        $base = (int) $booking->booking_fee;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = $withUniqueCode ? self::pickUniqueCode($base) : 0;

            try {
                return self::create([
                    'booking_id'   => $booking->id,
                    'user_id'      => $booking->user_id,
                    'mode'         => $mode,
                    'base_amount'  => $base,
                    'unique_code'  => $code,
                    'total_amount' => $base + $code,
                    'status'       => self::PENDING,
                    'expires_at'   => $expiresAt,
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
            $booking = Booking::whereKey($this->booking_id)->lockForUpdate()->first();
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if (!$booking?->isAwaitingPayment() || !$locked?->canUploadProof()) {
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
     * Admin menyetujui: biaya booking lunas lewat jalur yang sama dengan webhook Midtrans
     * (Booking::markFeePaid). Idempotent: persetujuan kedua tidak memproses ulang.
     *
     * @return string paid | already_paid | invalid
     */
    public function approve(User $admin): string
    {
        return DB::transaction(function () use ($admin) {
            Booking::whereKey($this->booking_id)->lockForUpdate()->first();
            $locked = self::whereKey($this->id)->lockForUpdate()->first();

            if ($locked?->status === self::PAID) {
                return 'already_paid';
            }
            if ($locked?->status !== self::SUBMITTED) {
                return 'invalid';
            }

            $result = $locked->booking->markFeePaid();
            if (!in_array($result, ['paid', 'late_forfeited'], true)) {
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
     * Admin menolak bukti. Pembeli boleh mengunggah bukti baru selama belum lewat expires_at;
     * kalau sudah lewat, booking langsung dilepas.
     */
    public function reject(User $admin, string $reason): bool
    {
        $rejected = DB::transaction(function () use ($admin, $reason) {
            Booking::whereKey($this->booking_id)->lockForUpdate()->first();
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
            $this->booking->failPayment('expire');
            $this->refresh();
        }

        return $rejected;
    }

    /**
     * pending/rejected yang lewat expires_at -> expired, booking dilepas. Tidak menyentuh yang
     * sudah paid atau masih menunggu verifikasi (submitted).
     */
    public static function expireOverdue(): int
    {
        $expired = 0;

        $overdue = self::whereIn('status', self::UNPAID_STATUSES)->where('expires_at', '<', now())->with('booking')->get();

        foreach ($overdue as $payment) {
            if ($payment->booking?->isAwaitingPayment()) {
                // failPayment mengubah status pembayaran ini juga, di dalam kunci yang sama
                $expired += $payment->booking->failPayment('expire') ? 1 : 0;

                continue;
            }

            // Booking-nya sudah tidak menunggu pembayaran (data lama/manual): tutup pembayarannya saja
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
