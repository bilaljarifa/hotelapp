<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('reservation_key_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained();
            $table->foreignId('staff_id')->constrained('users');
            $table->enum('state', ['issued', 'returned']);
            $table->timestamp('recorded_at');
            $table->index(['reservation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_key_events');
    }
};
