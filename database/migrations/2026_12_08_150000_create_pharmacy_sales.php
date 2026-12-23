<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $t) {
            $t->boolean('requires_prescription')->default(true);
        });
        Schema::table('inventory_batches', function (Blueprint $t) {
            $t->string('availability_status', 20)->default('available');
        });
        Schema::create('pharmacy_sales', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->string('sale_number')->nullable()->unique();
            $t->string('source', 20);
            $t->string('status', 20)->default('draft');
            $t->date('sale_date');
            $t->foreignId('patient_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('consultation_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->string('customer_name')->nullable();
            $t->string('customer_phone', 40)->nullable();
            foreach (['gross_amount', 'discount_amount', 'net_amount', 'paid_amount', 'outstanding_amount', 'cost_total'] as $c) {
                $t->decimal($c, 18, 2)->default(0);
            }
            $t->string('discount_reason', 500)->nullable();
            $t->foreignId('payment_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->json('account_snapshot')->nullable();
            $t->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('finalized_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('finalized_at')->nullable();
            $t->timestamps();
            $t->index(['sale_date', 'status']);
        });
        Schema::create('pharmacy_fulfillments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('clinical_order_id')->unique()->constrained()->restrictOnDelete();
            $t->decimal('physical_quantity', 18, 3);
            $t->text('confirmation_reason');
            $t->foreignId('confirmed_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pharmacy_sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pharmacy_sale_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->foreignId('clinical_order_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('item_name', 200);
            $t->string('unit', 50);
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_selling_price', 14, 4)->nullable();
            foreach (['gross_amount', 'discount_amount', 'net_amount', 'cost_total'] as $c) {
                $t->decimal($c, 18, 2)->default(0);
            }
            $t->json('prescription_snapshot')->nullable();
            $t->timestamps();
            $t->foreignId('preferred_batch_id')->nullable()->constrained('inventory_batches')->restrictOnDelete();
            $t->foreignId('suggested_batch_id')->nullable()->constrained('inventory_batches')->restrictOnDelete();
            $t->string('override_reason', 1000)->nullable();
        });
        Schema::create('pharmacy_sale_item_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pharmacy_sale_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('inventory_batch_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_purchase_cost', 14, 4);
            $t->decimal('cost_total', 18, 2);
            $t->foreignId('movement_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pharmacy_returns', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->foreignId('pharmacy_sale_id')->constrained()->restrictOnDelete();
            $t->text('reason');
            $t->decimal('refund_amount', 18, 2);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pharmacy_return_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pharmacy_return_id')->constrained()->restrictOnDelete();
            $t->foreignId('allocation_id')->constrained('pharmacy_sale_item_batches')->restrictOnDelete();
            $t->decimal('quantity', 18, 3);
            $t->decimal('refund_amount', 18, 2);
            $t->decimal('gross_amount', 18, 2);
            $t->decimal('discount_amount', 18, 2);
            $t->decimal('cost_total', 18, 2);
            $t->string('disposition', 30);
            $t->foreignId('movement_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('pharmacy_payments', function (Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->foreignId('pharmacy_sale_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 18, 2);
            $t->foreignId('account_id')->constrained('accounts')->restrictOnDelete();
            $t->foreignId('journal_entry_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Pharmacy sales preserve clinical, stock and financial history; use a reviewed forward migration.');
    }
};
