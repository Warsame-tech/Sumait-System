<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The original period migration only created an id and timestamps.
        // Complete that schema without replacing existing periods or their history.
        if (!Schema::hasColumn('accounting_periods', 'fiscal_year_id')) {
            Schema::table('accounting_periods', function (Blueprint $table) {
                $table->foreignId('fiscal_year_id')->nullable()->constrained('fiscal_years')->restrictOnDelete();
                $table->unsignedInteger('period_number')->nullable();
                $table->string('code', 30)->nullable()->unique();
                $table->string('name', 100)->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('status', 20)->default('draft')->index();
                $table->timestamp('opened_at')->nullable();
                $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('closed_at')->nullable();
                $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->unique(['fiscal_year_id', 'period_number']);
            });
        }
    }

    public function down(): void
    {
        // Preserve financial periods and their history on rollback.
    }
};
