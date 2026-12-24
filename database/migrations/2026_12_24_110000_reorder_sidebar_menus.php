<?php

use Database\Seeders\MenuOrderSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('menus')) {
            (new MenuOrderSeeder)->run();
        }
    }

    public function down(): void
    {
        // Order-only change; previous values are not restored.
    }
};
