<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Direct admissions have no outpatient consultation. Do not manufacture one.
        Schema::table('clinical_orders', fn (Blueprint $t) => $t->unsignedBigInteger('consultation_id')->nullable()->change());
        Schema::create('nursing_room_access', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('room_id')->constrained()->restrictOnDelete();
            $t->foreignId('granted_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->unique(['user_id', 'room_id']);
        });
        Schema::create('nursing_entries', function (Blueprint $t) {
            $t->id(); $t->uuid('request_key')->unique();
            $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->string('kind', 30); $t->timestamp('recorded_at'); $t->json('content');
            $t->foreignId('supersedes_id')->nullable()->constrained('nursing_entries')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
            $t->index(['inpatient_admission_id', 'recorded_at']);
        });
        Schema::create('nursing_stays', function (Blueprint $t) {
            $t->id(); $t->foreignId('inpatient_admission_id')->unique()->constrained()->restrictOnDelete();
            $t->boolean('discharge_notice')->default(false); $t->timestamp('expected_discharge_at')->nullable();
            $t->text('notice_reason')->nullable(); $t->unsignedInteger('version')->default(1);
            $t->foreignId('updated_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
        });
        Schema::create('nursing_service_requests', function (Blueprint $t) {
            $t->id(); $t->uuid('request_key')->unique();
            $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $t->string('payload_hash', 64); $t->foreignId('requested_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
        });
        Schema::create('nursing_service_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('nursing_service_request_id')->constrained()->restrictOnDelete();
            $t->string('kind', 20); $t->unsignedBigInteger('service_id'); $t->json('details');
            $t->string('status', 20)->default('requested'); $t->unsignedInteger('version')->default(1);
            $t->foreignId('clinical_order_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('reviewed_at')->nullable(); $t->text('review_reason')->nullable(); $t->timestamps();
            $t->index(['nursing_service_request_id', 'status']);
        });
        Schema::create('nursing_doctor_transfers', function (Blueprint $t) {
            $t->id(); $t->uuid('request_key')->unique(); $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->json('before_doctors'); $t->json('after_doctors'); $t->timestamp('effective_at'); $t->text('reason');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Nursing and service history must be preserved. Use a reviewed forward migration.');
    }
};
