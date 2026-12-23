<?php

namespace App\Services\Procurement;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\JournalEntry;
use App\Models\Menu;
use App\Models\Store;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

class InventoryLedgerService
{
    public function receipt(GoodsReceipt $grn): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \DomainException('Inventory writes require the source posting transaction.');
        }
        if (! $grn->posted_at || ! in_array($grn->status, ['posted', 'reversed'], true)) {
            throw new \DomainException('Only posted GRNs may enter the inventory ledger.');
        }
        Store::whereKey($grn->store_id)->lockForUpdate()->firstOrFail();
        $this->validateJournal($grn);
        foreach ($grn->items()->get() as $line) {
            if (! BigDecimal::of($line->accepted_quantity)->isGreaterThan(0)) {
                continue;
            }
            $batch = $this->batch($grn, $line);
            $this->write($grn, $line, $batch, false);
        }
    }

    public function reverse(GoodsReceipt $grn): void
    {
        if (DB::transactionLevel() < 1 || $grn->status !== 'reversed') {
            throw new \DomainException('A source reversal transaction is required.');
        }
        $this->receipt($grn);
        $this->validateJournal($grn, true);
        foreach ($grn->items()->get() as $line) {
            if (! BigDecimal::of($line->accepted_quantity)->isGreaterThan(0)) {
                continue;
            }
            $original = InventoryMovement::where('source_type', 'goods_receipt')->where('source_id', $grn->id)->where('source_line_id', $line->id)->where('movement_type', 'goods_receipt_in')->firstOrFail();
            $batch = InventoryBatch::findOrFail($original->inventory_batch_id);
            $this->write($grn, $line, $batch, true, $original);
        }
    }

    private function batch(GoodsReceipt $grn, GoodsReceiptItem $line): InventoryBatch
    {
        $identity = hash('sha256', json_encode([$grn->store_id, $line->item_id, $line->batch_no, $line->expiry_date?->toDateString()]));

        return InventoryBatch::firstOrCreate(['identity_key' => $identity], ['store_id' => $grn->store_id, 'item_id' => $line->item_id, 'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date?->toDateString()]);
    }

    private function write(GoodsReceipt $grn, GoodsReceiptItem $line, InventoryBatch $batch, bool $reverse, ?InventoryMovement $original = null): void
    {
        $type = $reverse ? 'controlled_reversal' : 'goods_receipt_in';
        $qty = BigDecimal::of($line->accepted_quantity);
        $value = BigDecimal::of($line->accepted_value);
        if ($reverse) {
            $qty = $qty->negated();
            $value = $value->negated();
        }
        $data = ['inventory_batch_id' => $batch->id, 'store_id' => $grn->store_id, 'item_id' => $line->item_id, 'item_code' => $line->item_code, 'item_name' => $line->item_name, 'unit' => $line->unit, 'movement_type' => $type,
            'movement_date' => ($reverse ? $grn->reversal_date : $grn->receipt_date)->toDateString(), 'quantity' => (string) $qty->toScale(3), 'unit_acquisition_cost' => $line->actual_unit_cost, 'total_value' => (string) $value->toScale(2),
            'currency_code' => $grn->currency_code, 'source_type' => 'goods_receipt', 'source_id' => $grn->id, 'source_line_id' => $line->id, 'goods_receipt_item_id' => $line->id, 'reference_no' => $grn->grn_no,
            'journal_entry_id' => $reverse ? $grn->reversal_journal_entry_id : $grn->journal_entry_id, 'reversal_of_id' => $original?->id, 'posted_by' => $reverse ? $grn->reversed_by : $grn->posted_by, 'posted_at' => ($reverse ? $grn->reversed_at : $grn->posted_at)->toDateTimeString()];
        $existing = InventoryMovement::where('source_type', 'goods_receipt')->where('source_id', $grn->id)->where('source_line_id', $line->id)->where('movement_type', $type)->first();
        if ($existing) {
            foreach ($data as $key => $expected) {
                $actual = $key === 'movement_date' ? $existing->movement_date->toDateString() : $existing->getRawOriginal($key);
                if (in_array($key, ['quantity', 'unit_acquisition_cost', 'total_value'], true) ? ! BigDecimal::of($actual)->isEqualTo($expected) : (string) $actual !== (string) $expected) {
                    throw new \DomainException('Existing inventory movement differs from its source '.$grn->grn_no.' line '.$line->id.' ('.$key.').');
                }
            }

            return;
        }
        $balance = InventoryMovement::where('inventory_batch_id', $batch->id)->selectRaw('COALESCE(SUM(quantity),0) AS quantity, COALESCE(SUM(total_value),0) AS value')->first();
        if (BigDecimal::of($balance->quantity)->plus($qty)->isLessThan(0) || BigDecimal::of($balance->value)->plus($value)->isLessThan(0)) {
            throw new \DomainException('This reversal would make stock quantity or inventory value negative.');
        }
        InventoryMovement::create([...$data, 'created_at' => now()]);
    }

    private function validateJournal(GoodsReceipt $grn, bool $reverse = false): void
    {
        $sum = BigDecimal::zero();
        foreach ($grn->items()->get() as $line) {
            if (! BigDecimal::of($line->received_quantity)->isEqualTo(BigDecimal::of($line->accepted_quantity)->plus($line->rejected_quantity))) {
                throw new \DomainException('Receipt quantities do not reconcile.');
            }
            if (! BigDecimal::of($line->accepted_quantity)->multipliedBy($line->actual_unit_cost)->toScale(2, RoundingMode::HALF_UP)->isEqualTo($line->accepted_value)) {
                throw new \DomainException('Receipt acquisition values do not reconcile.');
            }
            $sum = $sum->plus($line->accepted_value);
        }
        if (! $sum->isEqualTo($grn->accepted_value)) {
            throw new \DomainException('Receipt header and line values differ.');
        }
        $id = $reverse ? $grn->reversal_journal_entry_id : $grn->journal_entry_id;
        if ($sum->isZero() && ! $id) {
            return;
        }
        $journal = JournalEntry::with('lines')->find($id);
        if (! $journal || $journal->status !== 'posted' || $journal->source_type !== ($reverse ? 'goods_receipt_reversal' : 'goods_receipt') || (int) $journal->source_id !== $grn->id || ! $sum->isEqualTo($journal->total_debit) || ! $sum->isEqualTo($journal->total_credit)) {
            throw new \DomainException('Missing or inconsistent posted journal for '.$grn->grn_no.'.');
        }
        $debit = BigDecimal::zero();
        $credit = BigDecimal::zero();
        foreach ($journal->lines as $line) {
            $debit = $debit->plus($line->debit);
            $credit = $credit->plus($line->credit);
        }
        if (! $debit->isEqualTo($sum) || ! $credit->isEqualTo($sum) || $journal->lines->count() !== 2) {
            throw new \DomainException('Inventory journal lines do not reconcile.');
        }
        $inventory = $journal->lines->firstWhere('account_id', $grn->inventory_account_id);
        $grni = $journal->lines->firstWhere('account_id', $grn->grni_account_id);
        if (! $inventory || ! $grni || ! BigDecimal::of($reverse ? $inventory->credit : $inventory->debit)->isEqualTo($sum) || ! BigDecimal::of($reverse ? $grni->debit : $grni->credit)->isEqualTo($sum)) {
            throw new \DomainException('The source inventory/GRNI accounts do not reconcile.');
        }
        if ($reverse && (int) $journal->reversal_of_id !== (int) $grn->journal_entry_id) {
            throw new \DomainException('Receipt reversal journal does not reference the original journal.');
        }
    }

    public function backfill(): array
    {
        return DB::transaction(function () {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $before = InventoryMovement::count();
            $receipts = GoodsReceipt::whereIn('status', ['posted', 'reversed'])->orderBy('id')->lockForUpdate()->get();
            $legacy = app(ReceiptStockLedger::class)->legacySnapshot();
            foreach ($receipts as $grn) {
                $this->receipt($grn);
                if ($grn->status === 'reversed') {
                    $this->reverse($grn);
                }
            }
            $this->assertReady();
            $actual = [];
            foreach ($this->balancesQuery()->where('m.source_type', 'goods_receipt')->get() as $b) {
                if (BigDecimal::of($b->on_hand_quantity)->isZero() && BigDecimal::of($b->total_inventory_value)->isZero()) {
                    continue;
                }$actual[$this->key($b->store_id, $b->item_id, $b->batch_no, $b->expiry_date)] = [(string) BigDecimal::of($b->on_hand_quantity)->toScale(3), (string) BigDecimal::of($b->total_inventory_value)->toScale(2)];
            }
            ksort($legacy);
            ksort($actual);
            if ($legacy !== $actual) {
                throw new \DomainException('Legacy receipt balances and inventory movements differ. Backfill rolled back.');
            }

            return ['receipts_checked' => $receipts->count(), 'movements_created' => InventoryMovement::count() - $before, 'movements_total' => InventoryMovement::count(), 'batch_balances' => count($actual), 'reconciled' => true];
        }, 5);
    }

    public function assertReady(): void
    {
        $orphan = InventoryMovement::where('source_type', 'goods_receipt')->where(function ($q) {
            $q->whereNotIn('movement_type', ['goods_receipt_in', 'controlled_reversal'])->orWhereNotExists(function ($q) {
                $q->selectRaw('1')->from('goods_receipt_items as i')->join('goods_receipts as g', 'g.id', '=', 'i.goods_receipt_id')->whereColumn('i.id', 'inventory_movements.source_line_id')->whereColumn('g.id', 'inventory_movements.source_id')->where('i.accepted_quantity', '>', 0)->where(function ($q) {
                    $q->where(fn ($q) => $q->where('inventory_movements.movement_type', 'goods_receipt_in')->whereIn('g.status', ['posted', 'reversed']))->orWhere(fn ($q) => $q->where('inventory_movements.movement_type', 'controlled_reversal')->where('g.status', 'reversed'));
                });
            });
        })->exists();
        if ($orphan) {
            throw new \DomainException('Inventory contains a GRN movement without a matching posted source. Reconcile the ledger before proceeding.');
        }

        $missing = GoodsReceiptItem::where('accepted_quantity', '>', 0)->whereHas('goodsReceipt', fn ($q) => $q->whereIn('status', ['posted', 'reversed']))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as m')->whereColumn('m.source_line_id', 'goods_receipt_items.id')->whereColumn('m.source_id', 'goods_receipt_items.goods_receipt_id')->where('m.source_type', 'goods_receipt')->where('m.movement_type', 'goods_receipt_in'))->exists();
        $missingReversal = GoodsReceiptItem::where('accepted_quantity', '>', 0)->whereHas('goodsReceipt', fn ($q) => $q->where('status', 'reversed'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as m')->whereColumn('m.source_line_id', 'goods_receipt_items.id')->whereColumn('m.source_id', 'goods_receipt_items.goods_receipt_id')->where('m.source_type', 'goods_receipt')->where('m.movement_type', 'controlled_reversal'))->exists();
        if ($missing || $missingReversal) {
            throw new \DomainException('Inventory history backfill is incomplete. Run inventory:backfill-grns before using inventory balances.');
        }
    }

    public function balancesQuery()
    {
        return DB::table('inventory_movements as m')->join('inventory_batches as b', 'b.id', '=', 'm.inventory_batch_id')->join('stores as s', 's.id', '=', 'm.store_id')->join('items as i', 'i.id', '=', 'm.item_id')
            ->select(['b.id', 'b.store_id', 's.store_code', 's.name as store_name', 'b.item_id', 'i.item_code', 'i.name as item_name', 'i.unit', 'b.batch_no', 'b.expiry_date', 'm.currency_code'])
            ->selectRaw('SUM(m.quantity) AS on_hand_quantity, SUM(m.total_value) AS total_inventory_value')
            ->groupBy('b.id', 'b.store_id', 's.store_code', 's.name', 'b.item_id', 'i.item_code', 'i.name', 'i.unit', 'b.batch_no', 'b.expiry_date', 'm.currency_code');
    }

    public function key($store, $item, $batch, $expiry): string
    {
        return json_encode([(int) $store, (int) $item, $batch, $expiry ? substr((string) $expiry, 0, 10) : null]);
    }
}
