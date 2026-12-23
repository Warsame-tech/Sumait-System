<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountingReportsMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $accounting = Menu::query()->where('name', 'Accounting')->first();
            $menu = Menu::query()->firstOrCreate(['name' => 'Accounting Reports'], [
                'icon' => 'chart-no-axes-combined', 'description' => 'Posted general ledger and trial balance reports',
                'sort_order' => $accounting ? $accounting->sort_order + 1 : (int) Menu::query()->max('sort_order') + 1,
                'is_active' => true,
            ]);
            if ($accounting) {
                foreach ($accounting->dashboards as $dashboard) {
                    $menu->dashboards()->syncWithoutDetaching([$dashboard->id => ['sort_order' => $dashboard->pivot->sort_order + 1]]);
                }
            }
            foreach (['general-ledger' => ['General Ledger', 'book-open'], 'trial-balance' => ['Trial Balance', 'scale']] as $key => [$name, $icon]) {
                $submenu = Submenu::query()->firstOrCreate(['route_name' => 'accounting.reports.'.$key], [
                    'menu_id' => $menu->id, 'name' => $name, 'icon' => $icon,
                    'sort_order' => $key === 'general-ledger' ? 1 : 2, 'is_active' => true,
                ]);
                $groupIds = Permission::query()->whereHas('submenu', fn ($query) => $query->where('route_name', 'accounting.journals.index')
                    ->where('is_active', true)->whereHas('menu', fn ($menu) => $menu->where('is_active', true)))
                    ->where('can_view', true)->pluck('group_id')->merge(Group::query()->where('name', 'Super Administrator')->pluck('id'))->unique();
                foreach ($groupIds as $groupId) {
                    Permission::query()->firstOrCreate(['group_id' => $groupId, 'submenu_id' => $submenu->id], ['can_view' => true]);
                }
            }
        });
    }
}
