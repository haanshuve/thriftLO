<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catatan penjual yang sudah diberi tahu tentang sebuah request One to Buy. Kunci unik
     * (request, penjual) menjamin satu penjual paling banyak sekali diberi tahu per request.
     */
    public function up(): void
    {
        Schema::create('product_request_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // Penjual yang diberi tahu
            $table->timestamp('created_at')->nullable();

            $table->unique(['product_request_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_request_notifications');
    }
};
