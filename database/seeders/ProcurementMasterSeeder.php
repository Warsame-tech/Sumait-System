<?php

namespace Database\Seeders;

use App\Models\Dashboard;
use App\Models\Group;
use App\Models\ItemCategory;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProcurementMasterSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name' => 'Procurement'], ['icon' => 'clipboard-list', 'sort_order' => (int) Menu::max('sort_order') + 1, 'is_active' => true]);
            $menu = Menu::lockForUpdate()->findOrFail($menu->id);
            foreach (['item-categories' => ['Item Categories', 'layers'], 'items' => ['Item Master', 'package'], 'purchase-requests' => ['Purchase Requests', 'clipboard-list']] as $key => [$name,$icon]) {
                $submenu = Submenu::firstOrCreate(['route_name' => 'procurement.'.$key.'.index'], ['menu_id' => $menu->id, 'name' => $name, 'icon' => $icon, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1, 'is_active' => true]);
                if ($submenu->menu_id !== $menu->id) {
                    $submenu->update(['menu_id' => $menu->id]);
                }
                Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($group) => Permission::firstOrCreate(['group_id' => $group->id, 'submenu_id' => $submenu->id], ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_approve' => $key === 'purchase-requests']));
            }
            // Reuse dashboard placement; only initialize it for a newly introduced parent.
            if (! $menu->dashboards()->exists()) {
                $dashboard = Dashboard::where('code', 'administration')->first();
                if ($dashboard) {
                    $menu->dashboards()->syncWithoutDetaching([$dashboard->id => ['sort_order' => $menu->sort_order]]);
                }
            }
            foreach (['MED' => 'Medicines', 'LAB' => 'Laboratory Supplies', 'CON' => 'Medical Consumables', 'EQP' => 'Medical Equipment', 'OFF' => 'Office Supplies', 'GEN' => 'General Supplies'] as $code => $name) {
                ItemCategory::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
            }
        });
    }
}
