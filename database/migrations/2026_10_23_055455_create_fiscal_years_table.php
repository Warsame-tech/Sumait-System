<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_years', function (Blueprint $table) {
            $table->id();

            $table->string('code', 20)->unique();
            $table->string('name', 100);

            $table->date('start_date');
            $table->date('end_date');

            $table->string('status', 20)
                ->default('draft')
                ->index();

            $table->boolean('is_current')
                ->default(false);

            $table->timestamp('opened_at')->nullable();
            $table->foreignId('opened_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->text('notes')->nullable();

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->index(
                ['start_date', 'end_date'],
                'fiscal_years_date_range_index'
            );

            $table->index(
                ['status', 'is_current'],
                'fiscal_years_status_current_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiscal_years');
    }
};
