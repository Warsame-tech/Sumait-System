<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_orders', function (Blueprint $table) {
            $table->foreignId('inpatient_admission_id')->nullable()->constrained('inpatient_admissions')->restrictOnDelete();
            $table->string('encounter_key', 48)->default('outpatient');
            $table->unique(['consultation_id', 'encounter_key', 'kind', 'selection_key'], 'clinical_orders_encounter_selection_unique');
            $table->dropUnique(['consultation_id', 'kind', 'selection_key']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Service encounter history must be preserved; use a reviewed forward migration.');
    }
};
