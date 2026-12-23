<?php

namespace Database\Seeders;

use App\Models\{Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DiagnosticMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // Reuse Clinical when present; this installation may not yet have that parent.
            $menu = Menu::query()->firstOrCreate(['name' => 'Clinical'], [
                'icon' => 'stethoscope', 'description' => 'Clinical services and master configuration',
                'sort_order' => (int) Menu::query()->max('sort_order') + 1, 'is_active' => true,
            ]);
            $menu = Menu::query()->lockForUpdate()->findOrFail($menu->id);
            $dashboard = \App\Models\Dashboard::query()->where('code', 'clinical')->first();
            if ($dashboard && !$menu->dashboards()->where('dashboards.id', $dashboard->id)->exists()) {
                $menu->dashboards()->syncWithoutDetaching([$dashboard->id => ['sort_order' => $menu->sort_order]]);
            }
            foreach (['diagnostic-groups' => 'Diagnostic Groups', 'diagnostic-templates' => 'Diagnostic Templates', 'diagnostic-tests' => 'Diagnostic Tests'] as $route => $name) {
                $submenu = Submenu::query()->firstOrCreate(['route_name' => $route.'.index'], [
                    'menu_id' => $menu->id, 'name' => $name, 'icon' => 'scan',
                    'description' => 'Radiology and medical imaging master configuration',
                    'sort_order' => (int) $menu->submenus()->max('sort_order') + 1, 'is_active' => true,
                ]);
                if ($submenu->menu_id !== $menu->id) $submenu->update(['menu_id' => $menu->id]);
                Group::query()->where('name', 'Super Administrator')->where('is_active', true)->each(function (Group $group) use ($submenu) {
                    Permission::query()->firstOrCreate(['group_id' => $group->id, 'submenu_id' => $submenu->id], [
                        'can_view' => true, 'can_create' => true, 'can_edit' => true,
                    ]);
                });
            }
        });
    }
}
