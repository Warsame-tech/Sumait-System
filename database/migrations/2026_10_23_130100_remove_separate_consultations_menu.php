<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $ids = DB::table('submenus')->where('route_name', 'consultations.index')->pluck('id');
            DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
            DB::table('submenus')->whereIn('id', $ids)->delete();
        });
    }

    public function down(): void
    {
        // Consultation remains a patient action; do not recreate the removed menu.
    }
};
