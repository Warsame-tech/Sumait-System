<?php

namespace App\Services\Pharmacy;

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingSetting;
use App\Models\ClinicalOrder;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Patient;
use App\Models\PharmacySale;
use App\Models\Store;
use App\Models\User;
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use App\Services\Procurement\InventoryAccess;
use App\Services\Procurement\InventoryLedgerService;
use Brick\Math\BigDecimal as D;
use Brick\Math\RoundingMode as R;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class Dispensing
{
    public const PERMISSION = 'pharmacy.sales.index';

    public function authorize(User $user, string $ability = 'can_view'): void
    {
        abort_unless(app(PermissionService::class)->can($user, self::PERMISSION, $ability), 403);
    }

    public function stores(User $user)
    {
        return app(InventoryAccess::class)->stores($user)->active()->where('store_type', 'pharmacy');
    }

    private function lockStore(User $user, int $id): Store
    {
        return $this->stores($user)->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    public function receipts()
    {
        return $this->receiptQuery()->with('account')->orderByDesc('is_default')->orderBy('id')->get();
    }

    private function receiptQuery()
    {
        return AccountingSetting::active()->mapping('receipts', 'receipt_account')->where('service_area', 'pharmacy')
            ->whereHas('account', fn ($q) => $q->postable()->where('normal_balance', 'debit')->where('is_contra', false)
                ->whereHas('accountType', fn ($type) => $type->where('category', 'asset')->where('is_active', true)));
    }

    public function accountingIssues(int $storeId): array
    {
        $issues = [];
        $ids = [];
        foreach (['revenue' => ['Pharmacy Revenue', 'revenue', 'credit'], 'inventory' => ['Pharmacy Inventory', 'asset', 'debit'], 'cogs' => ['Pharmacy Cost of Goods Sold', 'expense', 'debit']] as $key => [$label, $category, $balance]) {
            $mappings = AccountingSetting::active()->mapping('pharmacy', $key.'_account')->where('service_area', 'general')->get();
            $account = $mappings->count() === 1 ? Account::postable()->whereKey($mappings[0]->account_id)
                ->where('normal_balance', $balance)->where('is_contra', false)
                ->whereHas('accountType', fn ($q) => $q->where('category', $category)->where('is_active', true))->first() : null;
            if (! $account) {
                $issues[] = 'Configure one active '.$label.' account in Accounting Settings.';
            } else {
                $ids[$key] = $account->id;
            }
        }
        $store = Store::find($storeId);
        $storeMappings = $store ? AccountingSetting::active()->mapping('store', $store->store_code)->where('service_area', 'general')->get() : collect();
        if ($storeMappings->count() !== 1 || (isset($ids['inventory']) && (int) $storeMappings[0]->account_id !== $ids['inventory'])) {
            $issues[] = 'The selected store inventory account must match Pharmacy Inventory.';
        }
        if ($this->receipts()->isEmpty()) {
            $issues[] = 'Configure an active Receipt Account for service area Pharmacy in Accounting Settings.';
        }

        return $issues;
    }

    public function mapping(string $key, string $category, string $group = 'pharmacy'): int
    {
        $rows = AccountingSetting::active()->mapping($group, $key)->where('service_area', AccountingSetting::discountServiceArea($group, $key) ?? 'general')->lockForUpdate()->get();
        abort_unless($rows->count() === 1, 422, 'Configure exactly one posting account: '.$group.' / '.$key.'.');
        $account = Account::postable()->whereKey($rows[0]->account_id)->whereHas('accountType', fn ($q) => $q->where('category', $category)->where('is_active', true))->first();
        abort_unless($account, 422, 'Invalid posting account: '.$key.'.');

        return $account->id;
    }

    private function payment(int $id): void
    {
        abort_unless($this->receiptQuery()->where('account_id', $id)->lockForUpdate()->first(), 422, 'Select a configured active Pharmacy receipt account.');
        abort_unless(Account::postable()->whereKey($id)->where('normal_balance', 'debit')->where('is_contra', false)->whereHas('accountType', fn ($q) => $q->where('category', 'asset')->where('is_active', true))->lockForUpdate()->first(), 422, 'Invalid receipt asset account.');
    }

    public function cancel(User $user, PharmacySale $hint): void
    {
        $this->authorize($user, 'can_edit');
        DB::transaction(function () use ($user, $hint) {
            $this->lockStore($user, $hint->store_id);
            $sale = PharmacySale::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            abort_unless($sale->status === 'draft', 422, 'Only drafts may be cancelled.');
            $sale->update(['status' => 'cancelled']);
            $this->audit($user, $sale, 'draft_cancelled');
        });
    }

    public function totals(PharmacySale $sale): array
    {
        $returned = DB::table('pharmacy_returns')->where('pharmacy_sale_id', $sale->id)->sum('refund_amount');
        $collected = DB::table('pharmacy_payments')->where('pharmacy_sale_id', $sale->id)->sum('amount');
        $credit = D::of($sale->outstanding_amount)->minus($collected);
        $due = D::max(0, $credit->minus($returned));

        return ['returned' => (string) D::of($returned)->toScale(2), 'collected' => (string) D::of($collected)->toScale(2), 'due' => (string) $due->toScale(2)];
    }

    public function fulfillment(ClinicalOrder $order): array
    {
        $confirmed = DB::table('pharmacy_fulfillments')->where('clinical_order_id', $order->id)->first();
        $requested = $order->details['quantity'] ?? null;
        $validRequested = is_scalar($requested) && ! is_bool($requested) && preg_match('/^\d+(?:\.\d{1,3})?$/D', (string) $requested)
            && D::of((string) $requested)->isGreaterThan(0) && D::of((string) $requested)->isLessThanOrEqualTo('99999999');
        // Keep historical totals; new requests use the doctor's quantity without an extra confirmation step.
        $physical = $confirmed?->physical_quantity ?? ($validRequested ? (string) D::of((string) $requested)->toScale(3) : null);
        $dispensed = DB::table('pharmacy_sale_items as i')->join('pharmacy_sales as s', 's.id', '=', 'i.pharmacy_sale_id')->where('i.clinical_order_id', $order->id)->where('s.status', 'finalized')->sum('i.quantity');
        $remaining = $physical === null ? null : (string) D::max(0, D::of($physical)->minus($dispensed))->toScale(3);

        return ['physical_quantity' => $physical, 'dispensed' => (string) D::of($dispensed)->toScale(3), 'remaining' => $remaining,
            'fulfillment_status' => $order->status === 'cancelled' ? 'Cancelled' : (D::of($dispensed)->isZero() ? 'Pending' : ($remaining === '0.000' ? 'Fully Dispensed' : 'Partially Dispensed'))];
    }

    public function save(User $user, array $input, ?PharmacySale $existing = null): PharmacySale
    {
        $this->authorize($user, $existing ? 'can_edit' : 'can_create');
        $d = Validator::make($input, [
            'request_key' => 'required|uuid', 'source' => 'required|in:prescription,walk_in', 'store_id' => 'required|integer',
            'consultation_id' => 'nullable|integer', 'patient_id' => 'nullable|integer|exists:patients,id',
            'customer_name' => 'nullable|string|max:200', 'customer_phone' => 'nullable|string|max:40',
            'payment_account_id' => 'nullable|integer', 'paid_amount' => 'required|numeric|min:0|max:9999999999|decimal:0,2',
            'discount_reason' => 'nullable|string|max:500', 'items' => 'required|array|min:1|max:100',
            'items.*.item_id' => 'required|integer|distinct', 'items.*.order_id' => 'nullable|integer|distinct',
            'items.*.quantity' => 'required|numeric|gt:0|max:99999999|decimal:0,3',
            'items.*.discount' => 'required|numeric|min:0|max:9999999999|decimal:0,2',
            'items.*.preferred_batch_id' => 'nullable|integer', 'items.*.override_reason' => 'nullable|string|max:1000',
        ])->validate();

        return DB::transaction(function () use ($user, $d, $existing) {
            $this->lockStore($user, (int) $d['store_id']);
            $sale = $existing ? PharmacySale::whereKey($existing->id)->lockForUpdate()->firstOrFail() : PharmacySale::where('request_key', $d['request_key'])->lockForUpdate()->first();
            if ($sale && ! $existing) {
                abort_unless($sale->created_by === $user->id, 409);

                return $sale;
            }
            if ($sale) {
                abort_unless($sale->status === 'draft', 422, 'Only draft sales may be edited.');
            }
            if (D::of($d['paid_amount'])->isGreaterThan(0)) {
                $this->payment((int) ($d['payment_account_id'] ?? 0));
            }
            $patient = $d['patient_id'] ?? null;
            $consultation = null;
            $encounterContextSet = false;
            $admissionContextId = null;
            $lines = [];
            foreach ($d['items'] as $row) {
                $item = Item::selectable()->where('item_type', 'medicine')->where('is_stock_item', true)->whereKey($row['item_id'])->firstOrFail();
                $order = null;
                if ($d['source'] === 'prescription') {
                    $order = ClinicalOrder::whereKey($row['order_id'] ?? 0)->where('kind', 'prescription')->lockForUpdate()->firstOrFail();
                    if ($encounterContextSet) abort_unless($admissionContextId === $order->inpatient_admission_id, 422, 'Keep outpatient and separate inpatient admission prescriptions in separate sales.');
                    $admissionContextId = $order->inpatient_admission_id;
                    $encounterContextSet = true;
                    abort_unless($order->status !== 'cancelled' && (string) $order->selection_key === (string) $item->id, 422, 'Prescription medicine no longer matches.');
                    $consultation ??= $order->consultation_id;
                    $patient ??= $order->patient_id;
                    abort_unless($consultation === $order->consultation_id && $patient === $order->patient_id && (int) ($order->details['store_id'] ?? 0) === (int) $d['store_id'], 422, 'Use requests from one patient, consultation and destination store.');
                    $fulfillment = $this->fulfillment($order);
                    abort_unless($fulfillment['physical_quantity'] !== null, 422, 'The prescription has no valid requested quantity. Ask the doctor to correct this request.');
                    if (! DB::table('pharmacy_fulfillments')->where('clinical_order_id', $order->id)->exists()) {
                        DB::table('pharmacy_fulfillments')->insert(['clinical_order_id' => $order->id, 'physical_quantity' => $fulfillment['physical_quantity'], 'confirmation_reason' => 'Doctor-requested quantity used automatically by Pharmacy; original quantity basis: '.($order->details['quantity_basis'] ?? 'unspecified'), 'confirmed_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
                    }
                    abort_if(D::of($row['quantity'])->isGreaterThan($fulfillment['remaining']), 422, 'Dispense quantity exceeds remaining physical units.');
                } else {
                    abort_if((bool) $item->requires_prescription, 422, 'This medicine requires a doctor prescription; open Doctor Prescription instead.');
                }
                $lines[] = ['item_id' => $item->id, 'clinical_order_id' => $order?->id, 'item_name' => $item->name, 'unit' => $item->unit, 'quantity' => $row['quantity'], 'discount_amount' => $row['discount'], 'prescription_snapshot' => $order?->details, 'preferred_batch_id' => $row['preferred_batch_id'] ?? null, 'override_reason' => $row['override_reason'] ?? null];
            }
            if ($patient) {
                abort_unless(Patient::whereKey($patient)->where('is_active', true)->exists(), 422, 'Patient is inactive.');
            }
            $header = ['source' => $d['source'], 'store_id' => $d['store_id'], 'patient_id' => $patient, 'consultation_id' => $consultation, 'customer_name' => $d['source'] === 'walk_in' ? ($d['customer_name'] ?? null) : null, 'customer_phone' => $d['source'] === 'walk_in' ? ($d['customer_phone'] ?? null) : null, 'paid_amount' => $d['paid_amount'], 'payment_account_id' => $d['payment_account_id'] ?? null, 'discount_reason' => $d['discount_reason'] ?? null];
            if (! $sale) {
                $sale = PharmacySale::create([...$header, 'sale_date' => today(), 'request_key' => $d['request_key'], 'created_by' => $user->id]);
            } else {
                $sale->update($header);
                $sale->items()->delete();
            }
            $sale->items()->createMany($lines);
            $gross = D::zero();
            $discount = D::zero();
            foreach ($sale->items as $line) {
                $item = Item::findOrFail($line->item_id);
                abort_unless($item->selling_price !== null && D::of($item->selling_price)->isGreaterThan(0), 422, 'No selling price configured for '.$item->name.'.');
                $lineGross = D::of($line->quantity)->multipliedBy($item->selling_price)->toScale(2, R::HALF_UP);
                abort_unless($lineGross->isGreaterThan(0), 422, 'Billable medicine must have a positive rounded selling amount.');
                $disc = D::of($line->discount_amount);
                abort_if($disc->isGreaterThanOrEqualTo($lineGross) && ! $disc->isZero(), 422, 'Discount must be smaller than gross.');
                $line->update(['unit_selling_price' => $item->selling_price, 'gross_amount' => (string) $lineGross, 'net_amount' => (string) $lineGross->minus($disc)]);
                $gross = $gross->plus($lineGross);
                $discount = $discount->plus($disc);
            }
            abort_if($gross->isGreaterThan('9999999999.99'), 422, 'Pharmacy sale exceeds the supported amount.');
            if (! $discount->isZero()) {
                $this->authorize($user, 'can_approve');
                abort_unless(trim($sale->discount_reason ?? '') !== '', 422, 'A discount reason is required.');
            }
            $sale->update(['gross_amount' => (string) $gross, 'discount_amount' => (string) $discount, 'net_amount' => (string) $gross->minus($discount), 'outstanding_amount' => (string) D::max(0, $gross->minus($discount)->minus($sale->paid_amount))]);
            $this->audit($user, $sale, 'draft_saved');

            return $sale;
        });
    }

    public function complete(User $user, array $input, ?PharmacySale $existing = null): PharmacySale
    {
        $this->authorize($user, 'can_post');
        $this->authorize($user, $existing ? 'can_edit' : 'can_create');

        return DB::transaction(function () use ($user, $input, $existing) {
            if ($existing) {
                $this->lockStore($user, $existing->store_id);
                $existing = PharmacySale::whereKey($existing->id)->lockForUpdate()->firstOrFail();
                abort_unless(($input['request_key'] ?? null) === $existing->request_key, 422, 'Reload this sale before completing it.');
                if ($existing->status === 'finalized') {
                    return $existing;
                }
            }

            // The draft and all fulfillment changes are rolled back if posting fails.
            return $this->finalize($user, $this->save($user, $input, $existing));
        }, 3);
    }

    public function finalize(User $user, PharmacySale $hint): PharmacySale
    {
        $this->authorize($user, 'can_post');

        return DB::transaction(function () use ($user, $hint) {
            $this->lockStore($user, $hint->store_id);
            $sale = PharmacySale::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            if ($sale->status === 'finalized') {
                return $sale;
            }
            abort_unless($sale->status === 'draft', 422, 'Only drafts may be finalized.');
            abort_unless($sale->sale_date->isToday(), 422, 'A pharmacy draft must be finalized on its sale date. Create a new draft.');
            app(InventoryLedgerService::class)->assertReady();
            $gross = D::zero();
            $discount = D::zero();
            $cost = D::zero();
            $allocations = [];
            foreach ($sale->items()->orderBy('item_id')->get() as $line) {
                $item = Item::selectable()->whereKey($line->item_id)->where('item_type', 'medicine')->where('is_stock_item', true)->lockForUpdate()->firstOrFail();
                abort_unless($item->selling_price !== null && D::of($item->selling_price)->isGreaterThan(0), 422, 'No active selling price is configured for '.$item->name.'.');
                if ($sale->source === 'prescription') {
                    $order = ClinicalOrder::whereKey($line->clinical_order_id)->lockForUpdate()->firstOrFail();
                    abort_unless($order->kind === 'prescription' && $order->status !== 'cancelled' && $order->patient_id === $sale->patient_id && $order->consultation_id === $sale->consultation_id && (string) $order->selection_key === (string) $item->id && (int) ($order->details['store_id'] ?? 0) === $sale->store_id, 422, 'Prescription changed. Reload it.');
                    abort_unless($order->details === $line->prescription_snapshot, 422, 'Doctor instructions changed after draft creation.');
                    $remaining = $this->fulfillment($order)['remaining'];
                    abort_if($remaining === null || D::of($line->quantity)->isGreaterThan($remaining), 422, 'Prescription has insufficient remaining units.');
                } else {
                    abort_if((bool) $item->requires_prescription, 422, 'A doctor prescription is required.');
                }
                if ($sale->patient_id) {
                    abort_unless(Patient::whereKey($sale->patient_id)->where('is_active', true)->exists(), 422, 'Patient is inactive.');
                }
                $lineGross = D::of($line->quantity)->multipliedBy($item->selling_price)->toScale(2, R::HALF_UP);
                abort_unless($lineGross->isGreaterThan(0), 422, 'Billable medicine must have a positive rounded selling amount.');
                $lineDiscount = D::of($line->discount_amount);
                abort_if($lineDiscount->isGreaterThanOrEqualTo($lineGross) && ! $lineDiscount->isZero(), 422, 'Discount must be less than the gross line amount.');
                $need = D::of($line->quantity);
                $lineCost = D::zero();
                $batches = InventoryBatch::where('store_id', $sale->store_id)->where('item_id', $item->id)->where('availability_status', 'available')->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>', today()->toDateString()))->orderByRaw('CASE WHEN expiry_date IS NULL THEN 1 ELSE 0 END')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();
                $eligible = $batches->filter(fn ($b) => (! $item->track_expiry || $b->expiry_date) && D::of($b->movements()->sum('quantity'))->isGreaterThan(0));
                $suggested = $eligible->first()?->id;
                if ($line->preferred_batch_id) {
                    $this->authorize($user, 'can_approve');
                    abort_unless(trim($line->override_reason ?? '') !== '' && $eligible->contains('id', $line->preferred_batch_id), 422, 'Batch override requires a reason and an available valid batch.');
                    $batches = $batches->sortBy(fn ($b) => $b->id === $line->preferred_batch_id ? 0 : 1);
                }
                $line->suggested_batch_id = $suggested;
                $line->save();
                foreach ($batches as $batch) {
                    if ($need->isZero()) {
                        break;
                    }
                    if ($item->track_expiry && ! $batch->expiry_date) {
                        continue;
                    }
                    $balance = $batch->movements()->selectRaw('COALESCE(SUM(quantity),0) as qty, COALESCE(SUM(total_value),0) as value')->first();
                    $qty = D::of($balance->qty);
                    if (! $qty->isGreaterThan(0)) {
                        continue;
                    }
                    abort_if(D::of($balance->value)->isLessThan(0) || $batch->movements()->where('currency_code', '!=', 'USD')->exists() || $batch->movements()->whereDate('movement_date', '>', today()->toDateString())->exists(), 422, 'Batch valuation or dates require reconciliation.');
                    $take = D::min($need, $qty);
                    // This checkout values its authoritative batches from signed actual
                    // acquisition movements, just like Store Transfers; no latest-cost fallback.
                    $value = $take->isEqualTo($qty) ? D::of($balance->value) : D::of($balance->value)->multipliedBy($take)->dividedBy($qty, 2, R::HALF_UP);
                    $allocation = $line->batches()->create(['inventory_batch_id' => $batch->id, 'quantity' => (string) $take->toScale(3), 'unit_purchase_cost' => (string) D::of($balance->value)->dividedBy($qty, 4, R::HALF_UP), 'cost_total' => (string) $value->toScale(2)]);
                    $allocations[] = [$allocation, $batch, $item];
                    $lineCost = $lineCost->plus($value);
                    $need = $need->minus($take);
                }
                abort_if(! $need->isZero(), 422, 'Insufficient valid Pharmacy stock for '.$item->name.'. Reduce the quantity.');
                $line->update(['unit_selling_price' => $item->selling_price, 'gross_amount' => (string) $lineGross, 'net_amount' => (string) $lineGross->minus($lineDiscount), 'cost_total' => (string) $lineCost->toScale(2)]);
                $gross = $gross->plus($lineGross);
                $discount = $discount->plus($lineDiscount);
                $cost = $cost->plus($lineCost);
            }
            if (! $discount->isZero()) {
                $this->authorize($user, 'can_approve');
                abort_unless(trim($sale->discount_reason ?? '') !== '', 422, 'A discount reason is required.');
            }
            $net = $gross->minus($discount);
            $paid = D::of($sale->paid_amount);
            $due = $net->minus($paid);
            abort_if($gross->isGreaterThan('9999999999.99') || $cost->isGreaterThan('9999999999.99'), 422, 'Pharmacy posting exceeds supported amount.');
            abort_if($due->isLessThan(0), 422, 'Amount paid exceeds net payable.');
            abort_if($sale->source === 'walk_in' && ! $due->isZero(), 422, 'Counter sales require full payment.');
            abort_if(! $due->isZero() && ! $sale->patient_id, 422, 'Credit requires an existing patient.');
            $accounts = ['revenue' => $this->mapping('revenue_account', 'revenue'), 'inventory' => $this->mapping('inventory_account', 'asset'), 'cogs' => $this->mapping('cogs_account', 'expense')];
            // Pharmacy inventory must agree with the actual selected store mapping.
            $storeMapping = AccountingSetting::active()->mapping('store', Store::findOrFail($sale->store_id)->store_code)->where('service_area', 'general')->get();
            abort_unless($storeMapping->count() === 1 && (int) $storeMapping[0]->account_id === $accounts['inventory'], 422, 'Pharmacy inventory account must match the selected store inventory mapping.');
            if (! $discount->isZero()) {
                $accounts['discount'] = $this->mapping('discount_account', 'revenue');
            }
            if (! $due->isZero()) {
                $accounts['receivable'] = $this->mapping('receivable_account', 'asset', 'billing');
            }
            if (! $paid->isZero()) {
                $this->payment((int) $sale->payment_account_id);
            }
            foreach ($accounts as $key => $id) {
                $a = Account::findOrFail($id);
                abort_unless($a->normal_balance === ($key === 'revenue' ? 'credit' : 'debit') && $a->is_contra === ($key === 'discount'), 422, 'Posting account has an invalid balance or contra flag: '.$key.'.');
            }
            abort_unless(count(array_unique($accounts)) === count($accounts), 422, 'Pharmacy posting accounts must be distinct.');
            abort_if($sale->payment_account_id && in_array($sale->payment_account_id, $accounts, true), 422, 'Receipt account must differ from pharmacy posting accounts.');
            $lines = [];
            $push = function ($account, $debit, $credit) use (&$lines) {
                if (! D::of($debit)->isZero() || ! D::of($credit)->isZero()) {
                    $lines[] = ['account_id' => $account, 'debit' => (string) D::of($debit)->toScale(2), 'credit' => (string) D::of($credit)->toScale(2), 'description' => 'Pharmacy sale'];
                }
            };
            if (! $paid->isZero()) {
                $push($sale->payment_account_id, $paid, 0);
            }
            if (! $due->isZero()) {
                $push($accounts['receivable'], $due, 0);
            }
            if (! $discount->isZero()) {
                $push($accounts['discount'], $discount, 0);
            }
            $push($accounts['revenue'], 0, $gross);
            $push($accounts['cogs'], $cost, 0);
            $push($accounts['inventory'], 0, $cost);
            $sale->fill(['sale_number' => sprintf('PS-%s-%06d', today()->year, $sale->id), 'gross_amount' => (string) $gross, 'discount_amount' => (string) $discount, 'net_amount' => (string) $net, 'outstanding_amount' => (string) $due, 'cost_total' => (string) $cost, 'account_snapshot' => $accounts]);
            $sale->save();
            $journal = app(JournalWorkflowService::class)->postPharmacy($sale, today()->toDateString(), $lines, $user->id);
            foreach ($allocations as [$a,$batch,$item]) {
                $m = $this->movement($sale, $batch, $item, $a->id, D::of($a->quantity)->negated(), D::of($a->cost_total)->negated(), $a->unit_purchase_cost, $journal->id, $user, 'pharmacy_sale', 'pharmacy_dispensing_out');
                $a->update(['movement_id' => $m->id]);
            }
            $sale->update(['status' => 'finalized', 'journal_entry_id' => $journal->id, 'finalized_by' => $user->id, 'finalized_at' => now()]);
            abort_unless(app(Reconciliation::class)->check($sale)['status'] === 'Matched', 422, 'Pharmacy stock and accounting do not reconcile. Finalization rolled back.');
            $this->audit($user, $sale, 'finalized');

            return $sale;
        }, 3);
    }

    public function collect(User $user, PharmacySale $hint, array $input): void
    {
        $this->authorize($user, 'can_post');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'amount' => 'required|numeric|gt:0|max:9999999999|decimal:0,2', 'account_id' => 'required|integer'])->validate();
        DB::transaction(function () use ($user, $hint, $d) {
            $this->lockStore($user, $hint->store_id);
            $sale = PharmacySale::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('pharmacy_payments')->where('request_key', $d['request_key'])->first();
            if ($existing) {
                abort_unless($existing->pharmacy_sale_id === $sale->id, 409);

                return;
            }
            abort_unless($sale->status === 'finalized' && isset($sale->account_snapshot['receivable']), 422, 'No patient receivable exists.');
            abort_if(D::of($d['amount'])->isGreaterThan($this->totals($sale)['due']), 422, 'Payment exceeds outstanding amount.');
            $this->payment($d['account_id']);
            $id = DB::table('pharmacy_payments')->insertGetId(['request_key' => $d['request_key'], 'pharmacy_sale_id' => $sale->id, 'amount' => $d['amount'], 'account_id' => $d['account_id'], 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $journal = app(JournalWorkflowService::class)->postPharmacy($sale, today()->toDateString(), [
                ['account_id' => $d['account_id'], 'debit' => $d['amount'], 'credit' => '0.00'], ['account_id' => $sale->account_snapshot['receivable'], 'debit' => '0.00', 'credit' => $d['amount']],
            ], $user->id, 'pharmacy_collection', (string) $id);
            DB::table('pharmacy_payments')->where('id', $id)->update(['journal_entry_id' => $journal->id]);
            $this->audit($user, $sale, 'payment_collected');
        });
    }

    public function returnSale(User $user, PharmacySale $hint, array $input): int
    {
        $this->authorize($user, 'can_reverse');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'reason' => 'required|string|max:2000', 'refund_account_id' => 'nullable|integer', 'items' => 'required|array|min:1|max:200', 'items.*.allocation_id' => 'required|integer|distinct', 'items.*.quantity' => 'required|numeric|gt:0|decimal:0,3', 'items.*.disposition' => 'required|in:reusable,damaged,expired'])->validate();

        return DB::transaction(function () use ($user, $hint, $d) {
            $this->lockStore($user, $hint->store_id);
            $sale = PharmacySale::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $existing = DB::table('pharmacy_returns')->where('request_key', $d['request_key'])->first();
            if ($existing) {
                abort_unless($existing->pharmacy_sale_id === $sale->id, 409);

                return $existing->id;
            }
            abort_unless($sale->status === 'finalized', 422, 'Only finalized sales may be returned.');
            $refund = D::zero();
            $gross = D::zero();
            $discount = D::zero();
            $restock = D::zero();
            $rows = [];
            foreach ($d['items'] as $r) {
                $a = DB::table('pharmacy_sale_item_batches as a')->join('pharmacy_sale_items as i', 'i.id', '=', 'a.pharmacy_sale_item_id')->where('a.id', $r['allocation_id'])->where('i.pharmacy_sale_id', $sale->id)->select('a.*', 'i.item_id', 'i.gross_amount as line_gross', 'i.discount_amount as line_discount', 'i.quantity as line_quantity')->first();
                abort_unless($a, 422, 'Invalid original sale allocation.');
                $batch = InventoryBatch::whereKey($a->inventory_batch_id)->lockForUpdate()->firstOrFail();
                $prior = DB::table('pharmacy_return_items')->where('allocation_id', $a->id)->get();
                $sum = fn ($field) => $prior->reduce(fn ($total, $r) => $total->plus($r->$field), D::zero());
                $used = $sum('quantity');
                $qty = D::of($r['quantity']);
                abort_if($qty->isGreaterThan(D::of($a->quantity)->minus($used)), 422, 'Return exceeds the original unreturned quantity.');
                abort_if($r['disposition'] === 'reusable' && ($batch->availability_status !== 'available' || ($batch->expiry_date && $batch->expiry_date->toDateString() <= today()->toDateString())), 422, 'Expired or blocked batches cannot be restocked as reusable.');
                // Cumulative rounding carries remaining cents exactly on the last return.
                $cumulative = $used->plus($qty);
                $cost = D::of($a->cost_total)->multipliedBy($cumulative)->dividedBy($a->quantity, 2, R::HALF_UP)->minus($sum('cost_total'));
                $allReturned = DB::table('pharmacy_return_items as r')->join('pharmacy_sale_item_batches as a', 'a.id', '=', 'r.allocation_id')->where('a.pharmacy_sale_item_id', $a->pharmacy_sale_item_id)->selectRaw('COALESCE(SUM(r.quantity),0) qty, COALESCE(SUM(r.gross_amount),0) gross, COALESCE(SUM(r.discount_amount),0) discount')->first();
                // Multiple allocations of one line in this return include earlier rows too.
                $extraQty = D::zero();
                $extraGross = D::zero();
                $extraDiscount = D::zero();
                foreach ($rows as $priorRow) {
                    if ($priorRow['line_id'] === $a->pharmacy_sale_item_id) {
                        $extraQty = $extraQty->plus($priorRow['quantity']);
                        $extraGross = $extraGross->plus($priorRow['gross_amount']);
                        $extraDiscount = $extraDiscount->plus($priorRow['discount_amount']);
                    }
                }
                $cumQty = D::of($allReturned->qty)->plus($extraQty)->plus($qty);
                $g = D::of($a->line_gross)->multipliedBy($cumQty)->dividedBy($a->line_quantity, 2, R::HALF_UP)->minus($allReturned->gross)->minus($extraGross);
                $disc = D::of($a->line_discount)->multipliedBy($cumQty)->dividedBy($a->line_quantity, 2, R::HALF_UP)->minus($allReturned->discount)->minus($extraDiscount);
                $net = $g->minus($disc);
                $refund = $refund->plus($net);
                $gross = $gross->plus($g);
                $discount = $discount->plus($disc);
                if ($r['disposition'] === 'reusable') {
                    $restock = $restock->plus($cost);
                }
                $rows[] = ['line_id' => $a->pharmacy_sale_item_id, 'allocation_id' => $a->id, 'quantity' => (string) $qty, 'gross_amount' => (string) $g, 'discount_amount' => (string) $disc, 'refund_amount' => (string) $net, 'cost_total' => (string) $cost, 'disposition' => $r['disposition'], 'batch' => $batch, 'item_id' => $a->item_id, 'unit_cost' => $a->unit_purchase_cost];
            }
            $due = D::of($this->totals($sale)['due']);
            $credit = D::min($due, $refund);
            $cash = $refund->minus($credit);
            // Refunds use an explicitly configured current receipt asset account.
            $refundAccount = (int) ($d['refund_account_id'] ?? 0);
            if (! $cash->isZero()) {
                $this->payment($refundAccount);
            }
            $id = DB::table('pharmacy_returns')->insertGetId(['request_key' => $d['request_key'], 'pharmacy_sale_id' => $sale->id, 'reason' => $d['reason'], 'refund_amount' => (string) $refund, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $a = $sale->account_snapshot;
            $lines = [['account_id' => $a['revenue'], 'debit' => (string) $gross, 'credit' => '0.00']];
            if (! $discount->isZero()) {
                $lines[] = ['account_id' => $a['discount'], 'debit' => '0.00', 'credit' => (string) $discount];
            }
            if (! $credit->isZero()) {
                $lines[] = ['account_id' => $a['receivable'], 'debit' => '0.00', 'credit' => (string) $credit];
            }
            if (! $cash->isZero()) {
                $lines[] = ['account_id' => $refundAccount, 'debit' => '0.00', 'credit' => (string) $cash];
            }
            if (! $restock->isZero()) {
                $lines[] = ['account_id' => $a['inventory'], 'debit' => (string) $restock, 'credit' => '0.00'];
                $lines[] = ['account_id' => $a['cogs'], 'debit' => '0.00', 'credit' => (string) $restock];
            }
            $journal = app(JournalWorkflowService::class)->postPharmacy($sale, today()->toDateString(), $lines, $user->id, 'pharmacy_return', (string) $id);
            foreach ($rows as $row) {
                $batch = $row['batch'];
                $item = Item::findOrFail($row['item_id']);
                $data = $row;
                unset($data['line_id'],$data['batch'],$data['item_id'],$data['unit_cost']);
                $rid = DB::table('pharmacy_return_items')->insertGetId([...$data, 'pharmacy_return_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
                if ($row['disposition'] === 'reusable') {
                    $movement = $this->movement($sale, $batch, $item, $rid, D::of($row['quantity']), D::of($row['cost_total']), $row['unit_cost'], $journal->id, $user, 'pharmacy_return', 'patient_return_in', $id);
                    DB::table('pharmacy_return_items')->where('id', $rid)->update(['movement_id' => $movement->id]);
                }
            }
            DB::table('pharmacy_returns')->where('id', $id)->update(['journal_entry_id' => $journal->id]);
            $this->audit($user, $sale, 'returned');

            return $id;
        });
    }

    private function movement(PharmacySale $sale, InventoryBatch $batch, Item $item, int $lineId, D $qty, D $value, string $unitCost, int $journal, User $user, string $source, string $type, int $sourceId = 0): InventoryMovement
    {
        abort_unless(DB::transactionLevel() > 0 && $batch->store_id === $sale->store_id && $batch->item_id === $item->id, 422, 'Stock movement does not match the sale store and medicine.');
        $balance = $batch->movements()->selectRaw('COALESCE(SUM(quantity),0) quantity,COALESCE(SUM(total_value),0) value')->first();
        abort_if(D::of($balance->quantity)->plus($qty)->isLessThan(0) || D::of($balance->value)->plus($value)->isLessThan(0), 422, 'Stock deduction would create a negative store quantity or value.');

        return InventoryMovement::create(['inventory_batch_id' => $batch->id, 'store_id' => $sale->store_id, 'item_id' => $item->id, 'item_code' => $item->item_code, 'item_name' => $item->name, 'unit' => $item->unit, 'movement_type' => $type, 'movement_date' => today()->toDateString(), 'quantity' => (string) $qty->toScale(3), 'total_value' => (string) $value->toScale(2), 'unit_acquisition_cost' => $unitCost, 'currency_code' => 'USD', 'source_type' => $source, 'source_id' => $sourceId ?: $sale->id, 'source_line_id' => $lineId, 'reference_no' => $sale->reference(), 'journal_entry_id' => $journal, 'posted_by' => $user->id, 'posted_at' => now(), 'created_at' => now()]);
    }

    private function audit(User $user, PharmacySale $sale, string $action): void
    {
        AccountingAuditLog::create(['module' => 'pharmacy', 'action' => $action, 'record_type' => PharmacySale::class, 'record_id' => $sale->id, 'user_id' => $user->id, 'after_data' => $sale->fresh('items')->toArray()]);
    }
}
