<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HospitalChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $types = AccountType::query()
            ->pluck('id', 'category');

        foreach (['asset','liability','equity','revenue','expense'] as $type) {
            if (!isset($types[$type])) {
                throw new RuntimeException(
                    "Missing account type: {$type}. Run AccountTypeSeeder first."
                );
            }
        }

        /*
         * code, name, category, parent,
         * postable, control, manual, contra
         */
        $rows = [
            ['100000','Assets','asset',null,0,0,0,0],
            ['110000','Current Assets','asset','100000',0,0,0,0],
            ['110100','Cash and Cash Equivalents','asset','110000',0,0,0,0],
            ['110101','Cash on Hand','asset','110100',1,0,1,0],
            ['110102','Petty Cash','asset','110100',1,0,1,0],
            ['110103','Bank Current Account','asset','110100',1,0,1,0],
            ['110104','EVC Plus Clearing','asset','110100',1,0,0,0],
            ['110105','Other Mobile Money Clearing','asset','110100',1,0,0,0],

            ['110200','Receivables','asset','110000',0,0,0,0],
            ['110201','Patient Accounts Receivable','asset','110200',1,1,0,0],
            ['110202','Insurance Accounts Receivable','asset','110200',1,1,0,0],
            ['110203','Staff Advances','asset','110200',1,0,1,0],
            ['110204','Allowance for Doubtful Accounts','asset','110200',1,0,0,1],

            ['110300','Inventory Assets','asset','110000',0,0,0,0],
            ['110301','Pharmacy Inventory','asset','110300',1,1,0,0],
            ['110302','Medical Supplies Inventory','asset','110300',1,1,0,0],
            ['110303','General Store Inventory','asset','110300',1,1,0,0],
            ['110304','Inventory in Transit','asset','110300',1,1,0,0],
            ['110305','Inventory Valuation Allowance','asset','110300',1,0,0,1],

            ['110400','Prepayments and Deposits','asset','110000',0,0,0,0],
            ['110401','Prepaid Expenses','asset','110400',1,0,1,0],
            ['110402','Supplier Deposits','asset','110400',1,1,0,0],

            ['120000','Non-current Assets','asset','100000',0,0,0,0],
            ['120101','Land and Buildings','asset','120000',1,0,1,0],
            ['120102','Medical Equipment','asset','120000',1,0,1,0],
            ['120103','Computers and IT Equipment','asset','120000',1,0,1,0],
            ['120104','Furniture and Fixtures','asset','120000',1,0,1,0],
            ['120105','Vehicles','asset','120000',1,0,1,0],
            ['120106','Accumulated Depreciation','asset','120000',1,0,0,1],
            ['120107','Intangible Assets','asset','120000',1,0,1,0],
            ['120108','Accumulated Amortization','asset','120000',1,0,0,1],

            ['200000','Liabilities','liability',null,0,0,0,0],
            ['210000','Current Liabilities','liability','200000',0,0,0,0],
            ['210101','Trade Accounts Payable','liability','210000',1,1,0,0],
            ['210102','Accrued Expenses','liability','210000',1,0,1,0],
            ['210103','Salaries Payable','liability','210000',1,1,0,0],
            ['210104','Payroll Deductions Payable','liability','210000',1,1,0,0],
            ['210105','Patient Advances and Deposits','liability','210000',1,1,0,0],
            ['210106','Deferred Service Revenue','liability','210000',1,1,0,0],
            ['210107','Taxes Payable','liability','210000',1,1,0,0],
            ['210108','GRNI - Goods Received Not Invoiced','liability','210000',1,1,0,0],
            ['220000','Long-term Liabilities','liability','200000',0,0,0,0],
            ['220101','Long-term Loans Payable','liability','220000',1,0,1,0],

            ['300000','Equity','equity',null,0,0,0,0],
            ['310101','Hospital Capital','equity','300000',1,0,1,0],
            ['310102','Capital Contributions','equity','300000',1,0,1,0],
            ['310103','Retained Earnings','equity','300000',1,0,0,0],
            ['310104','Current Year Earnings','equity','300000',1,0,0,0],
            ['310105','Prior Period Adjustments','equity','300000',1,0,0,0],

            ['400000','Revenue','revenue',null,0,0,0,0],
            ['410000','Clinical Service Revenue','revenue','400000',0,0,0,0],
            ['410101','Consultation Revenue','revenue','410000',1,0,0,0],
            ['410102','OPD Service Revenue','revenue','410000',1,0,0,0],
            ['410103','Inpatient Service Revenue','revenue','410000',1,0,0,0],
            ['410104','Procedure Revenue','revenue','410000',1,0,0,0],
            ['410105','Nursing Service Revenue','revenue','410000',1,0,0,0],
            ['420000','Diagnostic Revenue','revenue','400000',0,0,0,0],
            ['420101','Laboratory Revenue','revenue','420000',1,0,0,0],
            ['420102','Radiology Revenue','revenue','420000',1,0,0,0],
            ['420103','Other Diagnostic Revenue','revenue','420000',1,0,0,0],
            ['430000','Pharmacy Revenue','revenue','400000',0,0,0,0],
            ['430101','Pharmacy Sales Revenue','revenue','430000',1,0,0,0],
            ['440000','Other Operating Revenue','revenue','400000',0,0,0,0],
            ['440101','Other Hospital Revenue','revenue','440000',1,0,0,0],
            ['440102','Discounts and Revenue Adjustments','revenue','440000',1,0,0,1],
            ['440103','Patient Refund Adjustments','revenue','440000',1,0,0,1],
            ['450101','Non-operating Income','revenue','400000',1,0,1,0],

            ['500000','Expenses','expense',null,0,0,0,0],
            ['510000','Clinical Cost of Services','expense','500000',0,0,0,0],
            ['510101','Clinical Consumables Expense','expense','510000',1,0,0,0],
            ['510102','Laboratory Consumables Expense','expense','510000',1,0,0,0],
            ['510103','Radiology Consumables Expense','expense','510000',1,0,0,0],
            ['510104','Pharmacy Cost of Goods Sold','expense','510000',1,0,0,0],
            ['510105','Medical Supplies Cost of Goods Sold','expense','510000',1,0,0,0],
            ['510106','Inventory Expiry and Write-off','expense','510000',1,0,0,0],
            ['510107','Inventory Price Variance','expense','510000',1,0,0,0],
            ['520000','Employee Costs','expense','500000',0,0,0,0],
            ['520101','Doctor Salary Expense','expense','520000',1,0,0,0],
            ['520102','Nursing Salary Expense','expense','520000',1,0,0,0],
            ['520103','Administration Salary Expense','expense','520000',1,0,0,0],
            ['520104','Employee Benefits Expense','expense','520000',1,0,0,0],
            ['530000','Administrative Expenses','expense','500000',0,0,0,0],
            ['530101','Utilities Expense','expense','530000',1,0,1,0],
            ['530102','Rent Expense','expense','530000',1,0,1,0],
            ['530103','Maintenance Expense','expense','530000',1,0,1,0],
            ['530104','IT and Software Expense','expense','530000',1,0,1,0],
            ['530105','Office Supplies Expense','expense','530000',1,0,1,0],
            ['530106','Bank and Mobile Money Charges','expense','530000',1,0,0,0],
            ['530107','Bad Debt Expense','expense','530000',1,0,0,0],
            ['530108','Depreciation Expense','expense','530000',1,0,0,0],
            ['530109','Amortization Expense','expense','530000',1,0,0,0],
            ['530110','Insurance Expense','expense','530000',1,0,1,0],
            ['530111','Security and Cleaning Expense','expense','530000',1,0,1,0],
            ['530112','Professional Fees','expense','530000',1,0,1,0],
            ['540101','Finance Costs','expense','500000',1,0,1,0],
        ];

        DB::transaction(function () use ($rows, $types) {
            $ids = [];

            foreach ($rows as [
                     $code, $name, $category, $parentCode,
                     $postable, $control, $manual, $contra
            ]) {
                if ($parentCode !== null && !isset($ids[$parentCode])) {
                    throw new RuntimeException(
                        "Parent account {$parentCode} missing for {$code}."
                    );
                }

                $normal = in_array($category, ['asset','expense'])
                    ? 'debit'
                    : 'credit';

                if ($contra) {
                    $normal = $normal === 'debit' ? 'credit' : 'debit';
                }

                // Never overwrite existing account configuration.
                $existing = Account::query()
                    ->where('account_code', $code)
                    ->first();

                if ($existing) {
                    if ($existing->account_type_id != $types[$category]) {
                        throw new RuntimeException(
                            "Existing account {$code} has a conflicting type."
                        );
                    }

                    if ($parentCode !== null &&
                        $existing->parent_id != $ids[$parentCode]) {
                        throw new RuntimeException(
                            "Existing account {$code} has a conflicting parent."
                        );
                    }

                    $ids[$code] = $existing->id;
                    continue;
                }

                $account = Account::query()->create([
                    'account_code' => $code,
                    'account_name' => $name,
                    'account_type_id' => $types[$category],
                    'parent_id' => $parentCode
                        ? $ids[$parentCode]
                        : null,
                    'normal_balance' => $normal,
                    'is_contra' => (bool) $contra,
                    'is_postable' => (bool) $postable,
                    'is_control_account' => (bool) $control,
                    'allow_manual_posting' => (bool) $manual,
                    'is_system' => true,
                    'is_active' => true,
                ]);

                $ids[$code] = $account->id;
            }
        });
    }
}
