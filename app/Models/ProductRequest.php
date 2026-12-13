<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Notifications\ProductRequestMatched;
use App\Support\Notify;
use Illuminate\Support\Facades\DB;

class ProductRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'nama_barang',
        'kategori',
        'budget_maksimal',
        'lokasi_cod',
        'deskripsi',
        'status',
    ];

    // Batas penjual yang diberi tahu per request, supaya satu request tidak memicu email massal
    public const MAX_NOTIFIED_SELLERS = 20;

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Beri tahu penjual terverifikasi yang punya barang Available di kategori yang sama.
     * Pemilik request dilewati. Tiap penjual dicatat dulu di product_request_notifications
     * (unik per request+penjual), dan hanya yang baru tercatat yang dikirimi notifikasi, jadi
     * pemanggilan ulang tidak pernah mengirim ganda. Mengembalikan jumlah penjual yang diberi tahu.
     */
    public function notifyMatchingSellers(): int
    {
        $sellers = User::where('role', 'penjual')
            ->eligibleSeller()
            ->whereKeyNot($this->user_id)
            ->whereHas('products', fn ($q) => $q->where('status', 'Available')
                ->where('kategori', $this->kategori)
                ->whereNull('taken_down_at'))
            ->whereNotIn('id', DB::table('product_request_notifications')
                ->where('product_request_id', $this->id)
                ->select('user_id'))
            ->orderBy('id')
            ->limit(self::MAX_NOTIFIED_SELLERS)
            ->get();

        $notified = 0;
        foreach ($sellers as $seller) {
            $claimed = DB::table('product_request_notifications')->insertOrIgnore([
                'product_request_id' => $this->id,
                'user_id'            => $seller->id,
                'created_at'         => now(),
            ]);

            if ($claimed === 0) {
                continue;
            }

            // Satu per satu: email yang gagal ke satu penjual tidak menahan penjual lain
            Notify::quietly($seller, new ProductRequestMatched($this));
            $notified++;
        }

        return $notified;
    }
}
