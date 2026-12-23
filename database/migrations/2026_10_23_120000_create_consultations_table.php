<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->id();
            $table->string('consultation_no', 30)->unique();
            $table->foreignId('patient_id')->constrained('patients')->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->restrictOnDelete();
            $table->dateTime('consultation_date')->index();
            $table->string('visit_type', 20)->index();
            $table->decimal('consultation_fee', 12, 2)->unsigned()->default(0);
            $table->decimal('discount_amount', 12, 2)->unsigned()->default(0);
            $table->foreignId('discount_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('waiting')->index();
            $table->foreignId('registered_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'consultation_date']);
            $table->index(['doctor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
