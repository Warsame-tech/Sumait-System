<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();

            $table->string('request_no', 30)->unique();
            $table->date('request_date');

            $table->foreignId('department_id')
                ->constrained('departments');

            $table->foreignId('requested_by')
                ->constrained('users');

            $table->date('required_date')->nullable();

            $table->enum('priority', [
                'normal',
                'urgent'
            ])->default('normal');

            $table->text('remarks')->nullable();

            $table->enum('status', [
                'draft',
                'submitted',
                'approved',
                'partially_approved',
                'rejected',
                'cancelled'
            ])->default('draft');

            $table->timestamp('submitted_at')->nullable();

            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users');

            $table->timestamp('approved_at')->nullable();
            $table->text('approval_remarks')->nullable();

            $table->foreignId('rejected_by')
                ->nullable()
                ->constrained('users');

            $table->timestamp('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->foreignId('cancelled_by')
                ->nullable()
                ->constrained('users');

            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();

            $table->timestamps();

            $table->index(['department_id', 'status']);
            $table->index('request_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_requests');
    }
};
