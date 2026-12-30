<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingSetting;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Accounts used by IPD Billing (Accounting Settings → Inpatient). Uses the existing chart of accounts and
 * creates only the accounts that are missing. A mapping that already exists, even a disabled one, is kept.
 * Laboratory and Radiology charges use their own Revenue mappings; Pharmacy posts its own sales.
 */
class InpatientBillingAccountSeeder extends Seeder
{
    /** key => [account code, account name, parent code, debit contra?] */
    public const ACCOUNTS = [
        'bed_revenue_account' => ['410106', 'Room and Bed Revenue', '410000', false],
        'nursing_revenue_account' => ['410105', 'Nursing Service Revenue', '410000', false],
        'procedure_revenue_account' => ['410104', 'Procedure Revenue', '410000', false],
        'package_revenue_account' => ['410107', 'IPD Package Revenue', '410000', false],
        'doctor_visit_revenue_account' => ['410108', 'Doctor Visit Revenue', '410000', false],
        'service_revenue_account' => ['410103', 'Inpatient Service Revenue', '410000', false],
        'discount_account' => ['440205', 'Inpatient Discounts', '440000', true],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            AccountingSetting::query()->where('setting_group', 'inpatient')->lockForUpdate()->get();
            foreach (self::ACCOUNTS as $key => [$code, $name, $parentCode, $contra]) {
                if (AccountingSetting::query()->mapping('inpatient', $key)->exists()) continue;
                $parent = Account::query()->where('account_code', $parentCode)->first();
                if (!$parent) throw new DomainException('The '.$parentCode.' parent account is required for '.$name.'.');
                $account = Account::query()->firstOrCreate(['account_code' => $code], [
                    'account_name' => $name, 'account_type_id' => $parent->account_type_id, 'parent_id' => $parent->id,
                    'normal_balance' => $contra ? 'debit' : 'credit', 'is_contra' => $contra, 'is_active' => true, 'is_postable' => true,
                    'is_control_account' => false, 'allow_manual_posting' => !$contra,
                    'description' => $name.' from IPD Billing.',
                ]);
                if (!$account->canReceivePosting(false) || $account->is_contra !== $contra || $account->normal_balance !== ($contra ? 'debit' : 'credit')) {
                    throw new DomainException('Account '.$code.' cannot be used for '.$name.'. Check it in the Chart of Accounts.');
                }
                AccountingSetting::query()->create(['setting_group' => 'inpatient', 'setting_key' => $key,
                    'service_area' => AccountingSetting::discountServiceArea('inpatient', $key) ?? 'general',
                    'account_id' => $account->id, 'is_default' => true, 'is_active' => true]);
            }
        });
    }
}
