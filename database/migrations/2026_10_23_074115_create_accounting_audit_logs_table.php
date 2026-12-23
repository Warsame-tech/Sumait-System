<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_audit_logs', function (Blueprint $table) {
            $table->id();

            $table->string('module', 80);
            $table->string('action', 60);

            $table->string('record_type', 100);
            $table->unsignedBigInteger('record_id');

            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['record_type', 'record_id', 'created_at'],
                'aal_record_history_idx'
            );

            $table->index(
                ['module', 'action', 'created_at'],
                'aal_action_history_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_audit_logs');
    }
};
