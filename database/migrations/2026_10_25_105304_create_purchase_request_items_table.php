<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_request_items', function (Blueprint $table) {
            $table->id();

            // Purchase Request relationship
            $table->foreignId('purchase_request_id')
                ->constrained('purchase_requests')
                ->restrictOnDelete();

            // Inventory item reference.
            // No foreign key until the existing item table
            // and its primary-key type are confirmed.
            $table->unsignedBigInteger('item_id');

            // Requested quantity
            $table->decimal('quantity', 14, 3);

            // Supports full and partial approval
            $table->decimal('approved_quantity', 14, 3)
                ->nullable();

            // Estimated purchasing cost
            $table->decimal('estimated_unit_cost', 14, 4)
                ->nullable();

            // Request and approval remarks
            $table->text('remarks')->nullable();
            $table->text('approval_remarks')->nullable();

            $table->timestamps();

            $table->index('item_id');

            $table->index(
                ['purchase_request_id', 'item_id'],
                'pr_items_request_item_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_items');
    }
};
