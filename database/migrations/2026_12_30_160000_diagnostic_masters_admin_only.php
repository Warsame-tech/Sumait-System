<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Clinical → Diagnostic Groups, Diagnostic Templates and Diagnostic Tests are set up by the administrators only:
 * other groups lose these submenus; the Super Administrator can view, register and edit.
 */
return new class extends Migration
{
    private const ROUTES = ['diagnostic-groups.index', 'diagnostic-templates.index', 'diagnostic-tests.index'];

    public function up(): void
    {
        $admin = DB::table('groups')->where('name', 'Super Administrator')->value('id');
        $submenus = DB::table('submenus')->whereIn('route_name', self::ROUTES)->pluck('id');
        if ($submenus->isEmpty()) return;
        DB::table('permissions')->whereIn('submenu_id', $submenus)->when($admin, fn ($q) => $q->where('group_id', '!=', $admin))->delete();
        if (!$admin) return;
        $now = now();
        foreach ($submenus as $submenu) {
            $flags = ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'updated_at' => $now];
            DB::table('permissions')->where(['group_id' => $admin, 'submenu_id' => $submenu])->exists()
                ? DB::table('permissions')->where(['group_id' => $admin, 'submenu_id' => $submenu])->update($flags)
                : DB::table('permissions')->insert($flags + ['group_id' => $admin, 'submenu_id' => $submenu, 'can_delete' => false, 'can_approve' => false,
                    'can_verify' => false, 'can_post' => false, 'can_reverse' => false, 'created_at' => $now]);
        }
    }

    public function down(): void
    {
        // Removed group access is not restored automatically; grant it again in User Management → Group Permissions.
    }
};
