<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pesanan Kirim dibayar lewat QRIS statis (verifikasi admin) sebelum escrow berjalan.
 * - orders.paid_at: kapan pembayaran disetujui. Pesanan lama dibiarkan null (statusnya tidak diubah);
 *   tampilan memakai created_at sebagai gantinya.
 * - qris_payments.order_id: pembayaran QRIS kini bisa untuk booking, langganan, ATAU pesanan Kirim.
 * Status baru orders.status ('Awaiting Payment', 'Cancelled') muat di kolom string yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('status');
        });

        Schema::table('qris_payments', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->unique()->after('subscription_payment_id')
                ->constrained('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qris_payments', function (Blueprint $table) {
            // Foreign key dan unique index dilepas dulu supaya drop kolom juga jalan di SQLite
            $table->dropForeign(['order_id']);
            $table->dropUnique(['order_id']);
            $table->dropColumn('order_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('paid_at');
        });
    }
};
