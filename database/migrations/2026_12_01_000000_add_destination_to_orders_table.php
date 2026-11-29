<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tujuan pengiriman yang dipilih pembeli saat checkout Kirim, menggantikan tebakan dari teks alamat.
    // tujuan_batam: true = Dalam Batam, false = Luar Batam, null = pesanan lama sebelum pilihan ini ada.
    // kecamatan: kunci config('thriftlo.kecamatan_batam'), hanya diisi untuk tujuan Dalam Batam.
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('tujuan_batam')->nullable()->after('shipping_address');
            $table->string('kecamatan', 30)->nullable()->after('tujuan_batam');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['tujuan_batam', 'kecamatan']);
        });
    }
};
