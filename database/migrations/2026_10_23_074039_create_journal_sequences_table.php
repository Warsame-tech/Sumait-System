<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_sequences', function (Blueprint $table) {
            $table->id();

            $table->foreignId('fiscal_year_id')
                ->constrained('fiscal_years')->restrictOnDelete();

            $table->string('journal_type', 30)->default('general');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(
                ['fiscal_year_id', 'journal_type'],
                'js_year_type_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_sequences');
    }
};
