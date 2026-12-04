<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['rooms', 'guests'] as $parent) {
            Schema::table($parent, fn (Blueprint $table) => $table->unique(['hotel_id', 'id']));
        }
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->foreignId('guest_id');
            $table->foreignId('room_id');
            $table->date('arrival');
            $table->date('departure');
            $table->unsignedInteger('nightly_centimes');
            $table->unsignedBigInteger('total_centimes');
            $table->enum('status', ['confirmed', 'cancelled'])->default('confirmed');
            $table->timestamps();
            $table->foreign(['hotel_id', 'room_id'])->references(['hotel_id', 'id'])->on('rooms');
            $table->foreign(['hotel_id', 'guest_id'])->references(['hotel_id', 'id'])->on('guests');
            $table->index(['hotel_id', 'room_id', 'status', 'arrival', 'departure'], 'reservation_availability');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        foreach (['rooms', 'guests'] as $parent) {
            Schema::table($parent, fn (Blueprint $table) => $table->dropUnique(['hotel_id', 'id']));
        }
    }
};
