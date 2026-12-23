<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SupplierMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $submenu = Submenu::firstOrCreate(['route_name' => 'procurement.suppliers.index'], [
                'menu_id' => $menu->id, 'name' => 'Suppliers', 'icon' => 'truck', 'is_active' => true, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1,
            ]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($group) => Permission::firstOrCreate([
                'group_id' => $group->id, 'submenu_id' => $submenu->id,
            ], ['can_view' => true, 'can_create' => true, 'can_edit' => true]));
        });
    }
}
