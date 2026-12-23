<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('account_types', function (Blueprint $table) {

            /*
            |--------------------------------------------------------------------------
            | PRIMARY IDENTIFICATION
            |--------------------------------------------------------------------------
            */

            $table->id();

            $table->string('code', 30)
                ->unique();

            $table->string('name', 100)
                ->unique();

            /*
            |--------------------------------------------------------------------------
            | ACCOUNTING CLASSIFICATION
            |--------------------------------------------------------------------------
            |
            | Valid categories:
            |
            | asset
            | liability
            | equity
            | revenue
            | expense
            |
            | Application and database validation will
            | restrict values to these categories.
            |
            */

            $table->string('category', 30)
                ->index();

            /*
            |--------------------------------------------------------------------------
            | NORMAL ACCOUNT BALANCE
            |--------------------------------------------------------------------------
            |
            | debit
            | credit
            |
            */

            $table->string('normal_balance', 10);

            /*
            |--------------------------------------------------------------------------
            | DESCRIPTION
            |--------------------------------------------------------------------------
            */

            $table->text('description')
                ->nullable();

            /*
            |--------------------------------------------------------------------------
            | SYSTEM CONTROL
            |--------------------------------------------------------------------------
            |
            | System accounting types should not be
            | deleted or changed into incompatible
            | classifications after accounts exist.
            |
            */

            $table->boolean('is_system')
                ->default(false);

            $table->boolean('is_active')
                ->default(true);

            /*
            |--------------------------------------------------------------------------
            | TIMESTAMPS
            |--------------------------------------------------------------------------
            */

            $table->timestamps();

            /*
            |--------------------------------------------------------------------------
            | INDEXES
            |--------------------------------------------------------------------------
            */

            $table->index(
                ['category', 'is_active'],
                'account_types_category_active_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('account_types');
    }
};
