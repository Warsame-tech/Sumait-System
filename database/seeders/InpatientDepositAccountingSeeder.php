<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use Illuminate\Database\Seeder;

class InpatientDepositAccountingSeeder extends Seeder
{
    public function run(): void
    {
        // Existing ledger only; never replace a configured or deliberately disabled mapping.
        if (AccountingSetting::mapping('inpatient', 'deposit_account')->exists()) {
            return;
        }
        $account = Account::postable()->where('account_code', '210105')->where('normal_balance', 'credit')->where('is_contra', false)
            ->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->first();
        if (! $account) {
            return;
        }
        AccountingSetting::create(['setting_group' => 'inpatient', 'setting_key' => 'deposit_account', 'service_area' => 'general',
            'account_id' => $account->id, 'is_default' => true, 'is_active' => true]);
    }
}
