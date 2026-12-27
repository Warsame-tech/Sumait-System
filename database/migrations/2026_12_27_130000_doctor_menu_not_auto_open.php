<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The Doctor menu should behave like the other menus instead of always being expanded. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('menus', 'is_auto_open')) {
            DB::table('menus')->where('name', 'Doctor')->update(['is_auto_open' => false, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('menus', 'is_auto_open')) {
            DB::table('menus')->where('name', 'Doctor')->update(['is_auto_open' => true, 'updated_at' => now()]);
        }
    }
};
