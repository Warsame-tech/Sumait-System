<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_settings', function (Blueprint $table) {
            $table->id();

            $table->string('setting_group', 50);
            $table->string('setting_key', 100);

            $table->foreignId('account_id')
                ->nullable()
                ->constrained('accounts')
                ->restrictOnDelete();

            $table->string('setting_value', 255)->nullable();

            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);

            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->timestamps();

            $table->unique(
                ['setting_group', 'setting_key', 'account_id'],
                'accounting_settings_account_unique'
            );

            $table->index(
                ['setting_group', 'setting_key', 'is_active'],
                'accounting_settings_lookup_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_settings');
    }
};
