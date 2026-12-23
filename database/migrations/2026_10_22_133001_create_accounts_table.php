<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();

            $table->string('account_code', 30)->unique();
            $table->string('account_name', 180);

            $table->foreignId('account_type_id')
                ->constrained('account_types')
                ->restrictOnDelete();

            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('accounts')
                ->restrictOnDelete();

            $table->string('normal_balance', 10);
            $table->boolean('is_contra')->default(false);

            // Only leaf accounts can be postable.
            $table->boolean('is_postable')->default(true);

            // Subledger-controlled balances, e.g. Accounts Receivable.
            $table->boolean('is_control_account')->default(false);

            // Manual journals are blocked if false.
            $table->boolean('allow_manual_posting')->default(true);

            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);

            $table->text('description')->nullable();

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
                ['account_type_id', 'is_active'],
                'accounts_type_active_index'
            );

            $table->index(
                ['parent_id', 'account_code'],
                'accounts_parent_code_index'
            );

            $table->index(
                ['is_postable', 'is_active'],
                'accounts_postable_active_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
