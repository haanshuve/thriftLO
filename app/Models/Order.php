<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const AWAITING_SHIPMENT = 'Awaiting Shipment';
    public const SHIPPED = 'Shipped';
    public const COMPLETED = 'Completed';

    public const RELEASED_BY_BUYER = 'buyer';
    public const RELEASED_AUTOMATICALLY = 'auto';

    // Nomor resi: huruf/angka saja, 6-30 karakter (disimpan huruf besar)
    public const RESI_PATTERN = '/^[A-Z0-9]{6,30}$/';

    public const STATUS_LABELS = [
        self::AWAITING_SHIPMENT => 'Menunggu Dikirim',
        self::SHIPPED           => 'Sudah Dikirim',
        self::COMPLETED         => 'Selesai',
    ];

    protected $fillable = [
        'product_id',
        'user_id',
        'courier',
        'kurir',
        'nomor_resi',
        'shipping_cost',
        'item_price',
        'total_price',
        'shipping_address',
        'status',
        'dikirim_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'dikirim_at'     => 'datetime',
            'released_at'    => 'datetime',
            'biaya_platform' => 'integer',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function review()
    {
        return $this->hasOne(Review::class);
    }

    // Pembeli
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    // Kapan dana otomatis cair kalau pembeli tidak konfirmasi (dihitung dari waktu dikirim)
    public function autoReleaseAt(): ?Carbon
    {
        return $this->dikirim_at?->copy()->addDays((int) config('thriftlo.escrow.auto_release_days'));
    }

    // Dana bersih yang diterima penjual: total dibayar pembeli dikurangi komisi platform
    public function sellerPayout(): int
    {
        return (int) $this->total_price - $this->biaya_platform;
    }

    // Komisi tetap per transaksi Kirim, tidak pernah melebihi total transaksi
    public static function platformFeeFor(int $total): int
    {
        return min((int) config('thriftlo.escrow.platform_fee'), $total);
    }

    /** @return array<string, string> kunci kurir => label, untuk pilihan di form */
    public static function kurirOptions(): array
    {
        return array_map(fn ($kurir) => $kurir['label'], config('thriftlo.kurir'));
    }

    public function kurirLabel(): ?string
    {
        return $this->kurir ? (config("thriftlo.kurir.{$this->kurir}.label") ?? $this->kurir) : null;
    }

    // Halaman lacak umum kurir (tanpa API); null untuk "Lainnya" atau pesanan lama tanpa resi
    public function trackingUrl(): ?string
    {
        return $this->kurir ? config("thriftlo.kurir.{$this->kurir}.tracking_url") : null;
    }

    // Resi masih boleh dikoreksi penjual selama pembeli belum konfirmasi terima / dana belum cair
    public function trackingEditable(): bool
    {
        return $this->status === self::SHIPPED && !$this->isReleased();
    }

    // Penjual menandai dikirim beserta kurir dan nomor resi. Baris dikunci dan status dicek ulang
    // supaya klik ganda tidak menggeser dikirim_at (yang menentukan jadwal auto-release escrow).
    public function markShipped(string $kurir, string $nomorResi): bool
    {
        return DB::transaction(function () use ($kurir, $nomorResi) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== self::AWAITING_SHIPMENT) {
                return false;
            }

            $locked->update([
                'status'     => self::SHIPPED,
                'dikirim_at' => now(),
                'kurir'      => $kurir,
                'nomor_resi' => $nomorResi,
            ]);
            Product::whereKey($locked->product_id)->lockForUpdate()->first()?->update(['status' => 'Sold Out']);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    // Koreksi kurir/resi. dikirim_at sengaja tidak diubah supaya jadwal auto-release tidak bergeser.
    public function updateTracking(string $kurir, string $nomorResi): bool
    {
        return DB::transaction(function () use ($kurir, $nomorResi) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked || !$locked->trackingEditable()) {
                return false;
            }

            $locked->update(['kurir' => $kurir, 'nomor_resi' => $nomorResi]);
            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    // Cairkan dana ke penjual sambil memotong komisi. Baris dikunci supaya konfirmasi pembeli
    // dan auto-release yang berjalan bersamaan tidak mencairkan dua kali.
    public function release(string $method): bool
    {
        return DB::transaction(function () use ($method) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== self::SHIPPED || $locked->isReleased()) {
                return false;
            }

            $locked->forceFill([
                'status'         => self::COMPLETED,
                'released_at'    => now(),
                'release_method' => $method,
                'biaya_platform' => self::platformFeeFor((int) $locked->total_price),
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    public function scopeDueForAutoRelease(Builder $query): Builder
    {
        return $query->where('status', self::SHIPPED)
            ->whereNull('released_at')
            ->where('dikirim_at', '<=', now()->subDays((int) config('thriftlo.escrow.auto_release_days')));
    }

    // Cairkan semua pesanan yang sudah lewat batas konfirmasi. Dipanggil scheduler dan juga
    // saat halaman pesanan dibuka, supaya tetap akurat walau worker scheduler tidak jalan.
    public static function releaseOverdue(): int
    {
        return static::dueForAutoRelease()->get()
            ->filter(fn (Order $order) => $order->release(self::RELEASED_AUTOMATICALLY))
            ->count();
    }
}
