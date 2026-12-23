<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();

            // ISO 4217 currency code, e.g. USD, SOS.
            $table->char('code', 3)->unique();

            $table->string('name', 100);

            $table->string('symbol', 10)->nullable();

            $table->unsignedTinyInteger('decimal_places')
                ->default(2);

            // Only one active reporting/base currency.
            // Enforced by application transaction/locking logic.
            $table->boolean('is_base')->default(false);

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(
                ['is_active', 'code'],
                'currencies_active_code_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('currencies');
    }
};
