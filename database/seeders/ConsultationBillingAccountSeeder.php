<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ConsultationBillingAccountSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            AccountingSetting::query()->where('setting_group', 'billing')->lockForUpdate()->get();
            // Existing hospital chart accounts; preserve any eligible configured defaults.
            foreach ([
                'receivable_account' => ['110201', 'Patient Accounts Receivable'],
                'consultation_revenue_account' => ['410101', 'Consultation Revenue'],
            ] as $key => [$code, $name]) {
                if (AccountingSetting::resolveAccountId('billing', $key)) {
                    continue;
                }
                if (AccountingSetting::query()->mapping('billing', $key)->where('service_area', 'general')
                    ->where('is_default', true)->exists()) {
                    throw new DomainException('An unavailable default exists for '.$key.'. Correct it in Accounting Settings.');
                }
                $account = Account::query()->postable()->where('account_code', $code)->where('account_name', $name)->lockForUpdate()->first();
                if (!$account) {
                    throw new DomainException('Configure an eligible '.$name.' account in Accounting Settings.');
                }
                $mapping = AccountingSetting::query()->firstOrNew([
                    'setting_group' => 'billing', 'setting_key' => $key,
                    'service_area' => 'general', 'account_id' => $account->id,
                ]);
                if ($mapping->exists && !$mapping->is_active) {
                    throw new DomainException('The '.$name.' mapping is inactive. Review it in Accounting Settings.');
                }
                $mapping->fill(['is_active' => true, 'is_default' => true])->save();
            }
            $this->call(ServiceDiscountAccountSeeder::class);
        });
    }
}
