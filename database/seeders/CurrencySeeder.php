<?php

namespace Database\Seeders;

use App\Models\Currency;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CurrencySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $currencies = [
                [
                    'code' => 'USD',
                    'name' => 'US Dollar',
                    'symbol' => '$',
                    'decimal_places' => 2,
                    'is_base' => true,
                ],
                [
                    'code' => 'SOS',
                    'name' => 'Somali Shilling',
                    'symbol' => 'Sh',
                    'decimal_places' => 2,
                    'is_base' => false,
                ],
            ];

            foreach ($currencies as $data) {
                // Preserve existing configuration on repeat runs.
                Currency::query()->firstOrCreate(
                    ['code' => $data['code']],
                    array_merge($data, [
                        'is_active' => true,
                    ])
                );
            }

            $baseCount = Currency::query()
                ->where('is_base', true)
                ->count();

            if ($baseCount !== 1) {
                throw new RuntimeException(
                    'Exactly one base currency must exist. ' .
                    'Review existing currency configuration.'
                );
            }

            $base = Currency::query()
                ->where('is_base', true)
                ->first();

            if (!$base->is_active) {
                throw new RuntimeException(
                    'The base currency must be active.'
                );
            }
        });
    }
}
