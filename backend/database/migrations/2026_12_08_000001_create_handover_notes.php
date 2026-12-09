<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('handover_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->foreignId('reservation_id')->nullable()->constrained();
            $table->text('message');
            $table->foreignId('posted_by')->constrained('users');
            $table->dateTime('posted_at');
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->dateTime('handled_at')->nullable();
            $table->index(['hotel_id', 'handled_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('handover_notes');
    }
};
