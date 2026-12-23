<?php

namespace App\Services\Procurement;

use App\Models\{AccountingAuditLog, AccountingSetting, InventoryBatch, InventoryMovement, Menu, Store, StoreTransfer, User};
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;

class StoreTransferWorkflowService
{
    public const ROUTE = 'procurement.store-transfers.index';

    public function authorize(User $user, string $ability): void
    {
        if (! app(PermissionService::class)->can($user, self::ROUTE, $ability)) {
            throw new AuthorizationException('Store Transfer permission is required.');
        }
    }

    public function available(int $storeId)
    {
        $ledger = app(InventoryLedgerService::class);
        $ledger->assertReady();
        return $ledger->balancesQuery()->where('m.store_id', $storeId)->where('s.is_active', true)->where('i.is_active', true)->where('i.is_stock_item', true)
            ->where(fn ($q) => $q->whereNull('b.expiry_date')->orWhere('b.expiry_date', '>', now('Africa/Mogadishu')->toDateString()))
            ->havingRaw('SUM(m.quantity) > 0')->get()->map(function ($b) {
                $b->unit_cost = (string) BigDecimal::of($b->total_inventory_value)->dividedBy($b->on_hand_quantity, 4, RoundingMode::HALF_UP);
                return $b;
            });
    }

    public function save(User $user, array $input, ?int $id = null): StoreTransfer
    {
        $this->authorize($user, $id ? 'can_edit' : 'can_create');
        $data = Validator::make($input, [
            'source_store_id' => ['required', 'integer', 'exists:stores,id'],
            'destination_store_id' => ['required', 'integer', 'exists:stores,id', 'different:source_store_id'],
            'transfer_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.inventory_batch_id' => ['required', 'integer', 'distinct', 'exists:inventory_batches,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'],
            'status' => ['prohibited'], 'transfer_no' => ['prohibited'],
        ])->validate();
        return DB::transaction(function () use ($user, $data, $id) {
            $this->lock();
            $t = $id ? StoreTransfer::lockForUpdate()->findOrFail($id) : new StoreTransfer;
            if ($id && ($t->status !== 'draft' || $t->transfer_date->format('Y') !== substr($data['transfer_date'], 0, 4))) {
                throw new \DomainException('Only drafts can be edited; the numbering year cannot change.');
            }
            $stores = $this->stores($data['source_store_id'], $data['destination_store_id']);
            $before = $id ? $t->load('items')->toArray() : null;
            $t->fill(collect($data)->except('items')->all());
            $t->source_store_name = $stores[$t->source_store_id]->name;
            $t->destination_store_name = $stores[$t->destination_store_id]->name;
            if (! $id) {
                $prefix = 'TRF-'.substr($data['transfer_date'], 0, 4);
                $last = StoreTransfer::where('transfer_no', 'like', $prefix.'%')->orderByDesc('transfer_no')->value('transfer_no');
                $number = $last ? (int) substr($last, strlen($prefix)) + 1 : 1;
                if ($number > 999999) { throw new \DomainException('Annual transfer number capacity reached.'); }
                $t->fill(['transfer_no' => $prefix.sprintf('%06d', $number), 'status' => 'draft', 'created_by' => $user->id, 'created_by_name' => $user->name]);
            }
            $t->fill(['updated_by' => $user->id, 'updated_by_name' => $user->name]);
            $lines = $this->valueLines($t, $data['items']);
            $t->total_value = (string) array_reduce($lines, fn ($sum, $line) => $sum->plus($line['total_value']), BigDecimal::zero())->toScale(2);
            if (BigDecimal::of($t->total_value)->isGreaterThan('9999999999999999.99')) { throw new \DomainException('Transfer value exceeds supported accounting precision.'); }
            $t->save();
            $t->items()->delete();
            $t->items()->createMany($lines);
            $this->audit($user, $t, 'saved', $before);
            return $t->fresh('items');
        }, 5);
    }

    public function decide(User $user, int $id, string $action, array $input): StoreTransfer
    {
        $ability = ['submit' => 'can_edit', 'approve' => 'can_approve', 'dispatch' => 'can_post', 'receive' => 'can_post', 'cancel' => 'can_edit'][$action] ?? null;
        if (! $ability) { throw new \DomainException('Unsupported transfer action.'); }
        $this->authorize($user, $ability);
        $data = Validator::make($input, ['date' => [Rule::requiredIf(in_array($action, ['dispatch', 'receive'])), 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'reason' => [Rule::requiredIf($action === 'cancel'), 'nullable', 'string', 'max:5000']])->validate();
        return DB::transaction(function () use ($user, $id, $action, $data) {
            $this->lock();
            $t = StoreTransfer::lockForUpdate()->findOrFail($id);
            // Retries return the original posting, including after the next stage completes.
            if (($action === 'dispatch' && $t->dispatched_at) || ($action === 'receive' && $t->received_at)) { return $t; }
            $expected = ['submit' => 'draft', 'approve' => 'submitted', 'dispatch' => 'approved', 'receive' => 'dispatched', 'cancel' => 'draft'][$action];
            if ($t->status !== $expected) { throw new \DomainException('This action is not available for a '.$t->status.' transfer.'); }
            $before = $t->toArray();
            $this->stores($t->source_store_id, $t->destination_store_id);
            $stages = ['submit' => ['submitted', 'submitted'], 'approve' => ['approved', 'approved'], 'dispatch' => ['dispatched', 'dispatched'], 'receive' => ['received', 'received'], 'cancel' => ['cancelled', 'cancelled']];
            [$status, $stage] = $stages[$action];
            $t->fill(['status' => $status, $stage.'_by' => $user->id, $stage.'_by_name' => $user->name, $stage.'_at' => now(), 'updated_by' => $user->id, 'updated_by_name' => $user->name]);
            if ($action === 'cancel') {
                if (trim($data['reason']) === '') { throw new \DomainException('Enter a cancellation reason.'); }
                $t->cancellation_reason = trim($data['reason']);
            } elseif ($action === 'receive') {
                $date = $data['date'];
                if ($date < $t->dispatch_date->toDateString()) { throw new \DomainException('Receipt cannot precede dispatch.'); }
                $t->receipt_date = $date;
                // Use the account snapshots captured at dispatch, even if mappings changed in transit.
                $journal = app(JournalWorkflowService::class)->postStoreTransfer($t, $date, true, $user->id);
                $t->receipt_journal_entry_id = $journal?->id;
                $this->movements($t, true, $user);
            } else {
                $lines = $this->valueLines($t, $t->items->map(fn ($l) => ['inventory_batch_id' => $l->inventory_batch_id, 'quantity' => $l->quantity])->all(), $action === 'dispatch' ? $data['date'] : null);
                if ($action === 'dispatch') {
                    if ($data['date'] < $t->transfer_date->toDateString() || $data['date'] < $t->approved_at->toDateString()) { throw new \DomainException('Dispatch cannot precede the transfer or its approval.'); }
                    foreach ($lines as $line) { $t->items()->where('inventory_batch_id', $line['inventory_batch_id'])->update($line); }
                    $t->unsetRelation('items');
                    $t->total_value = (string) array_reduce($lines, fn ($sum, $l) => $sum->plus($l['total_value']), BigDecimal::zero())->toScale(2);
                    $t->source_account_id = app(StoreManagementService::class)->resolveInventoryAccount($t->source_store_id)->id;
                    $t->destination_account_id = app(StoreManagementService::class)->resolveInventoryAccount($t->destination_store_id)->id;
                    if ($t->source_account_id !== $t->destination_account_id && BigDecimal::of($t->total_value)->isGreaterThan(0)) {
                        $m = AccountingSetting::mapping('procurement', 'inventory_in_transit_account')->where('service_area', 'general')->active()->lockForUpdate()->get();
                        if ($m->count() !== 1 || ! $m[0]->is_default) { throw new \DomainException('Configure one active default Inventory in Transit mapping in Accounting Settings.'); }
                        $a = app(StoreManagementService::class)->eligibleAccounts()->find($m[0]->account_id);
                        if (! $a || in_array($a->id, [$t->source_account_id, $t->destination_account_id])) { throw new \DomainException('Inventory in Transit must be a separate postable inventory asset.'); }
                        $t->transit_account_id = $a->id;
                    }
                    $t->dispatch_date = $data['date'];
                    $journal = app(JournalWorkflowService::class)->postStoreTransfer($t, $data['date'], false, $user->id);
                    $t->dispatch_journal_entry_id = $journal?->id;
                    $this->movements($t, false, $user);
                }
            }
            $t->save();
            $this->audit($user, $t, $action, $before);
            return $t->fresh('items');
        }, 5);
    }

    private function valueLines(StoreTransfer $t, array $input, ?string $postingDate = null): array
    {
        if (! $input) { throw new \DomainException('Transfer items are required.'); }
        $ledger = app(InventoryLedgerService::class);
        $ledger->assertReady();
        $lines = [];
        $seen = [];
        foreach ($input as $line) {
            $b = InventoryBatch::with('item')->lockForUpdate()->findOrFail($line['inventory_batch_id']);
            if (isset($seen[$b->id])) { throw new \DomainException('Combine quantities for the same batch in one line.'); }
            $seen[$b->id] = true;
            if ($b->store_id !== (int) $t->source_store_id || ! $b->item->is_active || ! $b->item->is_stock_item) { throw new \DomainException('Select an active stock item and batch in the source store.'); }
            if ($b->expiry_date && $b->expiry_date->toDateString() <= max($postingDate ?? $t->transfer_date->toDateString(), now('Africa/Mogadishu')->toDateString())) { throw new \DomainException('Expired stock cannot be dispatched.'); }
            if ($postingDate && $b->movements()->whereDate('movement_date', '>', $postingDate)->exists()) { throw new \DomainException('Dispatch date cannot precede existing batch movements.'); }
            $balance = $b->movements()->selectRaw('COALESCE(SUM(quantity),0) AS qty, COALESCE(SUM(total_value),0) AS value')->first();
            $qty = BigDecimal::of($line['quantity']);
            if (! $qty->isGreaterThan(0) || $qty->isGreaterThan($balance->qty) || BigDecimal::of($balance->value)->isLessThan(0)) { throw new \DomainException('Insufficient source stock for '.$b->item->name.'.'); }
            // Batch valuation follows the existing aggregate ledger: weighted actual acquisition value.
            // Taking the entire balance carries the exact remaining cents, with no stranded value.
            $value = $qty->isEqualTo($balance->qty) ? BigDecimal::of($balance->value) : BigDecimal::of($balance->value)->multipliedBy($qty)->dividedBy($balance->qty, 2, RoundingMode::HALF_UP);
            $lines[] = ['inventory_batch_id' => $b->id, 'item_id' => $b->item_id, 'item_code' => $b->item->item_code, 'item_name' => $b->item->name, 'unit' => $b->item->unit, 'batch_no' => $b->batch_no, 'expiry_date' => $b->expiry_date?->toDateString(), 'quantity' => (string) $qty->toScale(3), 'unit_cost' => (string) BigDecimal::of($balance->value)->dividedBy($balance->qty, 4, RoundingMode::HALF_UP), 'total_value' => (string) $value->toScale(2)];
            $currencies = $b->movements()->distinct()->pluck('currency_code');
            if ($currencies->count() !== 1 || $currencies[0] !== 'USD') { throw new \DomainException('Only USD inventory can be transferred.'); }
        }
        return $lines;
    }

    private function movements(StoreTransfer $t, bool $receipt, User $user): void
    {
        foreach ($t->items as $line) {
            $store = $receipt ? $t->destination_store_id : $t->source_store_id;
            $batch = $receipt ? InventoryBatch::firstOrCreate(['identity_key' => hash('sha256', json_encode([$store, $line->item_id, $line->batch_no, $line->expiry_date?->toDateString()]))], ['store_id' => $store, 'item_id' => $line->item_id, 'batch_no' => $line->batch_no, 'expiry_date' => $line->expiry_date?->toDateString()]) : $line->batch;
            InventoryMovement::create(['inventory_batch_id' => $batch->id, 'store_id' => $store, 'item_id' => $line->item_id, 'item_code' => $line->item_code, 'item_name' => $line->item_name, 'unit' => $line->unit,
                'movement_type' => $receipt ? 'store_transfer_in' : 'store_transfer_out', 'movement_date' => ($receipt ? $t->receipt_date : $t->dispatch_date)->toDateString(), 'quantity' => (string) ($receipt ? BigDecimal::of($line->quantity) : BigDecimal::of($line->quantity)->negated()),
                'unit_acquisition_cost' => $line->unit_cost, 'total_value' => (string) ($receipt ? BigDecimal::of($line->total_value) : BigDecimal::of($line->total_value)->negated()), 'currency_code' => $t->currency_code, 'source_type' => 'store_transfer', 'source_id' => $t->id, 'source_line_id' => $line->id,
                'reference_no' => $t->transfer_no, 'journal_entry_id' => $receipt ? $t->receipt_journal_entry_id : $t->dispatch_journal_entry_id, 'posted_by' => $user->id, 'posted_at' => now(), 'created_at' => now()]);
        }
    }

    private function stores(int $source, int $destination)
    {
        if ($source === $destination) { throw new \DomainException('Source and destination must differ.'); }
        $stores = Store::whereIn('id', [$source, $destination])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($stores->count() !== 2 || $stores->contains(fn ($s) => ! $s->is_active)) { throw new \DomainException('Select two active stores.'); }
        return $stores;
    }

    private function lock(): void { Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail(); }

    private function audit(User $user, StoreTransfer $t, string $action, ?array $before): void
    {
        AccountingAuditLog::create(['module' => 'procurement', 'action' => 'store_transfer_'.$action, 'record_type' => StoreTransfer::class, 'record_id' => $t->id, 'user_id' => $user->id, 'before_data' => $before, 'after_data' => $t->fresh('items')->toArray()]);
    }
}
