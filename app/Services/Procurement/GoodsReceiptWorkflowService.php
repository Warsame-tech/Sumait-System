<?php

namespace App\Services\Procurement;

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingSetting;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Item;
use App\Models\Menu;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Store;
use App\Models\SupplierQuotation;
use App\Models\User;
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class GoodsReceiptWorkflowService
{
    public function authorize(User $user, string $ability): void
    {
        if (! app(PermissionService::class)->can($user, 'procurement.goods-receipts.index', $ability)) {
            throw new AuthorizationException('Goods Receipt permission is required.');
        }
    }

    public function allocation(int $lineId, ?int $exclude = null): array
    {
        $line = PurchaseOrderItem::findOrFail($lineId);
        $rows = GoodsReceiptItem::where('purchase_order_item_id', $lineId)->whereHas('goodsReceipt', fn ($q) => $q->whereIn('status', ['draft', 'verified', 'posted']))->when($exclude, fn ($q) => $q->where('goods_receipt_id', '!=', $exclude))->get(['accepted_quantity', 'goods_receipt_id']);
        $reserved = BigDecimal::zero();
        foreach ($rows as $r) {
            $reserved = $reserved->plus($r->accepted_quantity);
        }
        $posted = BigDecimal::of($line->received_quantity);

        return ['posted_quantity' => (string) $posted->toScale(3), 'outstanding_quantity' => (string) BigDecimal::max(0, BigDecimal::of($line->quantity)->minus($posted))->toScale(3), 'available_quantity' => (string) BigDecimal::max(0, BigDecimal::of($line->quantity)->minus($reserved))->toScale(3)];
    }

    public function save(User $user, array $input, ?int $id = null): GoodsReceipt
    {
        $this->authorize($user, $id ? 'can_edit' : 'can_create');
        $data = Validator::make($input, [
            'purchase_order_id' => ['required', 'integer', 'exists:purchase_orders,id'], 'store_id' => ['required', 'integer', 'exists:stores,id'],
            'receipt_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'delivery_reference' => ['required', 'string', 'max:150'], 'remarks' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.received_quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.accepted_quantity' => ['required', 'numeric', 'min:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.rejected_quantity' => ['required', 'numeric', 'min:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.actual_unit_cost' => ['required', 'numeric', 'min:0', 'max:9999999999.9999', 'decimal:0,4'],
            'items.*.batch_no' => ['nullable', 'string', 'max:100'], 'items.*.expiry_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.rejection_reason' => ['nullable', 'string', 'max:2000'], 'items.*.cost_variance_reason' => ['nullable', 'string', 'max:2000'], 'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'grn_no' => ['prohibited'], 'status' => ['prohibited'],
        ])->validate();

        return DB::transaction(function () use ($user, $data, $id) {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $number = $id ? null : $this->number((int) substr($data['receipt_date'], 0, 4));
            $po = $this->lockPo((int) $data['purchase_order_id']);
            $grn = $id ? GoodsReceipt::lockForUpdate()->findOrFail($id) : new GoodsReceipt;
            if ($id && ($grn->status !== 'draft' || $grn->purchase_order_id !== $po->id)) {
                throw new \DomainException('Only draft GRNs can be edited; the source PO cannot change.');
            }
            if ($id && $grn->receipt_date->format('Y') !== substr($data['receipt_date'], 0, 4)) {
                throw new \DomainException('The GRN numbering year cannot change.');
            }
            $this->eligiblePo($po);
            if ($data['receipt_date'] < $po->po_date->toDateString() || $data['receipt_date'] < substr($po->approved_at?->toDateTimeString() ?? $po->po_date->toDateString(), 0, 10)) {
                throw new \DomainException('Receipt date cannot precede the PO or its approval.');
            }
            $store = Store::lockForUpdate()->findOrFail($data['store_id']);
            if (! $store->is_active) {
                throw new \DomainException('Select an active receiving store.');
            }
            $sources = $po->items()->with('item')->lockForUpdate()->get()->keyBy('id');
            $acceptedByLine = [];
            $lines = [];
            $batchExpiries = [];
            $total = BigDecimal::zero();
            foreach ($data['items'] as $index => $line) {
                $source = $sources->get($line['purchase_order_item_id']);
                if (! $source || ! $source->item?->is_stock_item) {
                    throw new \DomainException('Select stock items belonging to the approved PO.');
                }
                $item = Item::lockForUpdate()->findOrFail($source->item_id);
                if (! $item->is_active) {
                    throw new \DomainException('An inactive item cannot be received.');
                }
                $received = BigDecimal::of($line['received_quantity']);
                $accepted = BigDecimal::of($line['accepted_quantity']);
                $rejected = BigDecimal::of($line['rejected_quantity']);
                if (! $received->isEqualTo($accepted->plus($rejected))) {
                    throw new \DomainException('Received quantity must equal accepted plus rejected quantity.');
                }
                if ($rejected->isGreaterThan(0) && trim($line['rejection_reason'] ?? '') === '') {
                    throw new \DomainException('A rejection reason is required for rejected quantities.');
                }
                $batch = trim($line['batch_no'] ?? '');
                $expiry = $line['expiry_date'] ?? null;
                if ($item->track_batch && $batch === '') {
                    throw new \DomainException('Batch number is required for '.$source->item_code.'.');
                }
                if ($item->track_expiry && ! $expiry) {
                    throw new \DomainException('Expiry date is required for '.$source->item_code.'.');
                }
                if ($accepted->isGreaterThan(0) && $expiry && $expiry <= $data['receipt_date']) {
                    throw new \DomainException('Expired stock cannot be accepted. Record it as rejected.');
                }
                if ($batch !== '' && $expiry) {
                    $existing = GoodsReceiptItem::where('item_id', $item->id)->where('batch_no', $batch)->whereNotNull('expiry_date')->whereHas('goodsReceipt', fn ($q) => $q->whereIn('status', ['verified', 'posted']))->whereDate('expiry_date', '!=', $expiry)->exists();
                    if ($existing) {
                        throw new \DomainException('This item batch already has a different expiry date.');
                    }
                }
                if ($batch !== '' && $expiry) {
                    $key = $item->id.'|'.$batch;
                    if (isset($batchExpiries[$key]) && $batchExpiries[$key] !== $expiry) {
                        throw new \DomainException('A batch cannot have conflicting expiry dates within one receipt.');
                    }
                    $batchExpiries[$key] = $expiry;
                }
                $agreed = $this->agreedCost($source);
                $actual = BigDecimal::of($line['actual_unit_cost']);
                if (! $actual->isEqualTo($agreed) && trim($line['cost_variance_reason'] ?? '') === '') {
                    throw new \DomainException('Explain any change from the agreed acquisition cost.');
                }
                $acceptedByLine[$source->id] = ($acceptedByLine[$source->id] ?? BigDecimal::zero())->plus($accepted);
                $value = $actual->multipliedBy($accepted)->toScale(2, RoundingMode::HALF_UP);
                $total = $total->plus($value);
                $lines[] = [...$line, 'line_number' => $index + 1, 'item_id' => $item->id, 'item_code' => $source->item_code, 'item_name' => $source->item_name, 'unit' => $source->unit, 'track_batch' => $item->track_batch, 'track_expiry' => $item->track_expiry, 'ordered_quantity' => $source->quantity, 'agreed_unit_cost' => $agreed, 'actual_unit_cost' => (string) $actual->toScale(4), 'accepted_value' => (string) $value, 'batch_no' => $batch ?: null, 'expiry_date' => $expiry];
            }
            foreach ($acceptedByLine as $lineId => $qty) {
                if ($qty->isGreaterThan($this->allocation($lineId, $id)['available_quantity'])) {
                    throw new \DomainException('Accepted quantity exceeds the PO allocation, including other draft or verified receipts.');
                }
            }
            if ($total->isGreaterThan('9999999999999999.99')) {
                throw new \DomainException('Receipt value exceeds supported accounting precision.');
            }
            $before = $id ? $grn->load('items')->toArray() : null;
            $grn->fill(collect($data)->except('items')->all());
            if (! $id) {
                $grn->fill(['grn_no' => $number, 'status' => 'draft', 'supplier_id' => $po->supplier_id, 'po_no' => $po->po_no, 'supplier_code' => $po->supplier_code, 'supplier_name' => $po->supplier_name, 'department_name' => $po->department_name, 'currency_code' => $po->currency_code, 'created_by' => $user->id, 'received_by_name' => $user->name]);
            }
            if (! $id || $grn->isDirty('store_id')) {
                $grn->store_code = $store->store_code;
                $grn->store_name = $store->name;
            }
            $grn->accepted_value = (string) $total->toScale(2);
            $grn->updated_by = $user->id;
            $grn->save();
            $grn->items()->delete();
            foreach ($lines as $line) {
                $grn->items()->create($line);
            }
            $this->audit($user, $grn, 'grn_saved', $before, $grn->fresh('items')->toArray());

            return $grn;
        }, 5);
    }

    public function decide(User $user, int $id, string $action, array $input): GoodsReceipt
    {
        $ability = ['verify' => 'can_verify', 'return' => 'can_verify', 'post' => 'can_post', 'cancel' => 'can_edit', 'reverse' => 'can_reverse'][$action] ?? null;
        if (! $ability) {
            throw new \DomainException('Unsupported goods receipt action.');
        }$this->authorize($user, $ability);
        $data = Validator::make($input, ['reason' => ['nullable', 'string', 'max:5000'], 'reversal_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']])->validate();
        $reason = trim($data['reason'] ?? '');

        return DB::transaction(function () use ($user, $id, $action, $data, $reason) {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $hint = GoodsReceipt::findOrFail($id);
            $po = $this->lockPo($hint->purchase_order_id);
            $store = Store::lockForUpdate()->findOrFail($hint->store_id);
            $grn = GoodsReceipt::lockForUpdate()->findOrFail($id);
            $before = $grn->toArray();
            if (($action === 'post' && $grn->status === 'posted') || ($action === 'reverse' && $grn->status === 'reversed')) {
                return $grn;
            }
            if ($action === 'verify') {
                if ($grn->status !== 'draft') {
                    throw new \DomainException('Only drafts can be verified.');
                }$this->eligiblePo($po);
                $this->checkReceipt($grn, $store);
                $grn->fill(['status' => 'verified', 'verified_by' => $user->id, 'verified_by_name' => $user->name, 'verified_at' => now(), 'verification_remarks' => $reason]);
            } elseif ($action === 'return') {
                if ($grn->status !== 'verified' || $reason === '') {
                    throw new \DomainException('A verified, unposted GRN and correction reason are required.');
                }
                $grn->fill(['status' => 'draft', 'verified_by' => null, 'verified_by_name' => null, 'verified_at' => null, 'verification_remarks' => null]);
            } elseif ($action === 'cancel') {
                if ($grn->status !== 'draft' || $reason === '') {
                    throw new \DomainException('Only draft GRNs may be cancelled, with a reason.');
                }$grn->fill(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            } elseif ($action === 'post') {
                if ($grn->status !== 'verified') {
                    throw new \DomainException('Verify the GRN before posting.');
                }$this->eligiblePo($po);
                $this->checkReceipt($grn, $store);
                $inventory = app(StoreManagementService::class)->resolveInventoryAccount($store);
                $grni = $this->grniAccount();
                $journal = app(JournalWorkflowService::class)->postGoodsReceipt($grn, $inventory->id, $grni->id, $user->id);
                $grn->fill(['status' => 'posted', 'posted_by' => $user->id, 'posted_by_name' => $user->name, 'posted_at' => now(), 'journal_entry_id' => $journal?->id, 'inventory_account_id' => $inventory->id, 'grni_account_id' => $grni->id]);
            } elseif ($action === 'reverse') {
                if (\Illuminate\Support\Facades\Schema::hasTable('supplier_invoice_items') && \App\Models\SupplierInvoiceItem::whereHas('receiptItem', fn($q)=>$q->where('goods_receipt_id',$grn->id))->whereHas('invoice',fn($q)=>$q->whereIn('status',['draft','verified','posted']))->exists()) {
                    throw new \DomainException('Cancel or reverse linked Supplier Invoices before reversing this Goods Receipt.');
                }
                if ($grn->status !== 'posted' || $reason === '' || empty($data['reversal_date'])) {
                    throw new \DomainException('A posted GRN, reversal date and correction reason are required.');
                }
                if ($data['reversal_date'] < $grn->receipt_date->toDateString()) {
                    throw new \DomainException('Reversal cannot precede the original receipt.');
                }
                $journal = app(JournalWorkflowService::class)->reverseGoodsReceipt($grn, $data['reversal_date'], $user->id);
                $grn->fill(['status' => 'reversed', 'reversed_by' => $user->id, 'reversed_by_name' => $user->name, 'reversed_at' => now(), 'reversal_date' => $data['reversal_date'], 'reversal_reason' => $reason, 'reversal_journal_entry_id' => $journal?->id]);
            }
            $grn->updated_by = $user->id;
            $grn->save();
            if (in_array($action, ['post', 'reverse'], true)) {
                if (\Illuminate\Support\Facades\Schema::hasTable('inventory_movements')) {
                    $ledger=app(InventoryLedgerService::class);
                    if ($action==='post') { $ledger->receipt($grn); } else { $ledger->reverse($grn); }
                }
                $this->updatePo($po);
            }
            $this->audit($user, $grn, 'grn_'.$action, $before, [...$grn->toArray(), 'decision_reason' => $reason]);

            return $grn;
        }, 5);
    }

    private function checkReceipt(GoodsReceipt $grn, Store $store): void
    {
        if (! $store->is_active) {
            throw new \DomainException('The receiving store is inactive.');
        }
        $quantities = [];
        foreach ($grn->items()->with('item')->get() as $line) {
            $item = $line->item;
            if (! $item || ! $item->is_stock_item || ! $item->is_active) {
                throw new \DomainException('Only active stock items can be posted.');
            }
            if (($item->track_batch || $line->track_batch) && ! $line->batch_no) {
                throw new \DomainException('A required batch number is missing. Return the GRN to draft for correction.');
            }
            if (($item->track_expiry || $line->track_expiry) && ! $line->expiry_date) {
                throw new \DomainException('A required expiry date is missing.');
            }
            if (BigDecimal::of($line->accepted_quantity)->isGreaterThan(0) && $line->expiry_date && $line->expiry_date->toDateString() <= now('Africa/Mogadishu')->toDateString()) {
                throw new \DomainException('Expired stock cannot be posted as accepted.');
            }
            if ($line->batch_no && $line->expiry_date && GoodsReceiptItem::where('item_id', $line->item_id)->where('batch_no', $line->batch_no)->whereDate('expiry_date', '!=', $line->expiry_date->toDateString())->whereHas('goodsReceipt', fn ($q) => $q->whereIn('status', ['verified', 'posted']))->exists()) {
                throw new \DomainException('This item batch has a conflicting expiry date on another verified or posted receipt.');
            }
            $quantities[$line->purchase_order_item_id] = ($quantities[$line->purchase_order_item_id] ?? BigDecimal::zero())->plus($line->accepted_quantity);
        }
        if (! $quantities) {
            throw new \DomainException('Receipt items are required.');
        }
        foreach ($quantities as $id => $quantity) {
            if ($quantity->isGreaterThan($this->allocation($id, $grn->id)['available_quantity'])) {
                throw new \DomainException('Accepted quantity exceeds the remaining PO allocation.');
            }
        }
    }

    public function grniAccount(): Account
    {
        $mappings = AccountingSetting::mapping('procurement', 'grni_account')->where('service_area', 'general')->active()->lockForUpdate()->get();
        if ($mappings->count() !== 1 || ! $mappings[0]->is_default) {
            throw new \DomainException('Configure exactly one active default GRNI account in Accounting Settings.');
        }
        $account = Account::postable()->where('normal_balance', 'credit')->where('is_contra', false)->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->find($mappings[0]->account_id);
        if (! $account) {
            throw new \DomainException('The GRNI mapping must use an active, postable liability account.');
        }

        return $account;
    }

    public function agreedCost(PurchaseOrderItem $line): string
    {
        return (string) BigDecimal::of($line->line_total)->dividedBy($line->quantity, 4, RoundingMode::HALF_UP);
    }

    private function eligiblePo(PurchaseOrder $po): void
    {
        if (! in_array($po->status, ['approved', 'partially_received'], true)) {
            throw new \DomainException('Choose an approved or partially received PO.');
        }
        if ($po->currency_code !== 'USD') {
            throw new \DomainException('GRN accounting currently supports USD only. No exchange rate is assumed.');
        }
    }

    private function lockPo(int $id): PurchaseOrder
    {
        $hint = PurchaseOrder::findOrFail($id);
        PurchaseRequest::whereKey($hint->purchase_request_id)->lockForUpdate()->firstOrFail();
        Rfq::whereKey($hint->rfq_id)->lockForUpdate()->firstOrFail();
        SupplierQuotation::whereKey($hint->supplier_quotation_id)->lockForUpdate()->firstOrFail();

        return PurchaseOrder::lockForUpdate()->findOrFail($id);
    }

    private function updatePo(PurchaseOrder $po): void
    {
        $complete = true;
        $any = false;
        foreach ($po->items()->lockForUpdate()->get() as $line) {
            $received = BigDecimal::zero();
            foreach (GoodsReceiptItem::where('purchase_order_item_id', $line->id)->whereHas('goodsReceipt', fn ($q) => $q->where('status', 'posted'))->get(['accepted_quantity']) as $r) {
                $received = $received->plus($r->accepted_quantity);
            }
            if ($received->isGreaterThan($line->quantity)) {
                throw new \DomainException('Posted receipts exceed the PO quantity.');
            }
            // This controlled boundary only updates receiving progress; commercial PO lines remain immutable.
            DB::table('purchase_order_items')->where('id', $line->id)->update(['received_quantity' => (string) $received->toScale(3), 'updated_at' => now()]);
            $any = $any || $received->isGreaterThan(0);
            $complete = $complete && $received->isEqualTo($line->quantity);
        }
        $po->status = $complete ? 'received' : ($any ? 'partially_received' : 'approved');
        $po->save();
    }

    private function number(int $year): string
    {
        $last = GoodsReceipt::where('grn_no', 'like', 'GRN-'.$year.'%')->orderByDesc('grn_no')->lockForUpdate()->value('grn_no');
        if ($last && ! preg_match('/^GRN-'.$year.'(\d{6})$/', $last, $m)) {
            throw new \DomainException('Incompatible annual GRN numbering.');
        }$next = $last ? (int) $m[1] + 1 : 1;
        if ($next > 999999) {
            throw new \DomainException('Annual GRN numbering exhausted.');
        }

        return sprintf('GRN-%04d%06d', $year, $next);
    }

    private function audit(User $user, GoodsReceipt $grn, string $action, ?array $before, array $after): void
    {
        AccountingAuditLog::create(['module' => 'procurement', 'action' => $action, 'record_type' => GoodsReceipt::class, 'record_id' => $grn->id, 'user_id' => $user->id, 'before_data' => $before, 'after_data' => $after]);
    }
}
