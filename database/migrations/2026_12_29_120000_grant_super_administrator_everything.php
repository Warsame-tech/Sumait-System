<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Super Administrator group sees every page with every action, and its users see every dashboard,
 * so the whole flow of the system (doctor, nursing, laboratory, radiology, pharmacy...) can be followed.
 * Safe to run again: it only adds what is missing. Run it again after new pages are added
 * (php artisan migrate:refresh --path=database/migrations/2026_12_29_120000_grant_super_administrator_everything.php).
 */
return new class extends Migration
{
    private const FLAGS = ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_approve', 'can_verify', 'can_post', 'can_reverse'];

    public function up(): void
    {
        if (!Schema::hasTable('groups') || !Schema::hasTable('permissions') || !Schema::hasTable('submenus')) return;
        $group = DB::table('groups')->where('name', 'Super Administrator')->value('id');
        if (!$group) return;
        $now = now();
        $flags = array_values(array_filter(self::FLAGS, fn ($flag) => Schema::hasColumn('permissions', $flag)));
        foreach (DB::table('submenus')->pluck('id') as $submenu) {
            $values = array_fill_keys($flags, true);
            if (DB::table('permissions')->where(['group_id' => $group, 'submenu_id' => $submenu])->exists()) {
                DB::table('permissions')->where(['group_id' => $group, 'submenu_id' => $submenu])->update($values + ['updated_at' => $now]);
            } else {
                DB::table('permissions')->insert($values + ['group_id' => $group, 'submenu_id' => $submenu, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        if (!Schema::hasTable('dashboards') || !Schema::hasTable('dashboard_user')) return;
        foreach (DB::table('users')->where('group_id', $group)->pluck('id') as $user) {
            $hasDefault = DB::table('dashboard_user')->where(['user_id' => $user, 'is_default' => true])->exists();
            foreach (DB::table('dashboards')->where('is_active', true)->orderBy('id')->pluck('id') as $dashboard) {
                if (DB::table('dashboard_user')->where(['user_id' => $user, 'dashboard_id' => $dashboard])->exists()) continue;
                DB::table('dashboard_user')->insert(['user_id' => $user, 'dashboard_id' => $dashboard, 'is_default' => !$hasDefault, 'created_at' => $now, 'updated_at' => $now]);
                $hasDefault = true;
            }
        }
    }

    // Grants are not taken back automatically: a later change by an administrator would be lost.
    public function down(): void {}
};
