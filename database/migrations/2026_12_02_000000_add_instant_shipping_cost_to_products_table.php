<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Tarif kurir instan dalam Batam yang ditentukan penjual Batam per barang (Rupiah).
    // null = barang tidak menawarkan kurir instan di checkout.
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('ongkir_instan')->nullable()->after('shipping_options');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('ongkir_instan');
        });
    }
};
