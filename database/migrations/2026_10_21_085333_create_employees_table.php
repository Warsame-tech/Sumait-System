<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {

            $table->id();

            // Employee Identification
            $table->string('employee_no', 30)->unique();

            // Personal Information
            $table->foreignId('salutation_id')
                ->nullable()
                ->constrained('salutations')
                ->restrictOnDelete();

            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();

            $table->enum('sex', [
                'male',
                'female'
            ]);

            $table->date('date_of_birth')->nullable();
            $table->date('date_of_marriage')->nullable();

            $table->foreignId('marital_status_id')
                ->nullable()
                ->constrained('marital_statuses')
                ->restrictOnDelete();

            $table->foreignId('nationality_id')
                ->nullable()
                ->constrained('countries')
                ->restrictOnDelete();

            $table->enum('blood_group', [
                'A+',
                'A-',
                'B+',
                'B-',
                'AB+',
                'AB-',
                'O+',
                'O-'
            ])->nullable();

            // Contact Information
            $table->string('phone', 30);
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();

            // Employment Information
            $table->foreignId('job_type_id')
                ->constrained('job_types')
                ->restrictOnDelete();

            $table->foreignId('job_function_id')
                ->constrained('job_functions')
                ->restrictOnDelete();

            $table->foreignId('branch_id')
                ->constrained('branches')
                ->restrictOnDelete();

            $table->foreignId('department_id')
                ->constrained('departments')
                ->restrictOnDelete();

            $table->foreignId('designation_id')
                ->constrained('designations')
                ->restrictOnDelete();

            $table->date('hire_date')->nullable();

            $table->enum('employment_status', [
                'active',
                'on_leave',
                'suspended',
                'terminated'
            ])->default('active');

            // Employee Photo
            $table->string('photo', 255)->nullable();

            $table->timestamps();

            // Indexes
            $table->index('first_name');
            $table->index('phone');
            $table->index([
                'branch_id',
                'department_id',
                'employment_status'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
