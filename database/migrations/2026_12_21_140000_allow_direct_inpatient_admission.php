<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inpatient_admissions', function (Blueprint $table) {
            $table->unsignedBigInteger('clinical_note_id')->nullable()->change();
            $table->unsignedBigInteger('consultation_id')->nullable()->change();
            $table->unsignedBigInteger('referring_doctor_id')->nullable()->change();
            $table->json('referral_snapshot')->nullable()->change();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Direct admissions may have no referral. Preserve those records rather than making the referral columns mandatory again.');
    }
};
