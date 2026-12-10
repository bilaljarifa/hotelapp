<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('hotels')->where(['slug' => 'amande', 'name' => 'Hôtel Amande'])
            ->update(['name' => 'Town Hotel Kenitra', 'city' => 'Kenitra']);
    }

    public function down(): void
    {
        DB::table('hotels')->where(['slug' => 'amande', 'name' => 'Town Hotel Kenitra', 'city' => 'Kenitra'])
            ->update(['name' => 'Hôtel Amande', 'city' => 'Marrakech']);
    }
};
