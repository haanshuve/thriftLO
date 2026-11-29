<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Nomor resi untuk pesanan Kirim. kurir = ekspedisi yang benar-benar dipakai penjual
    // (berbeda dari kolom courier = opsi pengiriman yang dipilih pembeli saat checkout).
    // dikirim_at menggantikan shipped_at: isinya disalin dulu, jadi jadwal auto-release
    // escrow pesanan yang sedang berjalan tidak bergeser. Tambah-salin-hapus (bukan rename)
    // supaya jalan juga di MariaDB < 10.5 yang belum mendukung RENAME COLUMN.
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('kurir', 30)->nullable()->after('courier');
            $table->string('nomor_resi', 30)->nullable()->after('kurir');
            $table->timestamp('dikirim_at')->nullable()->after('status');
        });

        DB::table('orders')->whereNotNull('shipped_at')->update(['dikirim_at' => DB::raw('shipped_at')]);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('shipped_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('shipped_at')->nullable()->after('status');
        });

        DB::table('orders')->whereNotNull('dikirim_at')->update(['shipped_at' => DB::raw('dikirim_at')]);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['kurir', 'nomor_resi', 'dikirim_at']);
        });
    }
};
