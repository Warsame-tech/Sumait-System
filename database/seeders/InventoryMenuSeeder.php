<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventoryMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            if (Submenu::where('route_name', 'procurement.stock-movements.index')->exists()) { return; }
            $sub = Submenu::firstOrCreate(['route_name' => 'procurement.inventory.index'], ['menu_id' => $menu->id, 'name' => 'Inventory Management', 'icon' => 'boxes', 'is_active' => true, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], ['can_view' => true]));
        });
    }
}
