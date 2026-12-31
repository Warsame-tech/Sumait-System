<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Complete Blood Count (CBC) – Differential: the 29 parameters and reference ranges of the hospital's
 * CBC-DIFF analyzer report (Dr. Sumait Hospital, 27-12-2026). These become the only active CBC parameters.
 * Ranges are adult ranges for all sexes, as printed on that report. Idempotent; uses the test with code LAB-CBC.
 *
 *   php artisan db:seed --class=CbcDifferentialSeeder --force
 */
class CbcDifferentialSeeder extends Seeder
{
    public const SOURCE = 'Dr. Sumait Hospital CBC-DIFF analyzer report, 27-12-2026';
    public const METHOD = 'WB CBC-DIFF analyzer';

    /** [code, name on the report, unit, decimals, low, high, required] in report order. */
    public const PARAMETERS = [
        ['WBC', 'WBC', '10^9/L', 2, '4.00', '10.00', true],
        ['NEUT-PCT', 'Neut%', '%', 1, '50.0', '70.0', true],
        ['LYM-PCT', 'Lym%', '%', 1, '20.0', '40.0', true],
        ['MON-PCT', 'Mon%', '%', 1, '3.0', '12.0', true],
        ['EOS-PCT', 'Eos%', '%', 1, '0.5', '5.0', true],
        ['BAS-PCT', 'Bas%', '%', 1, '0.0', '1.0', true],
        ['NEUT-ABS', 'Neut#', '10^9/L', 2, '2.00', '7.00', true],
        ['LYM-ABS', 'Lym#', '10^9/L', 2, '0.80', '4.00', true],
        ['MON-ABS', 'Mono#', '10^9/L', 2, '0.12', '1.20', true],
        ['EOS-ABS', 'Eos#', '10^9/L', 2, '0.02', '0.50', true],
        ['BAS-ABS', 'Bas#', '10^9/L', 2, '0.00', '0.10', true],
        ['RBC', 'RBC', '10^12/L', 2, '4.00', '5.50', true],
        ['HB', 'HGB', 'g/dL', 1, '12.0', '16.0', true],
        ['HCT', 'HCT', '%', 1, '40.0', '54.0', true],
        ['MCV', 'MCV', 'fL', 1, '80.0', '100.0', true],
        ['MCH', 'MCH', 'pg', 1, '27.0', '34.0', true],
        ['MCHC', 'MCHC', 'g/dL', 1, '32.0', '36.0', true],
        ['RDW-CV', 'RDW-CV', '%', 1, '11.0', '16.0', true],
        ['RDW-SD', 'RDW-SD', 'fL', 1, '35.0', '56.0', true],
        ['PLT', 'PLT', '10^9/L', 0, '100', '300', true],
        ['MPV', 'MPV', 'fL', 1, '6.5', '12.0', true],
        ['PDW', 'PDW', null, 1, '9.0', '17.0', true],
        ['PCT', 'PCT', '%', 3, '0.108', '0.282', true],
        ['ALY-PCT', 'ALY%', '%', 1, '0.0', '2.0', false],
        ['LIC-PCT', 'LIC%', '%', 1, '0.0', '2.5', false],
        ['ALY-ABS', 'ALY#', '10^9/L', 2, '0.00', '0.20', false],
        ['LIC-ABS', 'LIC#', '10^9/L', 2, '0.00', '0.20', false],
        ['NLR', 'NLR', null, 2, '0.00', '99.99', false],
        ['PLR', 'PLR', null, 2, '0.00', '9999.99', false],
    ];

    public function run(): void
    {
        $n = self::apply();
        $this->command?->info($n ? "CBC: $n parameters with reference ranges." : 'CBC test (LAB-CBC) not found; nothing changed.');
    }

    /** Returns the number of CBC parameters set up (0 when the CBC test does not exist). */
    public static function apply(): int
    {
        $test = DB::table('pathology_tests')->where('service_code', 'LAB-CBC')->first();
        if (!$test) return 0;
        return DB::transaction(function () use ($test) {
            $now = now();
            $today = now(config('app.timezone'))->toDateString();
            $keep = [];
            foreach (self::PARAMETERS as $i => [$code, $name, $unit, $decimals, $low, $high, $required]) {
                $values = ['parameter_name' => $name, 'unit' => $unit, 'result_type' => 'numeric', 'decimal_places' => $decimals, 'is_active' => true, 'updated_at' => $now];
                $id = DB::table('lab_parameters')->where('parameter_code', $code)->value('id');
                if ($id) DB::table('lab_parameters')->where('id', $id)->update($values);
                else $id = DB::table('lab_parameters')->insertGetId(['parameter_code' => $code, 'description' => 'CBC-DIFF parameter', 'created_at' => $now] + $values);
                $keep[] = $id;

                $map = ['pathology_test_id' => $test->id, 'lab_parameter_id' => $id];
                if (DB::table('pathology_test_parameters')->where($map)->exists()) {
                    DB::table('pathology_test_parameters')->where($map)->update(['sort_order' => ($i + 1) * 10, 'is_required' => $required, 'is_active' => true, 'updated_at' => $now]);
                } else {
                    DB::table('pathology_test_parameters')->insert($map + ['sort_order' => ($i + 1) * 10, 'is_required' => $required, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
                }

                // One active range per parameter for this test; an existing active range is kept (it may be newer).
                $active = DB::table('lab_reference_ranges')->where('lab_parameter_id', $id)->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('pathology_test_id')->orWhere('pathology_test_id', $test->id))->exists();
                if (!$active) {
                    DB::table('lab_reference_ranges')->insert(['lab_parameter_id' => $id, 'pathology_test_id' => $test->id, 'lab_sample_id' => null, 'sex' => 'all',
                        'age_min_days' => null, 'age_max_days' => null, 'lower_limit' => $low, 'upper_limit' => $high, 'reference_text' => null, 'unit' => $unit ?? '',
                        'method' => self::METHOD, 'effective_from' => $today, 'effective_to' => null, 'is_active' => true, 'approval_source' => self::SOURCE,
                        'created_at' => $now, 'updated_at' => $now]);
                }
            }
            // Only the report's parameters stay on the CBC test.
            DB::table('pathology_test_parameters')->where('pathology_test_id', $test->id)->whereNotIn('lab_parameter_id', $keep)->update(['is_active' => false, 'updated_at' => $now]);
            return count($keep);
        });
    }
}
