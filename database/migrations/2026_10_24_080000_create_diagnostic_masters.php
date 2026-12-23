<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Existing compatible tables are reused. Never alter an operational table implicitly.
        $definitions = [
            'diagnostic_groups' => ['id', 'group_code', 'group_name', 'is_active', 'created_at', 'updated_at'],
            'diagnostic_templates' => ['id', 'template_code', 'template_name', 'modality', 'template_content', 'is_active', 'created_at', 'updated_at'],
            'diagnostic_tests' => ['id', 'diagnostic_group_id', 'test_name', 'service_code', 'diagnostic_template_id', 'sort_order', 'standard_price', 'is_supplementary', 'doctor_required', 'doctor_amount', 'doctor_amount_percent', 'gender', 'is_confidential', 'sac_code', 'third_party_code', 'is_active', 'created_at', 'updated_at'],
        ];
        foreach ($definitions as $table => $columns) {
            if (Schema::hasTable($table) && !Schema::hasColumns($table, $columns)) {
                throw new RuntimeException("Existing {$table} schema requires review before migration. No existing records were changed.");
            }
        }
        if (!Schema::hasTable('diagnostic_groups')) {
            Schema::create('diagnostic_groups', function (Blueprint $table) {
                $table->id();
                $table->string('group_code', 30)->unique();
                $table->string('group_name', 150);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('diagnostic_templates')) {
            Schema::create('diagnostic_templates', function (Blueprint $table) {
                $table->id();
                $table->string('template_code', 50)->unique();
                $table->string('template_name', 150);
                $table->string('modality', 30)->nullable()->index();
                $table->longText('template_content');
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('diagnostic_tests')) {
            Schema::create('diagnostic_tests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('diagnostic_group_id')->constrained('diagnostic_groups')->restrictOnDelete();
                $table->string('test_name', 200);
                $table->string('service_code', 50)->unique();
                $table->foreignId('diagnostic_template_id')->nullable()->constrained('diagnostic_templates')->restrictOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->decimal('standard_price', 12, 2)->default(0);
                $table->boolean('is_supplementary')->default(false);
                $table->boolean('doctor_required')->default(true);
                $table->decimal('doctor_amount', 12, 2)->default(0);
                $table->decimal('doctor_amount_percent', 5, 2)->default(0);
                $table->string('gender', 10)->default('all');
                $table->boolean('is_confidential')->default(false);
                $table->string('sac_code', 50)->nullable();
                $table->string('third_party_code', 50)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Validate every table before dropping anything; never silently discard master data.
        foreach (['diagnostic_tests', 'diagnostic_templates', 'diagnostic_groups'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException('Diagnostic masters contain configuration. Back up and review these records before rollback.');
            }
        }
        Schema::dropIfExists('diagnostic_tests');
        Schema::dropIfExists('diagnostic_templates');
        Schema::dropIfExists('diagnostic_groups');
    }
};
