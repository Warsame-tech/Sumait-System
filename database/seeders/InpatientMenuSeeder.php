<?php

namespace Database\Seeders;

use App\Models\Dashboard;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InpatientMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name' => 'Inpatient'], ['icon' => 'bed-double', 'sort_order' => 36, 'is_active' => true]);
            $dashboards = Dashboard::whereIn('code', ['administration', 'clinical'])->pluck('id')->all();
            $menu->dashboards()->syncWithoutDetaching(array_fill_keys($dashboards, ['sort_order' => 36]));
            foreach (['dashboard' => 'Dashboard', 'rooms' => 'Rooms & Beds', 'policies' => 'Charging Policies', 'current' => 'Current Inpatients', 'billing' => 'IPD Billing'] as $key => $name) {
                $sub = Submenu::firstOrCreate(['route_name' => 'inpatient.'.$key.'.index'], ['menu_id' => $menu->id, 'name' => $name, 'icon' => 'bed-double', 'sort_order' => (array_search($key, ['dashboard', 'rooms', 'policies', 'current', 'billing']) + 1) * 10, 'is_active' => true]);
                Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], [
                    'can_view' => true, 'can_create' => in_array($key, ['rooms', 'policies', 'current', 'billing'], true), 'can_edit' => in_array($key, ['rooms', 'policies', 'current', 'billing'], true),
                ]));
            }
        });
    }
}
