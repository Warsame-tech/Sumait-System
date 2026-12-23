<?php

namespace Database\Seeders;

use App\Models\AccountType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountTypeSeeder extends Seeder
{
    /**
     * Seed the fundamental accounting classifications.
     */
    public function run(): void
    {
        $types = [
            [
                'code' => 'AST',
                'name' => 'Assets',
                'category' => AccountType::ASSET,
                'normal_balance' => AccountType::DEBIT,
                'description' =>
                    'Resources controlled by the hospital, including cash, receivables, inventory and equipment.',
            ],
            [
                'code' => 'LIA',
                'name' => 'Liabilities',
                'category' => AccountType::LIABILITY,
                'normal_balance' => AccountType::CREDIT,
                'description' =>
                    'Financial obligations, including suppliers, loans and accrued expenses.',
            ],
            [
                'code' => 'EQT',
                'name' => 'Equity',
                'category' => AccountType::EQUITY,
                'normal_balance' => AccountType::CREDIT,
                'description' =>
                    'Hospital capital, reserves and retained earnings.',
            ],
            [
                'code' => 'REV',
                'name' => 'Revenue',
                'category' => AccountType::REVENUE,
                'normal_balance' => AccountType::CREDIT,
                'description' =>
                    'Income earned from consultations, laboratory, radiology, pharmacy and other services.',
            ],
            [
                'code' => 'EXP',
                'name' => 'Expenses',
                'category' => AccountType::EXPENSE,
                'normal_balance' => AccountType::DEBIT,
                'description' =>
                    'Expenses incurred in providing hospital services and operating the hospital.',
            ],
        ];

        DB::transaction(function () use ($types) {
            foreach ($types as $type) {

                AccountType::query()->updateOrCreate(
                    [
                        'code' => $type['code'],
                    ],
                    [
                        'name' => $type['name'],
                        'category' => $type['category'],
                        'normal_balance' => $type['normal_balance'],
                        'description' => $type['description'],
                        'is_system' => true,
                        'is_active' => true,
                    ]
                );
            }
        });
    }
}
