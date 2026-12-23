<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_code', 30)->unique();
            $table->string('name', 200);
            $table->string('supplier_type', 50)->nullable();
            $table->string('contact_person', 150)->nullable();
            $table->string('phone', 40);
            $table->string('alternate_phone', 40)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('state_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('city_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('tax_registration_no', 100)->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(0);
            $table->char('currency_code', 3)->default('USD');
            $table->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            // Exact normalized legal-name + primary-phone identity; similar names remain valid.
            $table->char('identity_hash', 64)->unique();
            $table->timestamps();
            $table->index(['is_active', 'supplier_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
