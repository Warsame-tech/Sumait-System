<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()
                ->constrained('employees')->restrictOnDelete();
            $table->string('medical_license_no', 100)->nullable();
            $table->string('specialization', 150)->nullable();
            $table->string('qualification', 150)->nullable();
            $table->decimal('consultation_fee', 12, 2)->unsigned();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctors');
    }
};
