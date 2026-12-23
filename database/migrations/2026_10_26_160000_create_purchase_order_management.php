<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_orders')) {
            Schema::create('purchase_orders', function (Blueprint $t) {
                $t->id();
                $t->string('po_no', 30)->unique();
                $t->date('po_date');
                $t->foreignId('supplier_quotation_id')->constrained()->restrictOnDelete();
                $t->foreignId('rfq_id')->constrained()->restrictOnDelete();
                $t->foreignId('purchase_request_id')->constrained()->restrictOnDelete();
                $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
                $t->foreignId('department_id')->constrained()->restrictOnDelete();
                $t->string('supplier_code', 30);
                $t->string('supplier_name', 200);
                $t->text('supplier_address')->nullable();
                $t->string('supplier_contact', 200)->nullable();
                $t->string('supplier_phone', 50)->nullable();
                $t->string('supplier_email')->nullable();
                $t->string('department_name', 200);
                $t->string('pr_no', 30);
                $t->string('rfq_no', 30);
                $t->string('quotation_no', 30);
                $t->string('supplier_reference', 150);
                $t->char('currency_code', 3);
                $t->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
                $t->unsignedSmallInteger('payment_terms_days');
                $t->unsignedSmallInteger('lead_time_days');
                $t->text('delivery_terms')->nullable();
                $t->text('delivery_address');
                $t->date('expected_delivery_date');
                $t->text('remarks')->nullable();
                foreach (['subtotal', 'discount', 'tax', 'total'] as $field) {
                    $t->decimal($field, 20, 4)->default(0);
                }
                $t->string('status', 25)->default('draft');
                foreach (['created_by', 'updated_by', 'submitted_by', 'approved_by', 'cancelled_by'] as $field) {
                    $t->foreignId($field)->nullable()->constrained('users')->restrictOnDelete();
                }
                $t->string('prepared_by_name', 200);
                $t->string('approved_by_name', 200)->nullable();
                foreach (['submitted_at', 'approved_at', 'cancelled_at'] as $field) {
                    $t->timestamp($field)->nullable();
                }
                $t->text('approval_remarks')->nullable();
                $t->text('cancellation_reason')->nullable();
                $t->timestamps();
                $t->index(['status', 'po_date']);
            });
        }
        if (! Schema::hasTable('purchase_order_items')) {
            Schema::create('purchase_order_items', function (Blueprint $t) {
                $t->id();
                $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
                $t->foreignId('supplier_quotation_item_id')->constrained()->restrictOnDelete();
                $t->foreignId('purchase_request_item_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('item_code', 50);
                $t->string('item_name', 200);
                $t->string('unit', 50);
                $t->decimal('quantity', 14, 3);
                $t->decimal('received_quantity', 14, 3)->default(0);
                $t->decimal('unit_purchase_price', 14, 4);
                foreach (['discount', 'tax', 'line_total'] as $field) {
                    $t->decimal($field, 20, 4);
                }
                $t->timestamps();
                $t->unique(['purchase_order_id', 'supplier_quotation_item_id'], 'po_quotation_line_unique');
                $t->index('purchase_request_item_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
