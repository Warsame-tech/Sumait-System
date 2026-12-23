<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PharmacyMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name' => 'Pharmacy'], ['icon' => 'pill', 'sort_order' => 35, 'is_active' => true]);
            $position = 0;
            foreach (['pharmacy.requests.index' => 'Requested Medicines', 'pharmacy.sales.index' => 'Sales & Dispensing', 'pharmacy.medicines.index' => 'Medicines & Pricing', 'pharmacy.returns.index' => 'Returns', 'pharmacy.reports.index' => 'Reports'] as $route => $name) {
                $position += 10;
                $sub = Submenu::firstOrCreate(['route_name' => $route], ['menu_id' => $menu->id, 'name' => $name, 'icon' => 'pill', 'sort_order' => $position, 'is_active' => true]);
                $sub->update(['sort_order' => $position]);
                Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], array_fill_keys(['can_view', 'can_create', 'can_edit', 'can_approve', 'can_post', 'can_reverse'], true)));
            }
        });
    }
}
