<?php

namespace App\Services\Procurement;

use App\Models\GoodsReceiptItem;
use Brick\Math\BigDecimal;

/** Inventory movement reads; the legacy GRN derivation is retained only for controlled migration reconciliation. */
class ReceiptStockLedger
{
    public function balances(int $storeId, ?int $itemId = null): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('inventory_movements')) { return $this->legacyBalances($storeId, $itemId); }
        $ledger=app(InventoryLedgerService::class);$ledger->assertReady();
        $query=$ledger->balancesQuery()->where('m.store_id',$storeId)->when($itemId,fn($q)=>$q->where('m.item_id',$itemId));
        return $query->get()->filter(fn($b)=>BigDecimal::of($b->on_hand_quantity)->isGreaterThan(0))->map(fn($b)=>['store_id'=>$b->store_id,'item_id'=>$b->item_id,'item_code'=>$b->item_code,'item_name'=>$b->item_name,'unit'=>$b->unit,'batch_no'=>$b->batch_no,'expiry_date'=>$b->expiry_date,'quantity'=>(string)BigDecimal::of($b->on_hand_quantity)->toScale(3),'acquisition_value'=>(string)BigDecimal::of($b->total_inventory_value)->toScale(2)])->values()->all();
    }

    public function movements(int $receiptId): array
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('inventory_movements')) { return $this->legacyMovements($receiptId); }
        app(InventoryLedgerService::class)->assertReady();
        return \App\Models\InventoryMovement::with('batch')->where('source_type','goods_receipt')->where('source_id',$receiptId)->orderBy('id')->get()->map(fn($m)=>['id'=>$m->id,'source_line_id'=>$m->source_line_id,'store_id'=>$m->store_id,'item_code'=>$m->item_code,'batch_no'=>$m->batch->batch_no,'expiry_date'=>$m->batch->expiry_date?->toDateString(),'actual_unit_cost'=>$m->unit_acquisition_cost,'movement'=>$m->movement_type==='goods_receipt_in'?'receipt':'receipt_reversal','date'=>$m->movement_date->toDateString(),'quantity'=>$m->quantity,'value'=>$m->total_value])->all();
    }

    public function legacySnapshot(): array
    {
        $snapshot=[];$ledger=app(InventoryLedgerService::class);
        foreach (\App\Models\GoodsReceipt::where('status','posted')->distinct()->pluck('store_id') as $store) {
            foreach ($this->legacyBalances($store) as $b) { $snapshot[$ledger->key($b['store_id'],$b['item_id'],$b['batch_no'],$b['expiry_date'])]=[$b['quantity'],$b['acquisition_value']]; }
        }
        return $snapshot;
    }

    public function legacyBalances(int $storeId, ?int $itemId = null): array
    {
        $rows = GoodsReceiptItem::whereHas('goodsReceipt', fn ($q) => $q->where('store_id', $storeId)->where('status', 'posted'))->when($itemId, fn ($q) => $q->where('item_id', $itemId))->orderBy('id')->get();
        $groups = [];
        foreach ($rows as $row) {
            $key = json_encode([$row->item_id, $row->batch_no, $row->expiry_date?->toDateString()]);
            $group = $groups[$key] ?? ['store_id' => $storeId, 'item_id' => $row->item_id, 'item_code' => $row->item_code, 'item_name' => $row->item_name, 'unit' => $row->unit, 'batch_no' => $row->batch_no, 'expiry_date' => $row->expiry_date?->toDateString(), 'quantity' => '0.000', 'acquisition_value' => '0.00'];
            $group['quantity'] = (string) BigDecimal::of($group['quantity'])->plus($row->accepted_quantity)->toScale(3);
            $group['acquisition_value'] = (string) BigDecimal::of($group['acquisition_value'])->plus($row->accepted_value)->toScale(2);
            $groups[$key] = $group;
        }

        return array_values(array_filter($groups, fn ($g) => BigDecimal::of($g['quantity'])->isGreaterThan(0)));
    }

    public function legacyMovements(int $receiptId): array
    {
        $rows = GoodsReceiptItem::with('goodsReceipt')->where('goods_receipt_id', $receiptId)->get();
        $out = [];
        foreach ($rows as $row) {
            $r = $row->goodsReceipt;
            if (! $r->posted_at || ! BigDecimal::of($row->accepted_quantity)->isGreaterThan(0)) {
                continue;
            }
            $base = ['source_line_id' => $row->id, 'store_id' => $r->store_id, 'item_code' => $row->item_code, 'batch_no' => $row->batch_no, 'expiry_date' => $row->expiry_date?->toDateString(), 'actual_unit_cost' => $row->actual_unit_cost];
            $out[] = [...$base, 'movement' => 'receipt', 'date' => $r->receipt_date->toDateString(), 'quantity' => $row->accepted_quantity, 'value' => $row->accepted_value];
            if ($r->status === 'reversed') {
                $out[] = [...$base, 'movement' => 'receipt_reversal', 'date' => $r->reversal_date->toDateString(), 'quantity' => (string) BigDecimal::of($row->accepted_quantity)->negated(), 'value' => (string) BigDecimal::of($row->accepted_value)->negated()];
            }
        }

return $out;
    }
}
