<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('city');
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
        });
        foreach (['super_admin', 'hotel_manager', 'receptionist', 'housekeeping'] as $code) {
            DB::table('roles')->insert(['code' => $code]);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('hotel_id')->nullable()->constrained();
            $table->foreignId('role_id')->nullable()->constrained();
        });
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->string('name');
            $table->unsignedInteger('rate_centimes');
            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->foreignId('room_type_id');
            $table->string('number');
            $table->enum('status', ['available', 'occupied', 'cleaning', 'maintenance']);
            $table->unique(['hotel_id', 'number']);
            $table->foreign(['hotel_id', 'room_type_id'])->references(['hotel_id', 'id'])->on('room_types');
        });
        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->string('name', 120);
            $table->string('email')->nullable();
            $table->timestamps();
            $table->index(['hotel_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guests');
        Schema::dropIfExists('rooms');
        Schema::dropIfExists('room_types');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropConstrainedForeignId('hotel_id');
        });
        Schema::dropIfExists('roles');
        Schema::dropIfExists('hotels');
    }
};
