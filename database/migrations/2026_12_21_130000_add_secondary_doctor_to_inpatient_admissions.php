<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inpatient_admissions', function (Blueprint $table) {
            $table->foreignId('secondary_doctor_id')->nullable()->constrained('doctors')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inpatient_admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('secondary_doctor_id');
        });
    }
};
