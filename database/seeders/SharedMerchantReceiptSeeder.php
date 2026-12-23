<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SharedMerchantReceiptSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $account = Account::query()->postable()->where('account_code', '110104')
                ->where('account_name', 'Merchant 301090')->lockForUpdate()->first();
            if (!$account) {
                throw new DomainException('Active, postable Merchant 301090 (110104) is required.');
            }
            AccountingSetting::query()->mapping('receipts', 'receipt_account')->lockForUpdate()->get();
            foreach (['consultation', 'laboratory'] as $area) {
                $mapping = AccountingSetting::query()->updateOrCreate([
                    'setting_group' => 'receipts', 'setting_key' => 'receipt_account',
                    'service_area' => $area, 'account_id' => $account->id,
                ], ['is_default' => true, 'is_active' => true]);
                AccountingSetting::query()->mapping('receipts', 'receipt_account')->where('service_area', $area)
                    ->whereKeyNot($mapping->id)->update(['is_default' => false]);
            }
        });
    }
}
