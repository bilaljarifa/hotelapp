<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('folio_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id');
            $table->foreignId('reservation_id');
            $table->foreign(['hotel_id', 'reservation_id'])->references(['hotel_id', 'id'])->on('reservations');
            $table->uuid('request_id');
            $table->unique(['reservation_id', 'request_id']);
            $table->enum('kind', ['charge', 'deposit', 'payment']);
            $table->string('description', 120)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_centimes');
            $table->enum('payment_method', ['cash', 'card', 'transfer'])->nullable();
            $table->foreignId('posted_by')->constrained('users');
            $table->dateTime('posted_at');
            $table->index(['hotel_id', 'posted_at']);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('folio_entries')->exists()) {
            throw new RuntimeException('The guest accounts contain financial records. Archive them before reverting.');
        }
        Schema::dropIfExists('folio_entries');
    }
};
