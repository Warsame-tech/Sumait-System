<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use App\Services\Procurement\StoreManagementService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StoreManagementSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $sub = Submenu::firstOrCreate(['route_name' => 'procurement.stores.index'], ['menu_id' => $menu->id, 'name' => 'Stores', 'icon' => 'warehouse', 'is_active' => true, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], ['can_view' => true, 'can_create' => true, 'can_edit' => true]));
            app(StoreManagementService::class)->initializeDefaults();
        }, 5);
    }
}
