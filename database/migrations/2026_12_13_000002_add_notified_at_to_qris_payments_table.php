<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * notified_at: kapan pemilik pembayaran sudah melihat "Pembayaran berhasil" (overlay di halaman bayar
     * atau banner di halaman berikutnya). Pembayaran paid dengan notified_at kosong memunculkan banner sekali.
     */
    public function up(): void
    {
        Schema::table('qris_payments', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable()->after('reviewed_at');
            // Dicek di setiap halaman berlayout market untuk pengguna yang login
            $table->index(['user_id', 'status', 'notified_at'], 'qris_payments_unnotified_index');
        });

        // Pembayaran yang sudah lunas sebelum fitur ini ada tidak perlu dimunculkan lagi sebagai banner
        DB::table('qris_payments')->where('status', 'paid')->whereNull('notified_at')
            ->update(['notified_at' => DB::raw('COALESCE(reviewed_at, updated_at)')]);
    }

    public function down(): void
    {
        Schema::table('qris_payments', function (Blueprint $table) {
            $table->dropIndex('qris_payments_unnotified_index');
            $table->dropColumn('notified_at');
        });
    }
};
