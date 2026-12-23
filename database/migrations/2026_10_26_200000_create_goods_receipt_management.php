<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('goods_receipts')) {
            Schema::create('goods_receipts', function (Blueprint $t) {
                $t->id();
                $t->string('grn_no', 30)->unique();
                $t->date('receipt_date');
                $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
                $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
                $t->foreignId('store_id')->constrained()->restrictOnDelete();
                $t->string('po_no', 30);
                $t->string('supplier_code', 30);
                $t->string('supplier_name', 200);
                $t->string('store_code', 50);
                $t->string('store_name', 180);
                $t->string('department_name', 200);
                $t->char('currency_code', 3);
                $t->string('delivery_reference', 150);
                $t->text('remarks')->nullable();
                $t->decimal('accepted_value', 18, 2)->default(0);
                $t->string('status', 20)->default('draft');
                foreach (['created_by', 'updated_by', 'verified_by', 'posted_by', 'cancelled_by', 'reversed_by'] as $f) {
                    $t->foreignId($f)->nullable()->constrained('users')->restrictOnDelete();
                }
                foreach (['verified_at', 'posted_at', 'cancelled_at', 'reversed_at'] as $f) {
                    $t->timestamp($f)->nullable();
                }
                foreach (['received_by_name', 'verified_by_name', 'posted_by_name', 'reversed_by_name'] as $f) {
                    $t->string($f, 200)->nullable();
                }
                foreach (['verification_remarks', 'cancellation_reason', 'reversal_reason'] as $f) {
                    $t->text($f)->nullable();
                }
                $t->date('reversal_date')->nullable();
                $t->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
                $t->foreignId('reversal_journal_entry_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
                $t->foreignId('inventory_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
                $t->foreignId('grni_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
                $t->timestamps();
                $t->index(['status', 'receipt_date']);
                $t->index(['store_id', 'status']);
            });
        }
        if (! Schema::hasTable('goods_receipt_items')) {
            Schema::create('goods_receipt_items', function (Blueprint $t) {
                $t->id();
                $t->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
                $t->unsignedSmallInteger('line_number');
                $t->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('item_code', 50);
                $t->string('item_name', 200);
                $t->string('unit', 50);
                $t->boolean('track_batch');
                $t->boolean('track_expiry');
                $t->decimal('ordered_quantity', 14, 3);
                foreach (['received_quantity', 'accepted_quantity', 'rejected_quantity'] as $f) {
                    $t->decimal($f, 14, 3);
                }
                $t->decimal('agreed_unit_cost', 14, 4);
                $t->decimal('actual_unit_cost', 14, 4);
                $t->decimal('accepted_value', 18, 2);
                $t->string('batch_no', 100)->nullable();
                $t->date('expiry_date')->nullable();
                foreach (['rejection_reason', 'cost_variance_reason', 'remarks'] as $f) {
                    $t->text($f)->nullable();
                }
                $t->timestamps();
                $t->unique(['goods_receipt_id', 'line_number']);
                $t->index(['item_id', 'batch_no', 'expiry_date'], 'grn_item_batch_lookup');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
