<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_charging_policies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('name', 150);
            $t->text('description')->nullable();
            $t->unsignedSmallInteger('billing_cycle_hours')->default(24);
            $t->string('cycle_handling', 30)->default('repeat_rules');
            $t->string('status', 20)->default('active');
            $t->date('effective_from')->nullable();
            $t->date('effective_to')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('room_charging_policy_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_charging_policy_id')->constrained()->restrictOnDelete();
            $t->decimal('from_hour', 8, 3);
            $t->decimal('to_hour', 8, 3);
            $t->decimal('charge_percentage', 7, 3);
            $t->unsignedSmallInteger('sort_order');
            $t->timestamps();
            $t->unique(['room_charging_policy_id', 'sort_order'], 'ipd_policy_rule_order');
        });
        Schema::create('rooms', function (Blueprint $t) {
            $t->id();
            $t->string('room_code', 40)->unique();
            $t->string('room_number', 40)->unique();
            $t->string('room_name', 120)->nullable();
            $t->string('room_type', 20);
            $t->unsignedSmallInteger('maximum_beds');
            $t->string('billing_basis', 20);
            $t->decimal('base_rate', 12, 2);
            $t->foreignId('charging_policy_id')->nullable()->constrained('room_charging_policies')->restrictOnDelete();
            $t->boolean('exclusive_occupancy')->default(false);
            $t->string('status', 20)->default('active');
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('beds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('room_id')->constrained()->restrictOnDelete();
            $t->string('bed_code', 40)->unique();
            $t->string('bed_number', 40);
            $t->string('status', 20)->default('available');
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->unique(['room_id', 'bed_number']);
        });
        Schema::create('inpatient_admissions', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->string('admission_number', 40)->unique();
            $t->foreignId('patient_id')->constrained()->restrictOnDelete();
            $t->foreignId('active_patient_id')->nullable()->unique()->constrained('patients')->restrictOnDelete();
            $t->foreignId('clinical_note_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('consultation_id')->constrained()->restrictOnDelete();
            $t->foreignId('referring_doctor_id')->constrained('doctors')->restrictOnDelete();
            $t->foreignId('department_id')->constrained()->restrictOnDelete();
            $t->foreignId('attending_doctor_id')->constrained('doctors')->restrictOnDelete();
            $t->dateTime('admission_date');
            $t->string('admission_type', 30)->default('referral');
            $t->string('priority', 20);
            $t->text('admission_reason');
            $t->json('referral_snapshot');
            $t->string('status', 20)->default('active');
            $t->text('notes')->nullable();
            $t->foreignId('admitted_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $t->dateTime('discharged_at')->nullable();
            $t->foreignId('discharged_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->dateTime('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['status', 'admission_date']);
        });
        Schema::create('inpatient_bed_assignments', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->foreignId('room_id')->constrained()->restrictOnDelete();
            $t->foreignId('bed_id')->constrained()->restrictOnDelete();
            $t->foreignId('active_bed_id')->nullable()->unique()->constrained('beds')->restrictOnDelete();
            $t->foreignId('active_admission_id')->nullable()->unique()->constrained('inpatient_admissions')->restrictOnDelete();
            $t->foreignId('exclusive_room_id')->nullable()->unique()->constrained('rooms')->restrictOnDelete();
            $t->dateTime('assigned_at');
            $t->dateTime('released_at')->nullable();
            $t->string('assignment_type', 20);
            $t->text('transfer_reason')->nullable();
            $t->decimal('room_base_rate', 12, 2);
            $t->string('billing_basis', 20);
            $t->foreignId('charging_policy_id')->nullable()->constrained('room_charging_policies')->restrictOnDelete();
            $t->json('charging_policy_snapshot')->nullable();
            $t->json('accommodation_snapshot');
            $t->foreignId('assigned_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['room_id', 'released_at']);
        });
    }

    public function down(): void
    {
        foreach (['inpatient_bed_assignments', 'inpatient_admissions', 'beds', 'rooms', 'room_charging_policy_rules', 'room_charging_policies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
