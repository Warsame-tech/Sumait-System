<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();

            $table->string('journal_number', 40)->nullable()->unique();
            $table->date('entry_date');

            $table->foreignId('fiscal_year_id')
                ->constrained('fiscal_years')->restrictOnDelete();

            $table->foreignId('accounting_period_id')
                ->constrained('accounting_periods')->restrictOnDelete();

            $table->foreignId('currency_id')
                ->constrained('currencies')->restrictOnDelete();

            $table->string('source_type', 60)->default('manual');
            $table->string('source_id', 100)->nullable();

            $table->string('reference', 100)->nullable();
            $table->text('description');

            $table->string('status', 20)->default('draft');

            $table->decimal('total_debit', 18, 2)->default(0);
            $table->decimal('total_credit', 18, 2)->default(0);

            $table->foreignId('reversal_of_id')
                ->nullable()
                ->unique()
                ->constrained('journal_entries')
                ->restrictOnDelete();

            $table->foreignId('created_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->foreignId('updated_by')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->foreignId('submitted_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();

            $table->foreignId('approved_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->foreignId('posted_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();

            $table->foreignId('cancelled_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            $table->unique(
                ['source_type', 'source_id'],
                'je_unique_source'
            );

            $table->index(
                ['fiscal_year_id', 'accounting_period_id', 'status'],
                'je_period_status_idx'
            );

            $table->index(['entry_date', 'status'], 'je_date_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
