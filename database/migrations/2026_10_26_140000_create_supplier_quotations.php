<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_quotations')) {
            Schema::create('supplier_quotations', function (Blueprint $t) {
                $t->id();
                $t->string('quotation_no', 30)->unique();
                $t->foreignId('rfq_id')->constrained()->restrictOnDelete();
                $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
                $t->string('supplier_reference', 150);
                $t->string('supplier_name', 200);
                $t->date('quotation_date');
                $t->date('received_date');
                $t->date('valid_until');
                $t->char('currency_code', 3);
                $t->foreign('currency_code')->references('code')->on('currencies')->restrictOnDelete();
                $t->text('delivery_terms')->nullable();
                $t->unsignedSmallInteger('lead_time_days')->default(0);
                $t->unsignedSmallInteger('payment_terms_days')->default(0);
                $t->text('remarks')->nullable();
                $t->text('late_entry_reason')->nullable();
                $t->foreignId('late_authorized_by')->nullable()->constrained('users')->restrictOnDelete();
                $t->timestamp('late_authorized_at')->nullable();
                foreach (['subtotal', 'discount', 'tax', 'total'] as $f) {
                    $t->decimal($f, 20, 4)->default(0);
                }
                $t->string('status', 20)->default('draft');
                foreach (['created_by', 'updated_by', 'submitted_by', 'evaluated_by', 'awarded_by', 'rejected_by', 'cancelled_by'] as $f) {
                    $t->foreignId($f)->nullable()->constrained('users')->restrictOnDelete();
                }
                foreach (['submitted_at', 'evaluated_at', 'awarded_at', 'rejected_at', 'cancelled_at'] as $f) {
                    $t->timestamp($f)->nullable();
                }
                foreach (['evaluation_remarks', 'award_justification', 'rejection_reason', 'cancellation_reason'] as $f) {
                    $t->text($f)->nullable();
                }
                // Nullable unique key independently enforces one active winner per RFQ.
                $t->foreignId('active_award_rfq_id')->nullable()->unique()->constrained('rfqs')->restrictOnDelete();
                $t->timestamps();
                $t->unique(['rfq_id', 'supplier_id']);
                $t->index(['status', 'quotation_date']);
            });
        }
        if (! Schema::hasTable('supplier_quotation_items')) {
            Schema::create('supplier_quotation_items', function (Blueprint $t) {
                $t->id();
                $t->foreignId('supplier_quotation_id')->constrained()->restrictOnDelete();
                $t->foreignId('rfq_item_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('item_code', 50);
                $t->string('item_name', 200);
                $t->string('unit', 50);
                $t->decimal('offered_quantity', 14, 3);
                $t->decimal('unit_purchase_price', 14, 4);
                foreach (['discount', 'tax', 'line_total'] as $f) {
                    $t->decimal($f, 20, 4)->default(0);
                }
                $t->string('availability', 30);
                $t->unsignedSmallInteger('lead_time_days')->default(0);
                $t->text('shelf_life_commitment')->nullable();
                $t->text('remarks')->nullable();
                $t->timestamps();
                $t->unique(['supplier_quotation_id', 'rfq_item_id'], 'quotation_rfq_item_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quotation_items');
        Schema::dropIfExists('supplier_quotations');
    }
};
