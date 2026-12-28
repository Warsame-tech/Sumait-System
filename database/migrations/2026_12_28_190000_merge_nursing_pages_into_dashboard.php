<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Patient Charts and Service Requests are managed from the Nursing Dashboard. Each group's
 * grants on those two menu items are added to its Nursing Dashboard grant (nothing a group
 * could do is lost), then the two menu items are removed.
 */
return new class extends Migration
{
    private const ABILITIES = ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_approve'];

    public function up(): void
    {
        $dashboard = DB::table('submenus')->where('route_name', 'nursing.dashboard.index')->value('id');
        $old = DB::table('submenus')->whereIn('route_name', ['nursing.chart.index', 'nursing.requests.index'])->pluck('id');
        if (!$dashboard || $old->isEmpty()) return;
        $abilities = array_values(array_filter(self::ABILITIES, fn ($c) => \Illuminate\Support\Facades\Schema::hasColumn('permissions', $c)));
        DB::transaction(function () use ($dashboard, $old, $abilities) {
            foreach (DB::table('permissions')->whereIn('submenu_id', $old)->get()->groupBy('group_id') as $groupId => $grants) {
                $merged = [];
                foreach ($abilities as $c) $merged[$c] = $grants->contains(fn ($g) => (bool) $g->$c);
                $current = DB::table('permissions')->where('group_id', $groupId)->where('submenu_id', $dashboard)->first();
                if ($current) {
                    foreach ($abilities as $c) $merged[$c] = $merged[$c] || (bool) $current->$c;
                    DB::table('permissions')->where('id', $current->id)->update($merged + ['updated_at' => now()]);
                } elseif (in_array(true, $merged, true)) {
                    DB::table('permissions')->insert($merged + ['group_id' => $groupId, 'submenu_id' => $dashboard, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('permissions')->whereIn('submenu_id', $old)->delete();
            DB::table('submenus')->whereIn('id', $old)->delete();
        });
    }

    public function down(): void
    {
        // The pages stay on the Nursing Dashboard; separate menu items are not restored.
    }
};
