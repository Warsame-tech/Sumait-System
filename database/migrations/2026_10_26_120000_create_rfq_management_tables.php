<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rfqs')) {
            Schema::create('rfqs', function (Blueprint $t) {
                $t->id();
                $t->string('rfq_no', 30)->unique();
                $t->date('rfq_date');
                $t->date('quotation_deadline');
                $t->foreignId('purchase_request_id')->constrained()->restrictOnDelete();
                $t->string('status', 20)->default('draft');
                $t->text('remarks')->nullable();
                foreach (['created_by', 'updated_by', 'issued_by', 'closed_by', 'cancelled_by'] as $field) {
                    $t->foreignId($field)->nullable()->constrained('users')->restrictOnDelete();
                }
                $t->timestamp('issued_at')->nullable();
                $t->timestamp('closed_at')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->text('cancellation_reason')->nullable();
                $t->timestamps();
                $t->index(['status', 'rfq_date']);
            });
        }
        if (! Schema::hasTable('rfq_items')) {
            Schema::create('rfq_items', function (Blueprint $t) {
                $t->id();
                $t->foreignId('rfq_id')->constrained()->restrictOnDelete();
                $t->foreignId('purchase_request_item_id')->constrained()->restrictOnDelete();
                $t->foreignId('item_id')->constrained()->restrictOnDelete();
                $t->string('item_code', 50);
                $t->string('item_name', 200);
                $t->string('unit', 50);
                $t->decimal('quantity', 14, 3);
                $t->text('remarks')->nullable();
                $t->timestamps();
                $t->unique(['rfq_id', 'purchase_request_item_id']);
            });
        }
        if (! Schema::hasTable('rfq_suppliers')) {
            Schema::create('rfq_suppliers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('rfq_id')->constrained()->restrictOnDelete();
                $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
                $t->string('supplier_code', 30);
                $t->string('supplier_name', 200);
                $t->string('contact_person', 150)->nullable();
                $t->string('phone', 40);
                $t->string('email', 190)->nullable();
                $t->text('address')->nullable();
                $t->timestamps();
                $t->unique(['rfq_id', 'supplier_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rfq_suppliers');
        Schema::dropIfExists('rfq_items');
        Schema::dropIfExists('rfqs');
    }
};
