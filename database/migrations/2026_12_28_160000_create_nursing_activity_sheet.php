<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Nursing Daily Activity Sheet: up to four timed readings per day for each vital
 * (temperature, heart rate, respiratory rate, blood pressure, SpO2, CVP).
 * It opens from Nursing → Service Requests and uses the Patient Charts permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nursing_activity_readings')) {
            Schema::create('nursing_activity_readings', function (Blueprint $t) {
                $t->id(); $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
                $t->date('sheet_date'); $t->string('parameter', 30); $t->unsignedTinyInteger('slot');
                $t->string('reading_time', 5); $t->decimal('value', 8, 2); $t->decimal('value_max', 8, 2)->nullable();
                $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
                $t->unique(['inpatient_admission_id', 'sheet_date', 'parameter', 'slot'], 'nursing_activity_unique_slot');
            });
        }
    }

    public function down(): void
    {
        $ids = DB::table('submenus')->where('route_name', 'nursing.activity.index')->pluck('id');
        DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
        DB::table('submenus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('nursing_activity_readings');
    }
};
