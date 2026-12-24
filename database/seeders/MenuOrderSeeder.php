<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sidebar order: daily patient work first, setup and administration last.
 * Idempotent; run it after the menu seeders. Menus missing here keep their own sort_order.
 */
class MenuOrderSeeder extends Seeder
{
    public const ORDER = [
        'Patients',
        'Doctor',
        'Clinical',
        'Pharmacy',
        'Inpatient',
        'Nursing',
        'Procurement',
        'Accounting',
        'Accounting Reports',
        'Reports',
        'Human Resources',
        'Management',
        'User Management',
    ];

    public function run(): void
    {
        foreach (self::ORDER as $index => $name) {
            DB::table('menus')->where('name', $name)->update(['sort_order' => ($index + 1) * 10]);
        }
    }
}
