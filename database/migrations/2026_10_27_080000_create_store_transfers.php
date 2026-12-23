<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('transfer_no', 30)->unique();
            $t->date('transfer_date');
            $t->foreignId('source_store_id')->constrained('stores')->restrictOnDelete();
            $t->foreignId('destination_store_id')->constrained('stores')->restrictOnDelete();
            $t->string('source_store_name', 200);
            $t->string('destination_store_name', 200);
            $t->string('status', 20)->default('draft')->index();
            $t->char('currency_code', 3)->default('USD');
            $t->decimal('total_value', 20, 2)->default(0);
            $t->text('remarks')->nullable();
            foreach (['created', 'updated', 'submitted', 'approved', 'dispatched', 'received', 'cancelled'] as $stage) {
                $t->foreignId($stage.'_by')->nullable()->constrained('users')->restrictOnDelete();
                $t->string($stage.'_by_name', 200)->nullable();
                if (! in_array($stage, ['created', 'updated'])) {
                    $t->timestamp($stage.'_at')->nullable();
                }
            }
            $t->date('dispatch_date')->nullable();
            $t->date('receipt_date')->nullable();
            $t->text('cancellation_reason')->nullable();
            foreach (['source_account_id', 'destination_account_id', 'transit_account_id'] as $f) {
                $t->foreignId($f)->nullable()->constrained('accounts')->restrictOnDelete();
            }
            foreach (['dispatch_journal_entry_id', 'receipt_journal_entry_id'] as $f) {
                $t->foreignId($f)->nullable()->constrained('journal_entries')->restrictOnDelete();
            }
            $t->timestamps();
            $t->index(['source_store_id', 'destination_store_id', 'transfer_date'], 'transfer_stores_date');
        });
        Schema::create('store_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_transfer_id')->constrained()->restrictOnDelete();
            $t->foreignId('inventory_batch_id')->constrained()->restrictOnDelete();
            $t->foreignId('item_id')->constrained()->restrictOnDelete();
            $t->string('item_code', 50);
            $t->string('item_name', 200);
            $t->string('unit', 50);
            $t->string('batch_no', 100)->nullable();
            $t->date('expiry_date')->nullable();
            $t->decimal('quantity', 18, 3);
            $t->decimal('unit_cost', 14, 4);
            $t->decimal('total_value', 20, 2);
            $t->unique(['store_transfer_id', 'inventory_batch_id'], 'transfer_batch_unique');
        });
    }

    public function down(): void
    {
        // Transfer and posting history is permanent.
    }
};
