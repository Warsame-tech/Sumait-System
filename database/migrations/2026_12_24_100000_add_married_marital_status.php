<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Patient and employee forms list active marital statuses; add the missing "Married" option.
        DB::table('marital_statuses')->insertOrIgnore([
            'name' => 'Married',
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('marital_statuses')->where('name', 'Married')->delete();
    }
};
