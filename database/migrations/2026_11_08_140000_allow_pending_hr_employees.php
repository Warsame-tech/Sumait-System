<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->enum('sex', ['male', 'female'])->nullable()->change();
            $table->string('phone', 30)->nullable()->change();
            foreach (['job_type_id', 'job_function_id', 'branch_id', 'department_id', 'designation_id'] as $column) {
                $table->unsignedBigInteger($column)->nullable()->change();
            }
            $table->enum('employment_status', ['active', 'on_leave', 'suspended', 'terminated', 'pending_hr'])->default('active')->change();
        });
    }

    public function down(): void
    {
        // Imported unknown HR details cannot safely be made non-null on rollback.
        throw new RuntimeException('Complete pending HR employee details before reverting this migration.');
    }
};
