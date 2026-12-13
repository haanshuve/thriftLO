<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chat real-time lewat polling. Tidak ada tabel percakapan: satu percakapan adalah pasangan
     * (sender_id, receiver_id) dua arah, jadi pengganti index (conversation_id, id) adalah
     * (sender_id, receiver_id, id), dipakai tiap arah untuk "pesan setelah id X".
     * (receiver_id, is_read) melayani hitungan pesan belum dibaca di navbar.
     * client_id: id buatan browser untuk pesan yang dikirim lewat AJAX, supaya kirim ulang
     * (retry setelah jaringan putus) tidak membuat pesan ganda. Unik per pengirim.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('client_id', 64)->nullable()->after('is_read');

            $table->index(['sender_id', 'receiver_id', 'id'], 'messages_pair_id_index');
            $table->index(['receiver_id', 'is_read'], 'messages_receiver_unread_index');
            $table->unique(['sender_id', 'client_id'], 'messages_sender_client_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique('messages_sender_client_id_unique');
            $table->dropIndex('messages_receiver_unread_index');
            $table->dropIndex('messages_pair_id_index');
            $table->dropColumn('client_id');
        });
    }
};
