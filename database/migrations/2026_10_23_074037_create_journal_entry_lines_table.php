<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->id();

            $table->foreignId('journal_entry_id')
                ->constrained('journal_entries')->restrictOnDelete();

            $table->unsignedSmallInteger('line_number');

            $table->foreignId('account_id')
                ->constrained('accounts')->restrictOnDelete();

            $table->foreignId('cost_center_id')->nullable()
                ->constrained('cost_centers')->restrictOnDelete();

            $table->string('description', 500)->nullable();

            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);

            $table->timestamps();

            $table->unique(
                ['journal_entry_id', 'line_number'],
                'jel_entry_line_unique'
            );

            $table->index(['account_id', 'journal_entry_id'], 'jel_account_idx');
            $table->index(['cost_center_id', 'journal_entry_id'], 'jel_cost_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entry_lines');
    }
};
