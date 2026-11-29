<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Kurir instan dalam Batam (orders.kurir = 'instan'): layanan yang dipakai (GoSend, Grab Express, ...)
    // dan tautan lacak opsional dari aplikasinya. Nomor telepon driver sengaja tidak disimpan.
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('layanan_instan', 20)->nullable()->after('nomor_resi');
            $table->string('tautan_lacak', 255)->nullable()->after('layanan_instan');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['layanan_instan', 'tautan_lacak']);
        });
    }
};
