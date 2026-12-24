<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Registers the existing accounting setup pages (fiscal years, periods, journals,
 * cost centers, settings) under the Accounting menu. Safe to run repeatedly:
 * existing submenus and permission rows are left unchanged.
 */
class AccountingSetupMenuSeeder extends Seeder
{
    private const PAGES = [
        'accounting.fiscal-years.index' => ['Fiscal Years', 'calendar-days', 2],
        'accounting.periods.index' => ['Accounting Periods', 'calendar-range', 3],
        'accounting.journals.index' => ['Journal Entries', 'notebook-pen', 4],
        'accounting.cost-centers.index' => ['Cost Centers', 'network', 5],
        'accounting.settings.index' => ['Accounting Settings', 'settings-2', 6],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::query()->firstOrCreate(['name' => 'Accounting'], [
                'icon' => 'wallet', 'description' => 'Hospital general ledger',
                'sort_order' => (int) Menu::query()->max('sort_order') + 1, 'is_active' => true,
            ]);
            $superAdmins = Group::query()->where('name', 'Super Administrator')->where('is_active', true)->pluck('id');

            foreach (self::PAGES as $route => [$name, $icon, $order]) {
                $submenu = Submenu::query()->firstOrCreate(['route_name' => $route], [
                    'menu_id' => $menu->id, 'name' => $name, 'icon' => $icon,
                    'sort_order' => $order, 'is_active' => true,
                ]);
                foreach ($superAdmins as $groupId) {
                    Permission::query()->firstOrCreate(['group_id' => $groupId, 'submenu_id' => $submenu->id], [
                        'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_delete' => false,
                        'can_approve' => true, 'can_verify' => true, 'can_post' => true, 'can_reverse' => true,
                    ]);
                }
            }
        });
    }
}
