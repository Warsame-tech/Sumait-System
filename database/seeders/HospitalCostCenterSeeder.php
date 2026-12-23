<?php

namespace Database\Seeders;

use App\Models\CostCenter;
use Illuminate\Database\Seeder;

class HospitalCostCenterSeeder extends Seeder
{
    public function run(): void
    {
        $centers = [
            ['CC-ADM', 'Administration'],
            ['CC-HR', 'Human Resources'],
            ['CC-OPD', 'Outpatient Services'],
            ['CC-IPD', 'Inpatient Services'],
            ['CC-LAB', 'Laboratory'],
            ['CC-RAD', 'Radiology'],
            ['CC-PHA', 'Pharmacy'],
            ['CC-NUR', 'Nursing'],
            ['CC-PRC', 'Procurement'],
            ['CC-STR', 'Central Store'],
            ['CC-ICT', 'Information Technology'],
            ['CC-FIN', 'Finance and Accounting'],
        ];

        foreach ($centers as [$code, $name]) {
            CostCenter::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'department_id' => null,
                    'parent_id' => null,
                    'description' => 'Initial hospital cost center',
                    'is_active' => true,
                    'is_system' => true,
                ]
            );
        }
    }
}
