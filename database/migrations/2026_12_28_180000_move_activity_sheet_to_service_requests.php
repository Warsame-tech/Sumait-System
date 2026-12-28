<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The Daily Activity Sheet now opens from the Service Requests page and uses the Patient Charts
 * permission, so its own Nursing menu item (and that item's grants) is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('submenus')->where('route_name', 'nursing.activity.index')->pluck('id');
        DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
        DB::table('submenus')->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
        // Nothing to restore: the sheet keeps working from Service Requests.
    }
};
