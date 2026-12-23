<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_batches')) {
            Schema::create('inventory_batches', function (Blueprint $t) {
                $t->id();
                $t->foreignId('store_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('batch_no', 100)->nullable();
                $t->date('expiry_date')->nullable();
                $t->char('identity_key', 64)->unique();
                $t->timestamps();
                $t->index(['store_id', 'item_id']);
            });
        }
        if (! Schema::hasTable('inventory_movements')) {
            Schema::create('inventory_movements', function (Blueprint $t) {
                $t->id();
                $t->foreignId('inventory_batch_id')->constrained()->restrictOnDelete();
                $t->foreignId('store_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('item_code', 50);
                $t->string('item_name', 200);
                $t->string('unit', 50);
                $t->string('movement_type', 40);
                $t->date('movement_date');
                $t->decimal('quantity', 18, 3);
                $t->decimal('unit_acquisition_cost', 14, 4);
                $t->decimal('total_value', 20, 2);
                $t->char('currency_code', 3);
                $t->string('source_type', 60);
                $t->unsignedBigInteger('source_id');
                $t->unsignedBigInteger('source_line_id');
                $t->foreignId('goods_receipt_item_id')->nullable()->constrained()->restrictOnDelete();
                $t->string('reference_no', 60);
                $t->foreignId('journal_entry_id')->nullable()->constrained()->restrictOnDelete();
                $t->foreignId('reversal_of_id')->nullable()->unique()->constrained('inventory_movements')->restrictOnDelete();
                $t->foreignId('posted_by')->nullable()->constrained('users')->restrictOnDelete();
                $t->timestamp('posted_at');
                $t->timestamp('created_at')->useCurrent();
                $t->unique(['source_type', 'source_id', 'source_line_id', 'movement_type'], 'inventory_source_movement_unique');
                $t->index(['store_id', 'item_id', 'movement_date'], 'inventory_store_item_date');
                $t->index(['movement_type', 'movement_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_batches');
    }
};
