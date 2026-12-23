<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('biometric_devices', function (Blueprint $t) {
            $t->id();
            $t->string('name', 150);
            $t->string('brand')->default('ZKTeco');
            $t->string('model', 100);
            $t->string('firmware', 100)->nullable();
            $t->string('serial_number', 64)->unique();
            $t->string('protocol')->default('iclock_attlog_v1');
            $t->string('ip_address', 45)->nullable();
            $t->unsignedSmallInteger('port')->nullable();
            $t->string('location', 200)->nullable();
            $t->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('timezone', 64)->default('Africa/Nairobi');
            $t->boolean('is_active')->default(false);
            $t->boolean('protocol_verified')->default(false);
            $t->text('verification_evidence')->nullable();
            // Exact source address is defense in depth; mTLS at the ingress authenticates the device.
            $t->string('allowed_source_ip', 45)->nullable();
            $t->string('client_certificate_sha256', 64)->nullable();
            $t->timestamp('initialized_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamp('last_heartbeat_at')->nullable();
            $t->unsignedInteger('heartbeat_interval_seconds')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->string('last_error', 100)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('biometric_employee_mappings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained('biometric_devices')->restrictOnDelete();
            $t->string('device_user_id', 32);
            $t->foreignId('employee_id')->constrained()->restrictOnDelete();
            // Nullable unique slot permits historical rows on MySQL and SQLite.
            $t->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $t->dateTime('effective_from');
            $t->timestamp('ended_at')->nullable();
            $t->timestamps();
            $t->unique(['device_id', 'device_user_id', 'active_slot'], 'biometric_active_mapping');
        });
        Schema::create('biometric_attendance_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained('biometric_devices')->restrictOnDelete();
            $t->string('device_serial_number', 64);
            $t->string('device_user_id', 32);
            $t->dateTime('event_timestamp');
            $t->string('device_local_timestamp', 19);
            $t->string('event_timezone', 64);
            $t->string('state_code', 10);
            $t->string('verification_method', 10);
            $t->string('work_code', 20)->nullable();
            $t->string('event_fingerprint', 64)->unique();
            $t->foreignId('employee_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('mapping_id')->nullable()->constrained('biometric_employee_mappings')->restrictOnDelete();
            $t->string('import_status')->default('unmatched');
            $t->timestamp('received_at');
            $t->index(['device_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_attendance_logs');
        Schema::dropIfExists('biometric_employee_mappings');
        Schema::dropIfExists('biometric_devices');
    }
};
