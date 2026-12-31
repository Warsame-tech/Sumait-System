<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Laboratory Technician keeps only the pathology items under Clinical (Laboratory Orders, Pathology Master):
 * Radiology Orders belong to the Radiology Technician, and Procedure Orders are not laboratory work.
 */
return new class extends Migration
{
    private const ROUTES = ['clinical.orders.radiology', 'clinical.orders.procedure'];

    public function up(): void
    {
        $lab = DB::table('groups')->where('name', 'Laboratory Technician')->value('id');
        if (!$lab) return;
        $submenus = DB::table('submenus')->whereIn('route_name', self::ROUTES)->pluck('id');
        DB::table('permissions')->where('group_id', $lab)->whereIn('submenu_id', $submenus)->delete();
    }

    public function down(): void
    {
        // Removed group access is not restored automatically; grant it again in User Management → Group Permissions.
    }
};
