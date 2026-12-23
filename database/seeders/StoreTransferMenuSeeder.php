<?php

namespace Database\Seeders;

use App\Models\{Account, AccountingSetting, Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StoreTransferMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $sub = Submenu::firstOrCreate(['route_name' => 'procurement.store-transfers.index'], ['menu_id' => $menu->id, 'name' => 'Store Transfers', 'icon' => 'arrow-right-left', 'is_active' => true, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_approve' => true, 'can_post' => true]));
            $account = Account::where('account_code', '110304')->firstOrFail();
            if (! AccountingSetting::mapping('procurement', 'inventory_in_transit_account')->exists()) {
                AccountingSetting::create(['setting_group' => 'procurement', 'setting_key' => 'inventory_in_transit_account', 'service_area' => 'general', 'account_id' => $account->id, 'is_default' => true, 'is_active' => true]);
            }
        });
    }
}
