<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $orphans = DB::table('purchase_request_items as line')->leftJoin('items', 'items.id', '=', 'line.item_id')->whereNull('items.id')->pluck('line.id');
        if ($orphans->isNotEmpty()) {
            throw new RuntimeException('Orphan purchase request line IDs: '.$orphans->implode(', ').'. Resolve references without deleting history, then rerun migration.');
        }
        $columns = collect(Schema::getColumns('purchase_request_items'))->keyBy('name');
        $itemColumns = collect(Schema::getColumns('items'))->keyBy('name');
        if ($columns['item_id']['type'] !== $itemColumns['id']['type']) {
            throw new RuntimeException('Item key types are incompatible. Migration stopped without changing request data.');
        }
        if (! collect(Schema::getForeignKeys('purchase_request_items'))->contains(fn ($key) => $key['columns'] === ['item_id'])) {
            Schema::table('purchase_request_items', fn (Blueprint $t) => $t->foreign('item_id', 'pr_items_item_fk')->references('id')->on('items')->restrictOnDelete());
        }
    }

    public function down(): void
    {
        Schema::table('purchase_request_items', fn (Blueprint $t) => $t->dropForeign('pr_items_item_fk'));
    }
};
