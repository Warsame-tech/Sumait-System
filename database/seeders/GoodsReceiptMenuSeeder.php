<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GoodsReceiptMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $sub = Submenu::firstOrCreate(['route_name' => 'procurement.goods-receipts.index'], ['menu_id' => $menu->id, 'name' => 'Goods Receipts', 'icon' => 'package-check', 'is_active' => true, 'sort_order' => (int) $menu->submenus()->max('sort_order') + 1]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id], ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_verify' => true, 'can_post' => true, 'can_reverse' => true]));
            if (! AccountingSetting::mapping('procurement', 'grni_account')->where('service_area', 'general')->exists()) {
                $account = Account::postable()->where('account_code', '210108')->where('normal_balance', 'credit')->where('is_contra', false)->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->firstOrFail();
                AccountingSetting::create(['setting_group' => 'procurement', 'setting_key' => 'grni_account', 'service_area' => 'general', 'account_id' => $account->id, 'is_active' => true, 'is_default' => true]);
            }
        }, 5);
    }
}
