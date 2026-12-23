<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PurchaseRequestApprovalMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $submenu = Submenu::firstOrCreate(['route_name' => 'procurement.purchase-request-approvals.index'], [
                'menu_id' => $menu->id, 'name' => 'Purchase Request Approvals', 'icon' => 'clipboard-check',
                'sort_order' => (int) $menu->submenus()->max('sort_order') + 1, 'is_active' => true,
            ]);
            $groups = Permission::where('can_view', true)->where('can_approve', true)
                ->whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.purchase-requests.index')->where('is_active', true))
                ->pluck('group_id')->merge(Group::where('name', 'Super Administrator')->where('is_active', true)->pluck('id'))->unique();
            Group::whereIn('id', $groups)->where('is_active', true)->each(fn ($group) => Permission::firstOrCreate([
                'group_id' => $group->id, 'submenu_id' => $submenu->id,
            ], ['can_view' => true, 'can_approve' => true, 'can_create' => false, 'can_edit' => false]));
        });
    }
}
