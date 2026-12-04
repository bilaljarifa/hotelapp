<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->enum('status', ['available', 'occupied', 'cleaning', 'maintenance', 'cleaning_needed', 'out_of_service'])->change();
        });
        DB::table('rooms')->where('status', 'cleaning')->update(['status' => 'cleaning_needed']);
        DB::table('rooms')->where('status', 'maintenance')->update(['status' => 'out_of_service']);

        Schema::table('reservations', function (Blueprint $table) {
            $table->enum('status', ['confirmed', 'cancelled', 'checked_in', 'checked_out', 'no_show'])->default('confirmed')->change();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->unique(['hotel_id', 'id']);
        });
        Schema::table('guests', function (Blueprint $table) {
            $table->boolean('is_blacklisted')->default(false);
            $table->string('blacklist_reason')->nullable();
            $table->timestamp('blacklisted_at')->nullable();
        });
        Schema::table('hotels', fn (Blueprint $table) => $table->unsignedSmallInteger('tax_basis_points')->default(0));
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->foreignId('reservation_id')->unique();
            $table->foreign(['hotel_id', 'reservation_id'])->references(['hotel_id', 'id'])->on('reservations');
            $table->string('invoice_number')->unique();
            $table->json('items');
            foreach (['subtotal_mad', 'tax_mad', 'total_mad'] as $column) {
                $table->decimal($column, 18, 2);
            }
            $table->enum('payment_status', ['unpaid', 'paid', 'void'])->default('unpaid');
            $table->enum('payment_method', ['cash', 'card', 'transfer'])->nullable();
            $table->timestamp('issued_at');
        });
    }

    public function down(): void
    {
        if (DB::table('invoices')->exists() || DB::table('reservations')->whereNotIn('status', ['confirmed', 'cancelled'])->exists()) {
            throw new RuntimeException('Export or archive stay and invoice records before reverting the front-desk schema.');
        }
        Schema::dropIfExists('invoices');
        Schema::table('hotels', fn (Blueprint $table) => $table->dropColumn('tax_basis_points'));
        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn(['is_blacklisted', 'blacklist_reason', 'blacklisted_at']));
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropUnique(['hotel_id', 'id']);
            $table->dropColumn(['checked_in_at', 'checked_out_at']);
            $table->enum('status', ['confirmed', 'cancelled'])->default('confirmed')->change();
        });
        DB::table('rooms')->where('status', 'cleaning_needed')->update(['status' => 'cleaning']);
        DB::table('rooms')->where('status', 'out_of_service')->update(['status' => 'maintenance']);
        Schema::table('rooms', fn (Blueprint $table) => $table->enum('status', ['available', 'occupied', 'cleaning', 'maintenance'])->change());
    }
};
