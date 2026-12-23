<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedSmallInteger('follow_up_days')->default(7);
            $table->boolean('same_doctor_required')->default(true);
            $table->boolean('same_department_required')->default(true);
            $table->boolean('allow_expired_follow_up')->default(false);
            $table->boolean('expired_follow_up_requires_approval')->default(true);
            $table->unsignedSmallInteger('expired_follow_up_max_days')->nullable();
            $table->boolean('require_expired_follow_up_reason')->default(true);
            $table->date('effective_from');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('is_active');
            $table->index('effective_from');
            $table->index(['is_active', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_policies');
    }
};
