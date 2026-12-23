<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $t) {
            $t->decimal('proposed_selling_price',14,4)->nullable();
            $t->decimal('awarded_unit_purchase_price',14,4)->nullable();
            $t->text('price_amendment_reason')->nullable();
            $t->foreignId('price_amendment_requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('price_amendment_approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('price_amendment_approved_at')->nullable();
        });
    }

    public function down(): void { /* Preserve historical price evidence. */ }
};
