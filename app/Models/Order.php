<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/*
 * Pesanan Kirim (escrow). Alur: Awaiting Payment (barang ditahan, pembeli bayar QRIS + unggah bukti)
 * -> (admin menyetujui, markPaid) Awaiting Shipment = dibayar -> Shipped -> Completed (dana cair).
 * Pembayaran kedaluwarsa/gagal -> Cancelled dan barang dilepas (failPayment).
 * Pesanan lama yang dibuat sebelum alur pembayaran (paid_at null, status Awaiting Shipment) tetap sah.
 */
class Order extends Model
{
    public const AWAITING_PAYMENT = 'Awaiting Payment';
    public const AWAITING_SHIPMENT = 'Awaiting Shipment';
    public const SHIPPED = 'Shipped';
    public const COMPLETED = 'Completed';
    public const CANCELLED = 'Cancelled';

    // Sudah dibayar: escrow berjalan
    public const PAID_STATUSES = [self::AWAITING_SHIPMENT, self::SHIPPED, self::COMPLETED];

    public const RELEASED_BY_BUYER = 'buyer';
    public const RELEASED_AUTOMATICALLY = 'auto';

    // Nomor resi: huruf/angka saja, 6-30 karakter (disimpan huruf besar)
    public const RESI_PATTERN = '/^[A-Z0-9]{6,30}$/';

    // Kurir instan dalam kota: resi tidak wajib, ganti layanan + tautan lacak opsional
    public const KURIR_INSTAN = 'instan';

    // Opsi checkout kurir instan (nilai shipping_option) dan label yang disimpan di orders.courier
    public const INSTANT_OPTION = 'instan';
    public const INSTANT_OPTION_LABEL = 'Kurir instan (dalam kota)';

    public const STATUS_LABELS = [
        self::AWAITING_PAYMENT  => 'Menunggu Pembayaran',
        self::AWAITING_SHIPMENT => 'Menunggu Dikirim',
        self::SHIPPED           => 'Sudah Dikirim',
        self::COMPLETED         => 'Selesai',
        self::CANCELLED         => 'Dibatalkan',
    ];

    protected $fillable = [
        'product_id',
        'user_id',
        'courier',
        'kurir',
        'nomor_resi',
        'layanan_instan',
        'tautan_lacak',
        'shipping_cost',
        'item_price',
        'total_price',
        'shipping_address',
        'tujuan_batam',
        'kecamatan',
        'status',
        'dikirim_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'dikirim_at'     => 'datetime',
            'paid_at'        => 'datetime',
            'tujuan_batam'   => 'boolean',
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

    // Pembayaran QRIS statis pesanan ini (satu tagihan per pesanan)
    public function qrisPayment()
    {
        return $this->hasOne(QrisPayment::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === self::AWAITING_PAYMENT;
    }

    public function isPaid(): bool
    {
        return in_array($this->status, self::PAID_STATUSES, true);
    }

    // Waktu dibayar; pesanan lama (sebelum alur pembayaran) memakai waktu dibuat
    public function paidAt(): ?Carbon
    {
        return $this->isPaid() ? ($this->paid_at ?? $this->created_at) : null;
    }

    /**
     * Status pembayaran untuk kartu pesanan pembeli.
     *
     * @return string awaiting_payment | awaiting_verification | rejected | paid | expired | cancelled
     */
    public function paymentDisplayStatus(): string
    {
        if ($this->isPaid()) {
            return 'paid';
        }
        if ($this->status === self::CANCELLED) {
            return $this->qrisPayment?->status === QrisPayment::EXPIRED ? 'expired' : 'cancelled';
        }

        return match ($this->qrisPayment?->status) {
            QrisPayment::SUBMITTED => 'awaiting_verification',
            QrisPayment::REJECTED  => 'rejected',
            default                => 'awaiting_payment',
        };
    }

    /**
     * Pembayaran disetujui admin (QrisPayment::approve): pesanan menjadi dibayar dan escrow mulai
     * (penjual boleh mengirim). Idempotent: yang sudah dibayar tidak diproses ulang.
     *
     * @return string paid | already_paid | invalid
     */
    public function markPaid(): string
    {
        return DB::transaction(function () {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked) {
                return 'invalid';
            }
            if (!$locked->isAwaitingPayment()) {
                $this->setRawAttributes($locked->getAttributes(), true);

                return $locked->isPaid() ? 'already_paid' : 'invalid';
            }

            $locked->forceFill([
                'status'  => self::AWAITING_SHIPMENT,
                'paid_at' => now(),
            ])->save();

            $this->setRawAttributes($locked->getAttributes(), true);

            return 'paid';
        });
    }

    /**
     * Pembayaran kedaluwarsa/gagal: pesanan dibatalkan dan barang tayang lagi. Bukti QRIS yang sedang
     * diverifikasi admin menahan pesanan tetap menunggu. Idempotent.
     * Urutan kunci: order -> qris_payment -> product (sama dengan QrisPayment dan markShipped).
     */
    public function failPayment(string $paymentStatus): bool
    {
        return DB::transaction(function () use ($paymentStatus) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();
            if (!$locked?->isAwaitingPayment()) {
                return false;
            }

            $qris = QrisPayment::where('order_id', $locked->id)->lockForUpdate()->first();
            if ($qris?->status === QrisPayment::SUBMITTED) {
                return false;
            }

            $locked->forceFill(['status' => self::CANCELLED])->save();

            if ($qris && in_array($qris->status, QrisPayment::UNPAID_STATUSES, true)) {
                $qris->forceFill(['status' => $paymentStatus === 'expire' ? QrisPayment::EXPIRED : QrisPayment::FAILED])->save();
            }

            $product = Product::whereKey($locked->product_id)->lockForUpdate()->first();
            if ($product?->status === 'Booked') {
                $product->update(['status' => 'Available']);
            }

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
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

    /** @return array<string, string> kunci kurir => label; kurir instan hanya untuk pesanan dalam Batam */
    public function kurirOptions(): array
    {
        $options = array_map(fn ($kurir) => $kurir['label'], config('thriftlo.kurir'));

        return $this->allowsInstantCourier() ? $options : array_diff_key($options, [self::KURIR_INSTAN => true]);
    }

    /** @return array<string, string> kunci layanan => label (GoSend, Grab Express, ...) */
    public static function layananInstanOptions(): array
    {
        return config('thriftlo.kurir_instan');
    }

    // Kurir instan hanya untuk dalam kota: penjual Batam DAN pembeli memilih tujuan "Dalam Batam" saat checkout.
    // Pesanan lama (tujuan_batam null) tidak ditawari kurir instan baru; yang terlanjur memakainya tetap sah
    // supaya tampil dan bisa dikoreksi tanpa error.
    public function allowsInstantCourier(): bool
    {
        if ($this->tujuan_batam === null) {
            return $this->isInstant();
        }

        return $this->tujuan_batam && (bool) $this->product?->user?->isInBatam();
    }

    /** @return array<string, string> kunci kecamatan => label */
    public static function kecamatanOptions(): array
    {
        return config('thriftlo.kecamatan_batam');
    }

    // "Dalam Batam · Kec. Sagulung", "Luar Batam", atau null untuk pesanan lama
    public function destinationLabel(): ?string
    {
        if ($this->tujuan_batam === null) {
            return null;
        }
        if (!$this->tujuan_batam) {
            return 'Luar Batam';
        }
        $kecamatan = $this->kecamatan ? (config("thriftlo.kecamatan_batam.{$this->kecamatan}") ?? $this->kecamatan) : null;

        return 'Dalam Batam' . ($kecamatan ? " · Kec. {$kecamatan}" : '');
    }

    public function isInstant(): bool
    {
        return $this->kurir === self::KURIR_INSTAN;
    }

    // Pembeli memilih kurir instan saat checkout (form "Tandai dikirim" langsung memilihnya)
    public function buyerChoseInstant(): bool
    {
        return $this->courier === self::INSTANT_OPTION_LABEL;
    }

    public function kurirLabel(): ?string
    {
        if (!$this->kurir) {
            return null;
        }

        $label = config("thriftlo.kurir.{$this->kurir}.label") ?? $this->kurir;

        return $this->isInstant() && $this->layananInstanLabel() ? "{$label} · {$this->layananInstanLabel()}" : $label;
    }

    public function layananInstanLabel(): ?string
    {
        return $this->layanan_instan ? (config("thriftlo.kurir_instan.{$this->layanan_instan}") ?? $this->layanan_instan) : null;
    }

    // Halaman lacak umum kurir (tanpa API); untuk kurir instan tautan dari penjual. null kalau tidak ada.
    public function trackingUrl(): ?string
    {
        if ($this->isInstant()) {
            // Divalidasi http/https saat disimpan; dicek ulang supaya skema lain tidak pernah jadi tautan
            return $this->tautan_lacak && preg_match('#^https?://#i', $this->tautan_lacak) ? $this->tautan_lacak : null;
        }

        return $this->kurir ? config("thriftlo.kurir.{$this->kurir}.tracking_url") : null;
    }

    // Data pelacakan sudah lengkap: resi untuk kurir biasa, layanan untuk kurir instan
    public function hasTrackingInfo(): bool
    {
        return $this->isInstant() ? $this->layanan_instan !== null : $this->nomor_resi !== null;
    }

    /**
     * Rapikan isian pelacakan: kolom yang tidak dipakai jenis kurir ini dikosongkan
     * (mis. tautan instan dibuang kalau penjual beralih ke JNE).
     *
     * @param  array{kurir: string, nomor_resi?: ?string, layanan_instan?: ?string, tautan_lacak?: ?string}  $tracking
     */
    private static function trackingAttributes(array $tracking): array
    {
        $instant = $tracking['kurir'] === self::KURIR_INSTAN;

        return [
            'kurir'          => $tracking['kurir'],
            'nomor_resi'     => ($tracking['nomor_resi'] ?? null) ?: null,
            'layanan_instan' => $instant ? $tracking['layanan_instan'] : null,
            'tautan_lacak'   => $instant ? (($tracking['tautan_lacak'] ?? null) ?: null) : null,
        ];
    }

    // Resi masih boleh dikoreksi penjual selama pembeli belum konfirmasi terima / dana belum cair
    public function trackingEditable(): bool
    {
        return $this->status === self::SHIPPED && !$this->isReleased();
    }

    // Penjual menandai dikirim beserta kurir dan nomor resi. Baris dikunci dan status dicek ulang
    // supaya klik ganda tidak menggeser dikirim_at (yang menentukan jadwal auto-release escrow).
    public function markShipped(array $tracking): bool
    {
        return DB::transaction(function () use ($tracking) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked || $locked->status !== self::AWAITING_SHIPMENT) {
                return false;
            }

            $locked->update([
                'status'     => self::SHIPPED,
                'dikirim_at' => now(),
                ...self::trackingAttributes($tracking),
            ]);
            Product::whereKey($locked->product_id)->lockForUpdate()->first()?->update(['status' => 'Sold Out']);

            $this->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    // Koreksi kurir/resi. dikirim_at sengaja tidak diubah supaya jadwal auto-release tidak bergeser.
    public function updateTracking(array $tracking): bool
    {
        return DB::transaction(function () use ($tracking) {
            $locked = static::whereKey($this->id)->lockForUpdate()->first();

            if (!$locked || !$locked->trackingEditable()) {
                return false;
            }

            $locked->update(self::trackingAttributes($tracking));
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
