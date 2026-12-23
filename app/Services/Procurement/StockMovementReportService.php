<?php

namespace App\Services\Procurement;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only reports over the existing signed inventory ledger. */
class StockMovementReportService
{
    public function pendingTransfers(array $stores, array $filters = [])
    {
        if (! Schema::hasTable('store_transfers')) { return collect(); }
        $q = DB::table('store_transfer_items as ti')->join('store_transfers as t', 't.id', '=', 'ti.store_transfer_id')
            ->join('items as i', 'i.id', '=', 'ti.item_id')->whereIn('t.status', ['approved', 'dispatched'])
            ->where(fn ($q) => $q->whereIn('t.source_store_id', $stores)->orWhereIn('t.destination_store_id', $stores));
        if (! empty($filters['store_id'])) { $q->where(fn ($q) => $q->where('t.source_store_id', $filters['store_id'])->orWhere('t.destination_store_id', $filters['store_id'])); }
        if (! empty($filters['item_id'])) { $q->where('ti.item_id', $filters['item_id']); }
        if (! empty($filters['currency_code'])) { $q->where('t.currency_code', $filters['currency_code']); }
        if (! empty($filters['item_category_id'])) { $q->where('i.item_category_id', $filters['item_category_id']); }
        if (! empty($filters['item_search'])) {
            $term = '%'.addcslashes(trim($filters['item_search']), '%_\\').'%';
            $q->where(fn ($q) => $q->where('i.name', 'like', $term)->orWhere('i.item_code', 'like', $term));
        }
        return $q->select('t.id', 't.transfer_no', 't.status', 't.source_store_id', 't.destination_store_id', 't.source_store_name', 't.destination_store_name', 't.currency_code', 'ti.item_id', 'i.name as item_name', 'i.unit')
            ->selectRaw('SUM(ti.quantity) AS quantity')->groupBy('t.id', 't.transfer_no', 't.status', 't.source_store_id', 't.destination_store_id', 't.source_store_name', 't.destination_store_name', 't.currency_code', 'ti.item_id', 'i.name', 'i.unit')
            ->orderBy('t.id')->orderBy('ti.item_id')->get()->map(function ($t) { $t->quantity = $this->decimal($t->quantity, 3); return $t; });
    }

    public function locations(array $stores, int $item, string $currency)
    {
        $balances = DB::table('inventory_movements')->where('item_id', $item)->where('currency_code', $currency)->select('store_id')->selectRaw('SUM(quantity) AS quantity, SUM(total_value) AS value')->groupBy('store_id');
        $rows = DB::table('stores as s')->leftJoinSub($balances, 'b', 'b.store_id', '=', 's.id')->whereIn('s.id', $stores)->orderBy('s.id')
            ->select('s.id as store_id', 's.name as store_name', 's.store_code')->selectRaw('COALESCE(b.quantity, 0) AS current_balance, COALESCE(b.value, 0) AS stock_value')->get();
        $pending = $this->pendingTransfers($stores, ['item_id' => $item, 'currency_code' => $currency]);
        foreach ($rows as $row) {
            $row->current_balance = $this->decimal($row->current_balance, 3);
            $row->stock_value = $this->decimal($row->stock_value, 2);
            foreach (['approved' => 'awaiting_dispatch_in', 'dispatched' => 'in_transit_in'] as $status => $field) {
                $sum = BigDecimal::zero();
                foreach ($pending as $transfer) { if ((int) $transfer->destination_store_id === (int) $row->store_id && $transfer->status === $status) { $sum = $sum->plus($transfer->quantity); } }
                $row->$field = $this->decimal($sum, 3);
            }
        }
        return $rows;
    }

    public function directory($stores, array $filters = [])
    {
        $activity = DB::table('inventory_movements')->select('store_id', 'item_id', 'currency_code')
            ->selectRaw('SUM(CASE WHEN quantity > 0 THEN quantity ELSE 0 END) AS quantity_in, SUM(CASE WHEN quantity < 0 THEN -quantity ELSE 0 END) AS quantity_out')
            ->groupBy('store_id', 'item_id', 'currency_code');
        if (! empty($filters['date_from'])) { $activity->whereDate('movement_date', '>=', $filters['date_from']); }
        if (! empty($filters['date_to'])) { $activity->whereDate('movement_date', '<=', $filters['date_to']); }
        $current = DB::table('inventory_movements')->select('store_id', 'item_id', 'currency_code')->selectRaw('SUM(quantity) AS current_balance, SUM(total_value) AS stock_value')->groupBy('store_id', 'item_id', 'currency_code');
        return DB::query()->fromSub($current, 'c')->joinSub($activity, 'a', fn ($j) => $j->on('a.store_id', '=', 'c.store_id')->on('a.item_id', '=', 'c.item_id')->on('a.currency_code', '=', 'c.currency_code'))
            ->join('stores as s', 's.id', '=', 'c.store_id')->join('items as i', 'i.id', '=', 'c.item_id')->leftJoin('item_categories as cat', 'cat.id', '=', 'i.item_category_id')
            ->whereIn('c.store_id', $stores)->select('c.*', 'a.quantity_in', 'a.quantity_out', 's.name as store_name', 's.store_code', 'i.item_code', 'i.name as item_name', 'i.unit', 'i.item_category_id', 'cat.name as category_name');
    }

    public function history(int $store, int $item, string $currency)
    {
        // Window calculation includes the complete ledger before any outer report filters.
        $ledger = DB::table('inventory_movements as m')->where('m.store_id', $store)->where('m.item_id', $item)->where('m.currency_code', $currency)
            ->leftJoin('inventory_batches as b', 'b.id', '=', 'm.inventory_batch_id')->leftJoin('users as u', 'u.id', '=', 'm.posted_by')->leftJoin('journal_entries as j', 'j.id', '=', 'm.journal_entry_id')
            ->select('m.*', 'b.batch_no', 'b.expiry_date', 'u.username as posted_by_name', 'j.journal_number')
            ->selectRaw('SUM(m.quantity) OVER (ORDER BY m.movement_date, m.posted_at, m.id ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW) AS running_balance');
        return DB::query()->fromSub($ledger, 'h');
    }

    public function filterHistory($query, array $filters)
    {
        if (! empty($filters['date_from'])) { $query->whereDate('movement_date', '>=', $filters['date_from']); }
        if (! empty($filters['date_to'])) { $query->whereDate('movement_date', '<=', $filters['date_to']); }
        $term = trim($filters['search']['value'] ?? '');
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $types = array_keys(array_filter(\App\Models\InventoryMovement::TYPES, fn ($label) => stripos($label, $term) !== false));
            $query->where(fn ($q) => $q->where('reference_no', 'like', $like)->orWhere('batch_no', 'like', $like)->orWhere('movement_type', 'like', $like)->orWhereIn('movement_type', $types)->orWhere('posted_by_name', 'like', $like)->orWhere('journal_number', 'like', $like));
        }
        return $query;
    }

    public function decimal(mixed $value, int $scale): string
    {
        return (string) BigDecimal::of((string) ($value ?? 0))->toScale($scale, RoundingMode::HALF_UP);
    }

    public function formatHistory($rows)
    {
        return $rows->map(function ($row) {
            $row->quantity_in = $this->decimal(BigDecimal::max(0, $row->quantity), 3);
            $row->quantity_out = $this->decimal(BigDecimal::max(0, BigDecimal::of((string) $row->quantity)->negated()), 3);
            foreach (['quantity' => 3, 'running_balance' => 3, 'unit_acquisition_cost' => 4, 'total_value' => 2] as $field => $scale) { $row->$field = $this->decimal($row->$field, $scale); }
            $row->movement_label = \App\Models\InventoryMovement::TYPES[$row->movement_type] ?? ucwords(str_replace('_', ' ', $row->movement_type));
            return $row;
        });
    }
}
