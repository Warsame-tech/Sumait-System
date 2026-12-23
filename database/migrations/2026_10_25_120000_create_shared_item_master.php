<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('item_categories')) {
            Schema::create('item_categories', function (Blueprint $t) {
                $t->id();
                $t->string('code', 50)->unique();
                $t->string('name', 150);
                $t->text('description')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('items')) {
            Schema::create('items', function (Blueprint $t) {
                $t->id();
                $t->string('item_code', 50)->unique();
                $t->string('name', 200);
                $t->foreignId('item_category_id')->constrained()->restrictOnDelete();
                $t->string('item_type', 30);
                $t->string('unit', 50);
                $t->text('description')->nullable();
                $t->decimal('purchase_cost', 14, 4)->default(0);
                $t->decimal('selling_price', 14, 4)->nullable();
                $t->boolean('track_batch')->default(false);
                $t->boolean('track_expiry')->default(false);
                $t->boolean('is_stock_item')->default(true);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->index(['is_active', 'item_category_id']);
                $t->index('item_type');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
        Schema::dropIfExists('item_categories');
    }
};
