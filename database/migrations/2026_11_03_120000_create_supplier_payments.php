<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('supplier_payments',function(Blueprint $t){
   $t->id();$t->string('payment_no',30)->unique();$t->foreignId('supplier_id')->constrained()->restrictOnDelete();
   $t->string('supplier_name',200);$t->date('payment_date');$t->string('payment_method',30);$t->foreignId('payment_account_id')->constrained('accounts')->restrictOnDelete();$t->string('account_name',255);$t->char('currency_code',3)->default('USD');$t->string('payment_reference',150);$t->decimal('total',20,2);$t->text('remarks')->nullable();$t->string('status',20)->default('draft')->index();
   foreach(['journal_entry_id','reversal_journal_entry_id'] as $field)$t->foreignId($field)->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
   foreach(['created','updated','verified','posted','cancelled','reversed'] as $stage){$t->foreignId($stage.'_by')->nullable()->constrained('users')->restrictOnDelete();$t->string($stage.'_by_name',200)->nullable();if(!in_array($stage,['created','updated']))$t->timestamp($stage.'_at')->nullable();}
   $t->date('reversal_date')->nullable();$t->text('reversal_reason')->nullable();$t->text('cancellation_reason')->nullable();$t->timestamps();$t->index(['supplier_id','payment_date']);
  });
  Schema::create('supplier_payment_allocations',function(Blueprint $t){
   $t->id();$t->foreignId('supplier_payment_id')->constrained()->restrictOnDelete();$t->foreignId('supplier_invoice_id')->constrained()->restrictOnDelete();$t->string('invoice_no',30);$t->string('supplier_invoice_no',150);$t->foreignId('payable_account_id')->constrained('accounts')->restrictOnDelete();
   foreach(['invoice_total','previously_paid','outstanding','amount'] as $field)$t->decimal($field,20,2);$t->unique(['supplier_payment_id','supplier_invoice_id'],'supplier_payment_invoice_unique');
  });
 }
 public function down(): void { /* Preserve payment and accounting history. */ }
};
