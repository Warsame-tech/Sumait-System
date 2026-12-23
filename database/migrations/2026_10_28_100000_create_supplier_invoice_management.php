<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoices', function (Blueprint $t) {
            $t->id(); $t->string('invoice_no',30)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $t->string('supplier_invoice_no',150); $t->string('supplier_invoice_key',150);
            $t->unique(['supplier_id','supplier_invoice_key'],'supplier_invoice_number_unique');
            $t->string('supplier_name',200); $t->string('supplier_code',30);
            $t->text('supplier_address')->nullable(); $t->string('po_no',30);
            foreach(['invoice_date','received_date','due_date'] as $f){$t->date($f);}
            $t->char('currency_code',3); $t->unsignedSmallInteger('payment_terms_days');
            foreach(['subtotal','discount','tax','total','grni_value'] as $f){$t->decimal($f,20,2)->default(0);}
            $t->decimal('variance',20,2)->default(0);
            $t->string('status',20)->default('draft')->index();
            $t->text('remarks')->nullable();$t->text('resolution_reason')->nullable();
            $t->foreignId('variance_authorized_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('variance_authorized_at')->nullable();
            $t->foreignId('payable_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->foreignId('variance_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            foreach(['journal_entry_id','reversal_journal_entry_id'] as $f){$t->foreignId($f)->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();}
            foreach(['created','updated','verified','posted','cancelled','reversed'] as $stage){
                $t->foreignId($stage.'_by')->nullable()->constrained('users')->restrictOnDelete();
                $t->string($stage.'_by_name',200)->nullable();
                if(!in_array($stage,['created','updated'])){$t->timestamp($stage.'_at')->nullable();}
            }
            $t->date('posting_date')->nullable();$t->date('reversal_date')->nullable();
            $t->text('cancellation_reason')->nullable();$t->text('reversal_reason')->nullable();
            $t->timestamps();$t->index(['supplier_id','invoice_date']);$t->index(['status','due_date']);
        });
        Schema::create('supplier_invoice_items', function (Blueprint $t) {
            $t->id();$t->foreignId('supplier_invoice_id')->constrained()->restrictOnDelete();
            $t->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('goods_receipt_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->foreignId('grni_account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $t->string('item_code',50);$t->string('item_name',200);$t->string('unit',50);$t->string('grn_no',30);
            $t->string('batch_no',100)->nullable();$t->date('expiry_date')->nullable();
            $t->decimal('quantity',14,3);$t->decimal('unit_invoice_cost',14,4);
            $t->decimal('po_unit_cost',14,4);$t->decimal('grn_unit_cost',14,4);
            foreach(['discount','tax','line_total','grni_value'] as $f){$t->decimal($f,20,2);}
            $t->decimal('variance',20,2);
            $t->boolean('requires_resolution')->default(false);
            $t->unique(['supplier_invoice_id','goods_receipt_item_id'],'invoice_receipt_item_unique');
        });
    }
    public function down(): void { /* Retain posted supplier liabilities and evidence. */ }
};
