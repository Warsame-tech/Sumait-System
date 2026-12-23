<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        // Validate all existing logical entities before creating any missing table.
        $expected = ['pathology_groups' => ['id', 'group_code', 'group_name', 'department_id', 'delay_alert_hours', 'separate_entry_required', 'is_active', 'created_at', 'updated_at'], 'lab_samples' => ['id', 'sample_code', 'sample_name', 'description', 'is_active', 'created_at', 'updated_at'], 'pathology_tests' => ['id', 'pathology_group_id', 'lab_sample_id', 'test_name', 'service_code', 'sort_order', 'standard_price', 'doctor_amount_percent', 'machine_code', 'requires_upload', 'requires_template', 'culture_reporting', 'separate_entry_required', 'is_active', 'created_at', 'updated_at'], 'lab_parameters' => ['id', 'parameter_code', 'parameter_name', 'unit', 'result_type', 'decimal_places', 'description', 'is_active', 'created_at', 'updated_at'], 'pathology_test_parameters' => ['id', 'pathology_test_id', 'lab_parameter_id', 'sort_order', 'is_required', 'is_active', 'created_at', 'updated_at'], 'lab_reference_ranges' => ['id', 'lab_parameter_id', 'pathology_test_id', 'lab_sample_id', 'sex', 'age_min_days', 'age_max_days', 'lower_limit', 'upper_limit', 'reference_text', 'unit', 'method', 'effective_from', 'effective_to', 'is_active', 'created_at', 'updated_at'], 'microbiology_organisms' => ['id', 'organism_name', 'organism_code', 'description', 'sort_order', 'is_active', 'created_at', 'updated_at'], 'microbiology_antibiotics' => ['id', 'antibiotic_code', 'antibiotic_name', 'description', 'sort_order', 'is_active', 'created_at', 'updated_at'], 'microbiology_methods' => ['id', 'method_code', 'method_name', 'unit', 'description', 'is_active', 'created_at', 'updated_at'], 'microbiology_antibiotic_mappings' => ['id', 'microbiology_organism_id', 'microbiology_antibiotic_id', 'microbiology_method_id', 'lab_sample_id', 'unit', 'susceptible_max', 'resistant_min', 'resistant_max', 'intermediate_min', 'interpretation_standard', 'standard_version', 'effective_from', 'effective_to', 'is_active', 'created_at', 'updated_at'], 'pathology_group_series' => ['id', 'pathology_group_id', 'prefix_suffix', 'series_value', 'reset_basis', 'initial_number', 'effective_from', 'is_active', 'created_at', 'updated_at'], 'external_laboratories' => ['id', 'laboratory_name', 'email', 'phone', 'address', 'is_active', 'created_at', 'updated_at']];
        foreach ($expected as $table => $columns) {
            if (Schema::hasTable($table) && !Schema::hasColumns($table, $columns)) {
                throw new RuntimeException("Existing {$table} requires a non-destructive schema review.");
            }
        }
        if (!Schema::hasTable('pathology_groups')) {
            Schema::create('pathology_groups', function (Blueprint $table) {
                $table->id();
                $table->string('group_code', 30)->unique();
                $table->string('group_name', 150);
                $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
                $table->decimal('delay_alert_hours', 8,2)->default(0);
                $table->boolean('separate_entry_required')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('lab_samples')) {
            Schema::create('lab_samples', function (Blueprint $table) {
                $table->id();
                $table->string('sample_code', 30)->unique();
                $table->string('sample_name', 150);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('pathology_tests')) {
            Schema::create('pathology_tests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pathology_group_id')->constrained('pathology_groups')->restrictOnDelete();
                $table->foreignId('lab_sample_id')->constrained('lab_samples')->restrictOnDelete();
                $table->string('test_name', 200);
                $table->string('service_code', 50)->unique();
                $table->unsignedInteger('sort_order')->default(0);
                $table->decimal('standard_price', 12,2)->default(0);
                $table->decimal('doctor_amount_percent', 5, 2)->nullable();
                $table->string('machine_code', 50)->nullable();
                $table->boolean('requires_upload')->default(false);
                $table->boolean('requires_template')->default(false);
                $table->boolean('culture_reporting')->default(false);
                $table->boolean('separate_entry_required')->default(false);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('lab_parameters')) {
            Schema::create('lab_parameters', function (Blueprint $table) {
                $table->id();
                $table->string('parameter_code', 50)->unique();
                $table->string('parameter_name', 200);
                $table->string('unit', 50)->nullable();
                $table->string('result_type', 30)->default('numeric');
                $table->unsignedSmallInteger('decimal_places')->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('pathology_test_parameters')) {
            Schema::create('pathology_test_parameters', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pathology_test_id')->constrained('pathology_tests')->restrictOnDelete();
                $table->foreignId('lab_parameter_id')->constrained('lab_parameters')->restrictOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_required')->default(true);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->unique(['pathology_test_id', 'lab_parameter_id'], 'pathology_test_parameter_unique');
            });
        }
        if (!Schema::hasTable('lab_reference_ranges')) {
            Schema::create('lab_reference_ranges', function (Blueprint $table) {
                $table->id();
                $table->foreignId('lab_parameter_id')->constrained('lab_parameters')->restrictOnDelete();
                $table->foreignId('pathology_test_id')->nullable()->constrained('pathology_tests')->restrictOnDelete();
                $table->foreignId('lab_sample_id')->nullable()->constrained('lab_samples')->restrictOnDelete();
                $table->string('sex', 10)->default('all');
                $table->unsignedInteger('age_min_days')->nullable();
                $table->unsignedInteger('age_max_days')->nullable();
                $table->decimal('lower_limit', 16, 6)->nullable();
                $table->decimal('upper_limit', 16, 6)->nullable();
                $table->text('reference_text')->nullable();
                $table->string('unit', 50);
                $table->string('method', 100)->nullable();
                $table->date('effective_from');
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->index(['lab_parameter_id', 'is_active', 'effective_from'], 'lab_reference_applicability_idx');
            });
        }
        if (!Schema::hasTable('microbiology_organisms')) {
            Schema::create('microbiology_organisms', function (Blueprint $table) {
                $table->id();
                $table->string('organism_name', 200);
                $table->string('organism_code', 50)->unique();
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('microbiology_antibiotics')) {
            Schema::create('microbiology_antibiotics', function (Blueprint $table) {
                $table->id();
                $table->string('antibiotic_code', 50)->unique();
                $table->string('antibiotic_name', 200);
                $table->text('description')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('microbiology_methods')) {
            Schema::create('microbiology_methods', function (Blueprint $table) {
                $table->id();
                $table->string('method_code', 50)->unique();
                $table->string('method_name', 150);
                $table->string('unit', 50)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('microbiology_antibiotic_mappings')) {
            Schema::create('microbiology_antibiotic_mappings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('microbiology_organism_id')->constrained('microbiology_organisms', 'id', 'lab_micro_organism_fk')->restrictOnDelete();
                $table->foreignId('microbiology_antibiotic_id')->constrained('microbiology_antibiotics', 'id', 'lab_micro_antibiotic_fk')->restrictOnDelete();
                $table->foreignId('microbiology_method_id')->constrained('microbiology_methods', 'id', 'lab_micro_method_fk')->restrictOnDelete();
                $table->foreignId('lab_sample_id')->nullable()->constrained('lab_samples')->restrictOnDelete();
                $table->string('unit', 50);
                $table->decimal('susceptible_max', 16, 6)->nullable();
                $table->decimal('resistant_min', 16, 6)->nullable();
                $table->decimal('resistant_max', 16, 6)->nullable();
                $table->decimal('intermediate_min', 16, 6)->nullable();
                $table->string('interpretation_standard', 50)->nullable();
                $table->string('standard_version', 50)->nullable();
                $table->date('effective_from')->nullable();
                $table->date('effective_to')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->index(['microbiology_organism_id', 'microbiology_antibiotic_id', 'microbiology_method_id', 'is_active'], 'microbiology_mapping_applicability_idx');
            });
        }
        if (!Schema::hasTable('pathology_group_series')) {
            Schema::create('pathology_group_series', function (Blueprint $table) {
                $table->id();
                $table->foreignId('pathology_group_id')->constrained('pathology_groups')->restrictOnDelete();
                $table->string('prefix_suffix', 10)->default('prefix');
                $table->string('series_value', 30);
                $table->string('reset_basis', 20)->default('never');
                $table->unsignedBigInteger('initial_number')->default(1);
                $table->date('effective_from');
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->index(['pathology_group_id', 'is_active'], 'pathology_series_active_idx');
            });
        }
        if (!Schema::hasTable('external_laboratories')) {
            Schema::create('external_laboratories', function (Blueprint $table) {
                $table->id();
                $table->string('laboratory_name', 200)->unique();
                $table->string('email', 150)->nullable();
                $table->string('phone', 50)->nullable();
                $table->text('address')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
        // MySQL DDL is not transactional. Resume missing constraints after an interrupted install,
        // and validate reused master tables without dropping or rewriting any records.
        $foreignKeys = ['pathology_groups' => ['department_id' => 'departments'], 'lab_samples' => [], 'pathology_tests' => ['pathology_group_id' => 'pathology_groups', 'lab_sample_id' => 'lab_samples'], 'lab_parameters' => [], 'pathology_test_parameters' => ['pathology_test_id' => 'pathology_tests', 'lab_parameter_id' => 'lab_parameters'], 'lab_reference_ranges' => ['lab_parameter_id' => 'lab_parameters', 'pathology_test_id' => 'pathology_tests', 'lab_sample_id' => 'lab_samples'], 'microbiology_organisms' => [], 'microbiology_antibiotics' => [], 'microbiology_methods' => [], 'microbiology_antibiotic_mappings' => ['microbiology_organism_id' => 'microbiology_organisms', 'microbiology_antibiotic_id' => 'microbiology_antibiotics', 'microbiology_method_id' => 'microbiology_methods', 'lab_sample_id' => 'lab_samples'], 'pathology_group_series' => ['pathology_group_id' => 'pathology_groups'], 'external_laboratories' => []];
        foreach ($foreignKeys as $tableName => $references) {
            foreach ($references as $column => $parent) {
                $existing = collect(Schema::getForeignKeys($tableName))->first(fn ($key) => $key['columns'] === [$column]);
                if ($existing && ($existing['foreign_table'] !== $parent || $existing['foreign_columns'] !== ['id'])) {
                    throw new RuntimeException("Conflicting foreign key on {$tableName}.{$column}; manual review is required.");
                }
                if (!$existing) Schema::table($tableName, fn (Blueprint $table) => $table->foreign($column, 'lab_fk_'.substr(sha1($tableName.'.'.$column), 0, 16))->references('id')->on($parent)->restrictOnDelete());
                if (!Schema::hasIndex($tableName, [$column])) Schema::table($tableName, fn (Blueprint $table) => $table->index([$column], 'lab_idx_'.substr(sha1($tableName.'.'.$column), 0, 16)));
            }
            if (!Schema::hasIndex($tableName, ['is_active'])) Schema::table($tableName, fn (Blueprint $table) => $table->index('is_active', 'lab_active_'.substr(sha1($tableName), 0, 12)));
        }
        $uniqueKeys = ['pathology_groups' => [['group_code']], 'lab_samples' => [['sample_code']], 'pathology_tests' => [['service_code']], 'lab_parameters' => [['parameter_code']], 'microbiology_organisms' => [['organism_code']], 'microbiology_antibiotics' => [['antibiotic_code']], 'microbiology_methods' => [['method_code']], 'pathology_test_parameters' => [['pathology_test_id', 'lab_parameter_id']]];
        $uniqueKeys['external_laboratories'] = [['laboratory_name']];
        foreach ($uniqueKeys as $tableName => $keys) foreach ($keys as $columns) {
            if (!Schema::hasIndex($tableName, $columns, 'unique')) Schema::table($tableName, fn (Blueprint $table) => $table->unique($columns, 'lab_unique_'.substr(sha1($tableName.implode('.', $columns)), 0, 16)));
        }
        $applicationIndexes = ['lab_reference_ranges' => ['lab_parameter_id', 'is_active', 'effective_from'], 'microbiology_antibiotic_mappings' => ['microbiology_organism_id', 'microbiology_antibiotic_id', 'microbiology_method_id', 'is_active'], 'pathology_group_series' => ['pathology_group_id', 'is_active']];
        foreach ($applicationIndexes as $tableName => $columns) if (!Schema::hasIndex($tableName, $columns)) Schema::table($tableName, fn (Blueprint $table) => $table->index($columns, 'lab_scope_'.substr(sha1($tableName), 0, 12)));

    }

    public function down(): void
    {
        $tables = ['external_laboratories', 'pathology_group_series', 'microbiology_antibiotic_mappings', 'microbiology_methods', 'microbiology_antibiotics', 'microbiology_organisms', 'lab_reference_ranges', 'pathology_test_parameters', 'lab_parameters', 'pathology_tests', 'lab_samples', 'pathology_groups'];
        foreach ($tables as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) throw new RuntimeException('Back up and review laboratory master records before rollback.');
        }
        foreach ($tables as $table) Schema::dropIfExists($table);
    }
};

