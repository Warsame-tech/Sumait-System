<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ServiceDiscountAccountSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $general = Account::query()->where('account_code', '440102')->where('account_name', 'Discounts and Revenue Adjustments')
                ->lockForUpdate()->first();
            if (!$general || !$general->is_active || !$general->is_contra || $general->normal_balance !== 'debit') {
                throw new DomainException('The existing Discounts and Revenue Adjustments contra-revenue account is required.');
            }
            AccountingSetting::query()->whereIn('setting_group', ['billing', 'pharmacy', 'laboratory', 'radiology', 'general'])
                ->lockForUpdate()->get();
            foreach ([
                ['consultation', 'billing', 'consultation_discount_account', '440201', 'Consultation Discounts'],
                ['laboratory', 'laboratory', 'discount_account', '440202', 'Laboratory Discounts'],
                ['pharmacy', 'pharmacy', 'discount_account', '440203', 'Pharmacy Discounts'],
                ['radiology', 'radiology', 'discount_account', '440204', 'Radiology Discounts'],
                ['general', 'general', 'discount_account', '440102', 'Discounts and Revenue Adjustments'],
            ] as [$area, $group, $key, $code, $name]) {
                $account = Account::query()->firstOrCreate(['account_code' => $code], [
                    'account_name' => $name, 'account_type_id' => $general->account_type_id, 'parent_id' => $general->parent_id,
                    'normal_balance' => 'debit', 'is_contra' => true, 'is_active' => true, 'is_postable' => true,
                    'is_control_account' => false, 'allow_manual_posting' => false,
                    'description' => $name.' recorded separately for service reporting.',
                ]);
                if ($account->account_name !== $name || !$account->canReceivePosting(false)
                    || !$account->is_contra || $account->normal_balance !== 'debit') {
                    throw new DomainException('Account '.$code.' conflicts with the required '.$name.' account.');
                }
                $current = AccountingSetting::query()->mapping($group, $key)->where('is_default', true)->first();
                if ($current && $current->account_id !== $general->id && $current->account_id !== $account->id) {
                    throw new DomainException('Review the existing '.$name.' default before changing its ledger account.');
                }
                // Move the former general consultation mapping to its dedicated account; journals retain their original account IDs.
                if ($current) {
                    $current->update(['is_default' => false]);
                }
                AccountingSetting::query()->updateOrCreate([
                    'setting_group' => $group, 'setting_key' => $key, 'service_area' => $area, 'account_id' => $account->id,
                ], ['is_default' => true, 'is_active' => true]);
                if ($area === 'consultation') {
                    AccountingSetting::query()->mapping($group, $key)->where('account_id', $general->id)
                        ->update(['is_active' => false, 'is_default' => false]);
                }
            }
        });
    }
}
