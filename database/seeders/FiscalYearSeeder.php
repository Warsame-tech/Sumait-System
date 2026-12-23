<?php

namespace Database\Seeders;

use App\Models\FiscalYear;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class FiscalYearSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {

            $start = CarbonImmutable::create(2026, 1, 1)
                ->startOfDay();

            $end = CarbonImmutable::create(2026, 12, 31)
                ->startOfDay();

            // Repeated runs must not overwrite existing settings.
            $existing = FiscalYear::query()
                ->where('code', 'FY2026')
                ->first();

            if ($existing) {
                return;
            }

            // Prevent overlapping financial years.
            $overlap = FiscalYear::query()
                ->whereDate('start_date', '<=', $end->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->exists();

            if ($overlap) {
                throw new RuntimeException(
                    'Cannot create FY2026 because its dates ' .
                    'overlap an existing fiscal year.'
                );
            }

            FiscalYear::query()->create([
                'code' => 'FY2026',
                'name' => 'Financial Year 2026',
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'status' => FiscalYear::STATUS_DRAFT,
                'is_current' => false,
                'opened_at' => null,
                'opened_by' => null,
                'closed_at' => null,
                'closed_by' => null,
                'notes' =>
                    'Initial fiscal year. Awaiting authorized opening.',
            ]);
        });
    }
}
