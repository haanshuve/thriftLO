<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\GeoPoint;
use App\Support\SellerLocation;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
  protected $fillable = [
    'name',
    'email',
    'google_id',
    'google_avatar_url',
    'avatar_path',
    'password',
    'role',
    'phone_number',
    'nama_toko',
    'lokasi_lapak',
    'kota_lapak',
    'cod_address',
    'cod_latitude',
    'cod_longitude',
    'ktp_number',
    'ktp_photo_path',
    'selfie_path',
    'seller_status',
];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'cod_latitude' => 'float',
            'cod_longitude' => 'float',
            'subscription_expires_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public const ROLE_LABELS = [
        'pembeli' => 'Pembeli',
        'penjual' => 'Penjual',
        'admin'   => 'Admin',
    ];

    public const ADMIN_CANNOT_BUY_MESSAGE = 'Akun admin tidak bisa membooking atau checkout barang. Gunakan akun pembeli untuk berbelanja.';

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function roleLabel(): string
    {
        return self::ROLE_LABELS[$this->role] ?? ucfirst((string) $this->role);
    }

    public const DEACTIVATED_MESSAGE = 'Akun kamu sedang dinonaktifkan oleh admin thriftLO. Hubungi admin bila menurutmu ini keliru.';

    // Dinonaktifkan admin: tidak bisa masuk dan sesi yang masih berjalan diakhiri
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    // Penjual yang boleh berjualan: lolos KYC dan akunnya tidak dinonaktifkan admin.
    // Barangnya hanya tayang selama syarat ini terpenuhi (Product::scopeVisibleInCatalog).
    public function isEligibleSeller(): bool
    {
        return $this->seller_status === 'verified' && !$this->isDeactivated();
    }

    public function scopeEligibleSeller(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->where('seller_status', 'verified')->whereNull('deactivated_at');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    // Ulasan (bintang + komentar) dari pembeli untuk penjual ini
    public function reviewsReceived()
    {
        return $this->hasMany(Review::class, 'seller_id');
    }

    /**
     * Rata-rata bintang dan jumlah ulasan penjual dalam satu query.
     *
     * @return array{average: float|null, count: int}
     */
    public function ratingSummary(): array
    {
        $row = $this->reviewsReceived()->selectRaw('AVG(rating) as average, COUNT(*) as total')->first();
        $count = (int) ($row->total ?? 0);

        return ['average' => $count > 0 ? round((float) $row->average, 1) : null, 'count' => $count];
    }

    // Lokasi lapak dari dropdown registrasi/profil; semua pilihan selain "Luar Batam" boleh COD
    protected static function booted(): void
    {
        // Akun dihapus (oleh pemilik atau admin): foto profilnya ikut dihapus dari volume
        static::deleted(function (User $user) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
        });
    }

    // Foto unggahan sendiri lebih diutamakan daripada foto akun Google
    public function avatarUrl(): ?string
    {
        if ($this->avatar_path) {
            return asset('storage/' . $this->avatar_path);
        }

        return $this->google_avatar_url ?: null;
    }

    public function isInBatam(): bool
    {
        return SellerLocation::isBatam($this->lokasi_lapak);
    }

    // Titik COD hanya berlaku untuk penjual di Batam yang sudah memasang pin
    public function hasCodPoint(): bool
    {
        return $this->isInBatam() && $this->cod_latitude !== null && $this->cod_longitude !== null;
    }

    public function codPointMapsUrl(): ?string
    {
        return $this->hasCodPoint() ? GeoPoint::googleMapsUrl($this->cod_latitude, $this->cod_longitude) : null;
    }

    // Lokasi untuk ditampilkan ke pembeli, mis. "Nagoya, Batam"
    public function locationLabel(): string
    {
        return SellerLocation::label($this->lokasi_lapak, $this->kota_lapak);
    }

    public function hasActiveSubscription(): bool
    {
        return $this->subscription_expires_at !== null && $this->subscription_expires_at->isFuture();
    }

    // Sisa hari langganan, dibulatkan ke atas (sisa 2 jam = 1 hari)
    public function subscriptionDaysLeft(): int
    {
        return $this->hasActiveSubscription()
            ? (int) ceil(now()->diffInDays($this->subscription_expires_at))
            : 0;
    }

    // Perpanjang dari tanggal habis kalau masih aktif, supaya sisa hari tidak hangus
    public function extendSubscription(int $days): void
    {
        $from = $this->hasActiveSubscription() ? $this->subscription_expires_at : now();

        $this->forceFill(['subscription_expires_at' => $from->copy()->addDays($days)])->save();
    }

    public function activeProductCount(): int
    {
        return $this->products()->active()->count();
    }

    public function canListMoreProducts(): bool
    {
        return $this->hasActiveSubscription()
            || $this->activeProductCount() < (int) config('thriftlo.subscription.free_product_limit');
    }
}
