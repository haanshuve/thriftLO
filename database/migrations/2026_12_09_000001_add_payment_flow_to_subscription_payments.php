<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Langganan penjual dibayar lewat PAYMENT_DRIVER (qris_static atau midtrans), bukan simulasi lagi.
 * subscription_payments menjadi tagihan: pending -> paid (masa aktif diperpanjang) | expired | failed.
 * Baris lama (simulasi/migrasi) sudah lunas, jadi status default 'paid'.
 * - payment_order_id: order_id Midtrans (TL-SUB-...), kunci pencarian webhook.
 * - payment_qr_string/payment_expires_at/payment_status: sama dengan kolom gateway di bookings.
 * qris_payments kini bisa mengacu ke booking ATAU ke pembayaran langganan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->string('status', 20)->default('paid')->after('days');
            $table->string('payment_order_id', 64)->nullable()->unique()->after('status');
            $table->string('payment_status', 20)->nullable()->after('payment_order_id');
            $table->text('payment_qr_string')->nullable()->after('payment_status');
            $table->timestamp('payment_expires_at')->nullable()->after('payment_qr_string');
            $table->index(['user_id', 'status']);
        });

        Schema::table('qris_payments', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->nullable()->change();
            $table->foreignId('subscription_payment_id')->nullable()->unique()->after('booking_id')
                ->constrained('subscription_payments')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qris_payments', function (Blueprint $table) {
            // Foreign key dan unique index dilepas dulu supaya drop kolom juga jalan di SQLite
            $table->dropForeign(['subscription_payment_id']);
            $table->dropUnique(['subscription_payment_id']);
            $table->dropColumn('subscription_payment_id');
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropUnique(['payment_order_id']);
            $table->dropColumn(['status', 'payment_order_id', 'payment_status', 'payment_qr_string', 'payment_expires_at']);
        });
    }
};
