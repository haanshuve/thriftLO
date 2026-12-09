<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pembayaran biaya booking lewat QRIS statis merchant (PAYMENT_DRIVER=qris_static). Tidak ada
 * notifikasi otomatis: pembeli mengunggah bukti bayar, admin menyetujui atau menolak.
 * - base_amount + unique_code = total_amount (nominal yang harus dibayar persis).
 * - active_total: = total_amount selama pembayaran masih berjalan (pending/submitted/rejected), NULL
 *   setelah selesai. Unique index di kolom ini menjamin dua pembayaran aktif tidak pernah punya
 *   nominal yang sama, jadi mutasi di GoPay Merchant selalu bisa dicocokkan ke satu booking.
 *   (MySQL tidak punya partial index; pola sama dengan bookings.active_product_id.)
 * - proof_path: path di disk privat (storage/app/private), tidak pernah di disk public.
 * Payload QRIS tidak disimpan: QR dirender ulang dari config setiap kali halaman dibuka.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qris_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 20);
            $table->unsignedInteger('base_amount');
            $table->unsignedTinyInteger('unique_code')->default(0);
            $table->unsignedInteger('total_amount');
            $table->unsignedInteger('active_total')->nullable()->unique();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->string('proof_path')->nullable();
            $table->timestamp('proof_uploaded_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qris_payments');
    }
};
