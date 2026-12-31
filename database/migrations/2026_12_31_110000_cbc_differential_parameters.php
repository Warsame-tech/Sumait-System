<?php

use Database\Seeders\CbcDifferentialSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * CBC Result Entry: the 29 parameters and reference ranges of the hospital's CBC-DIFF analyzer report.
 * Runs only where the CBC test (LAB-CBC) exists; the sample data seeder applies it on new installs.
 */
return new class extends Migration
{
    public function up(): void
    {
        CbcDifferentialSeeder::apply();
    }

    public function down(): void
    {
        // Reference ranges are clinical history and are kept.
    }
};
