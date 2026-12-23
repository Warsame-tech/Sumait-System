<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('opd_bills', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('patient_id')->constrained();
            $table->foreignId('doctor_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('discount_approved_by')->nullable()->constrained('users');
            $table->string('discount_reason', 500)->nullable();
            $table->string('service_area', 20);
            $table->date('bill_date');
            foreach (['gross_amount', 'discount_amount', 'paid_amount'] as $amount) {
                $table->decimal($amount, 12, 2);
            }
            $table->timestamps();
        });
        Schema::create('opd_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_bill_id')->constrained();
            $table->foreignId('clinical_order_id')->nullable()->unique()->constrained();
            $table->unsignedBigInteger('service_id');
            $table->string('service_name');
            $table->decimal('fee', 12, 2);
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('opd_bills')->exists()) {
            throw new RuntimeException('OPD billing history exists.');
        }
        Schema::dropIfExists('opd_bill_lines');
        Schema::dropIfExists('opd_bills');
    }
};
