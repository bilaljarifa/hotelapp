<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->foreignId('cleaner_id')->nullable()->constrained('users');
            $table->dateTime('cleaning_started_at')->nullable();
        });
        Schema::create('room_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained();
            $table->foreignId('from_room')->constrained('rooms');
            $table->foreignId('to_room')->constrained('rooms');
            $table->foreignId('staff_id')->constrained('users');
            $table->dateTime('moved_at');
        });
        Schema::create('drawer_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->date('business_date');
            $table->uuid('request_id');
            $table->unique(['hotel_id', 'request_id']);
            $table->foreignId('staff_id')->constrained('users');
            $table->unsignedBigInteger('opening_centimes');
            $table->unsignedBigInteger('cash_centimes');
            $table->unsignedBigInteger('counted_centimes');
            $table->dateTime('closed_at');
            $table->index(['hotel_id', 'business_date']);
        });
        Schema::table('folio_entries', fn (Blueprint $table) => $table->foreignId('drawer_closing_id')->nullable()->constrained('drawer_closings'));
        Schema::table('reservations', function (Blueprint $table) {
            $table->uuid('web_request_id')->nullable();
            $table->char('web_request_hash', 64)->nullable();
            $table->unique(['hotel_id', 'web_request_id']);
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'web_request_id']);
            $table->dropColumn(['web_request_id', 'web_request_hash']);
        });
        Schema::table('folio_entries', fn (Blueprint $table) => $table->dropConstrainedForeignId('drawer_closing_id'));
        Schema::dropIfExists('drawer_closings');
        Schema::dropIfExists('room_moves');
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cleaner_id');
            $table->dropColumn('cleaning_started_at');
        });
    }
};
