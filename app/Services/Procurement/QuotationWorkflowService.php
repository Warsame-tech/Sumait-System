<?php

namespace App\Services\Procurement;

use App\Models\AccountingAuditLog;
use App\Models\Menu;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Models\User;
use App\Services\PermissionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class QuotationWorkflowService
{
    public function authorize(User $user, string $ability): void
    {
        if (! app(PermissionService::class)->can($user, 'procurement.quotations.index', $ability)) {
            throw new AuthorizationException('You do not have permission for this quotation operation.');
        }
    }

    public function save(User $user, array $input, ?int $id = null): SupplierQuotation
    {
        $this->authorize($user, $id ? 'can_edit' : 'can_create');
        $data = Validator::make($input, [
            'rfq_id' => ['required', 'integer', 'exists:rfqs,id'], 'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'supplier_reference' => ['required', 'string', 'max:150'], 'quotation_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'received_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:quotation_date', 'before_or_equal:today'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:quotation_date'],
            'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'payment_terms_days' => ['required', 'integer', 'between:0,365'], 'lead_time_days' => ['required', 'integer', 'between:0,3650'],
            'delivery_terms' => ['nullable', 'string', 'max:5000'], 'remarks' => ['nullable', 'string', 'max:5000'], 'late_entry_reason' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.rfq_item_id' => ['required', 'integer', 'distinct'],
            'items.*.offered_quantity' => ['required', 'numeric', 'min:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.unit_purchase_price' => ['required', 'numeric', 'min:0', 'max:9999999999.9999', 'decimal:0,4'],
            'items.*.discount' => ['required', 'numeric', 'min:0', 'max:9999999999999999.9999', 'decimal:0,4'],
            'items.*.tax' => ['required', 'numeric', 'min:0', 'max:9999999999999999.9999', 'decimal:0,4'],
            'items.*.availability' => ['required', Rule::in(['available', 'backorder', 'unavailable'])],
            'items.*.lead_time_days' => ['required', 'integer', 'between:0,3650'],
            'items.*.shelf_life_commitment' => ['nullable', 'string', 'max:2000'], 'items.*.remarks' => ['nullable', 'string', 'max:2000'],
            'quotation_no' => ['prohibited'], 'status' => ['prohibited'],
        ])->validate();

        return DB::transaction(function () use ($user, $data, $id) {
            $number = $id ? null : $this->number((int) substr($data['quotation_date'], 0, 4));
            $rfq = $this->lockRfq((int) $data['rfq_id']);
            $quote = $id ? SupplierQuotation::lockForUpdate()->findOrFail($id) : new SupplierQuotation;
            if ($id && $quote->status !== 'draft') {
                throw new \DomainException('Only draft quotations can be edited.');
            }
            if ($id && ($quote->rfq_id != $rfq->id || $quote->supplier_id != $data['supplier_id'])) {
                throw new \DomainException('RFQ and supplier cannot be changed after the quotation is created.');
            }
            if ($id && $quote->quotation_date->format('Y') !== substr($data['quotation_date'], 0, 4)) {
                throw new \DomainException('The quotation numbering year cannot change.');
            }
            $this->entryAllowed($rfq, $data, $user);
            $supplier = Supplier::lockForUpdate()->findOrFail($data['supplier_id']);
            if (! $supplier->is_active || ! $rfq->invitations()->where('supplier_id', $supplier->id)->exists()) {
                throw new \DomainException('Select an active supplier invited to this RFQ.');
            }
            if (SupplierQuotation::where('rfq_id', $rfq->id)->where('supplier_id', $supplier->id)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw new \DomainException('This supplier already has a quotation for this RFQ. Edit its draft or use the preserved existing quotation.');
            }
            $rfqLines = $rfq->items()->lockForUpdate()->get()->keyBy('id');
            if (count($data['items']) !== $rfqLines->count()) {
                throw new \DomainException('Record an explicit offer or unavailable decision for every RFQ item.');
            }
            $subtotal = BigDecimal::zero();
            $discount = BigDecimal::zero();
            $tax = BigDecimal::zero();
            $lines = [];
            foreach ($data['items'] as $line) {
                $source = $rfqLines->get($line['rfq_item_id']);
                if (! $source) {
                    throw new \DomainException('An item does not belong to this RFQ.');
                }
                $qty = BigDecimal::of($line['offered_quantity']);
                $price = BigDecimal::of($line['unit_purchase_price']);
                if ($qty->isGreaterThan($source->quantity)) {
                    throw new \DomainException('Offered quantity cannot exceed the RFQ quantity.');
                }
                if (($line['availability'] === 'unavailable') !== $qty->isZero()) {
                    throw new \DomainException('Unavailable items require zero quantity; available or backordered offers require a positive quantity.');
                }
                $gross = $qty->multipliedBy($price)->toScale(4, RoundingMode::HALF_UP);
                $deduction = BigDecimal::of($line['discount']);
                $levy = BigDecimal::of($line['tax']);
                if ($deduction->isGreaterThan($gross)) {
                    throw new \DomainException('Line discount cannot exceed quantity multiplied by unit price.');
                }
                if ($qty->isZero() && (! $price->isZero() || ! $deduction->isZero() || ! $levy->isZero())) {
                    throw new \DomainException('Unavailable lines must have zero price, discount and tax.');
                }
                $net = $gross->minus($deduction)->plus($levy)->toScale(4);
                $this->moneyLimit($net);
                $lines[] = [...$line, 'item_id' => $source->item_id, 'item_code' => $source->item_code, 'item_name' => $source->item_name, 'unit' => $source->unit, 'line_total' => (string) $net];
                $subtotal = $subtotal->plus($gross);
                $discount = $discount->plus($deduction);
                $tax = $tax->plus($levy);
            }
            $total = $subtotal->minus($discount)->plus($tax);
            foreach ([$subtotal, $discount, $tax, $total] as $amount) {
                $this->moneyLimit($amount);
            }
            $before = $id ? $quote->toArray() : null;
            $quote->fill(collect($data)->except('items')->all());
            if (! $id) {
                $quote->fill(['quotation_no' => $number, 'status' => 'draft', 'created_by' => $user->id, 'supplier_name' => $supplier->name]);
            }
            $quote->fill(['updated_by' => $user->id, 'subtotal' => (string) $subtotal->toScale(4), 'discount' => (string) $discount->toScale(4), 'tax' => (string) $tax->toScale(4), 'total' => (string) $total->toScale(4)]);
            if ($this->isLate($rfq, $data)) {
                $quote->fill(['late_authorized_by' => $user->id, 'late_authorized_at' => now()]);
            } else {
                $quote->fill(['late_authorized_by' => null, 'late_authorized_at' => null]);
            }
            $quote->save();
            $quote->items()->delete();
            foreach ($lines as $line) {
                $quote->items()->create($line);
            }
            $this->audit($user, 'quotation_draft_saved', $quote, $before, ['quotation_no' => $quote->quotation_no, 'total' => $quote->total]);

            return $quote;
        }, 5);
    }

    public function decide(User $user, int $id, string $action, array $input): SupplierQuotation
    {
        $this->authorize($user, in_array($action, ['submit', 'cancel'], true) ? 'can_edit' : 'can_approve');
        $data = Validator::make($input, ['reason' => ['nullable', 'string', 'max:5000']])->validate();
        $reason = trim($data['reason'] ?? '');

        return DB::transaction(function () use ($user, $id, $action, $reason) {
            $hint = SupplierQuotation::findOrFail($id);
            $rfq = $this->lockRfq($hint->rfq_id);
            $q = SupplierQuotation::lockForUpdate()->findOrFail($id);
            $before = $q->toArray();
            if ($q->rfq_id != $rfq->id) {
                throw new \DomainException('Quotation changed. Refresh before continuing.');
            }
            if ($action === 'submit') {
                if ($q->status !== 'draft') {
                    throw new \DomainException('Only draft quotations can be submitted.');
                }
                $this->entryAllowed($rfq, ['quotation_date' => $q->quotation_date->toDateString(), 'received_date' => $q->received_date->toDateString(), 'late_entry_reason' => $q->late_entry_reason], $user, true, $q);
                if (! $q->supplier->is_active) {
                    throw new \DomainException('The supplier must be active before submission.');
                }
                if (! $q->items()->exists()) {
                    throw new \DomainException('Quotation items are required.');
                }
                $q->fill(['status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now()]);
            } elseif ($action === 'evaluate') {
                if ($q->status !== 'submitted') {
                    throw new \DomainException('Only submitted quotations can be evaluated.');
                }
                $this->validOffer($q, $rfq);
                if ($reason === '') {
                    throw new \DomainException('Evaluation remarks are required.');
                }
                $q->fill(['status' => 'evaluated', 'evaluated_by' => $user->id, 'evaluated_at' => now(), 'evaluation_remarks' => $reason]);
            } elseif ($action === 'award') {
                if ($q->status !== 'evaluated' || $rfq->status !== 'closed') {
                    throw new \DomainException('Close RFQ collection and evaluate the quotation before awarding.');
                }
                $this->validOffer($q, $rfq);
                if ($reason === '') {
                    throw new \DomainException('An award justification is required.');
                }
                $this->noDownstream($rfq);
                if (SupplierQuotation::where('rfq_id', $rfq->id)->whereNotNull('active_award_rfq_id')->lockForUpdate()->exists()) {
                    throw new \DomainException('This RFQ already has an active award.');
                }
                $offered = $q->items()->get()->keyBy('rfq_item_id');
                $sources = $rfq->items()->get();
                foreach ($sources as $source) {
                    $line = $offered->get($source->id);
                    if (! $line || $line->availability !== 'available' || BigDecimal::of($line->offered_quantity)->isLessThan($source->quantity)) {
                        throw new \DomainException('A single-supplier award requires every RFQ item in full and available. Partial or backordered offers may be compared but cannot win this initial full-RFQ award.');
                    }
                }
                $this->checkReservation($rfq);
                $q->fill(['status' => 'awarded', 'awarded_by' => $user->id, 'awarded_at' => now(), 'award_justification' => $reason, 'active_award_rfq_id' => $rfq->id]);
            } elseif ($action === 'reverse') {
                if ($q->status !== 'awarded' || $reason === '') {
                    throw new \DomainException('An active award and reversal reason are required.');
                }
                $this->noDownstream($rfq);
                $q->fill(['status' => 'evaluated', 'active_award_rfq_id' => null]);
            } elseif ($action === 'reject') {
                if (! in_array($q->status, ['submitted', 'evaluated'], true) || $reason === '') {
                    throw new \DomainException('A submitted/evaluated quotation and rejection reason are required.');
                }
                $q->fill(['status' => 'rejected', 'rejected_by' => $user->id, 'rejected_at' => now(), 'rejection_reason' => $reason]);
            } elseif ($action === 'cancel') {
                if (! in_array($q->status, ['draft', 'submitted', 'evaluated'], true) || $reason === '') {
                    throw new \DomainException('Only unawarded active quotations can be cancelled, with a reason.');
                }
                if ($q->status !== 'draft') {
                    $this->authorize($user, 'can_approve');
                }
                $q->fill(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            } else {
                throw new \DomainException('Unknown quotation action.');
            }
            $q->updated_by = $user->id;
            $q->save();
            $this->audit($user, 'quotation_'.$action, $q, $before, ['status' => $q->status, 'reason' => $reason, 'active_award_rfq_id' => $q->active_award_rfq_id]);

            return $q;
        }, 5);
    }

    public function rfqAction(User $user, int $id, string $action, string $reason): Rfq
    {
        $this->authorize($user, 'can_approve');
        if (trim($reason) === '' || mb_strlen($reason) > 5000) {
            throw new \DomainException('A reason of up to 5000 characters is required.');
        }

        return DB::transaction(function () use ($user, $id, $action, $reason) {
            $rfq = $this->lockRfq($id);
            $before = $rfq->toArray();
            $this->noDownstream($rfq);
            if (SupplierQuotation::where('rfq_id', $id)->whereNotNull('active_award_rfq_id')->exists()) {
                throw new \DomainException('Reverse the existing award before changing RFQ collection.');
            }
            if ($action === 'reopen') {
                if ($rfq->status !== 'closed' || ! $rfq->issued_at) {
                    throw new \DomainException('Only previously issued, closed RFQs can be reopened.');
                }
                $this->checkReservation($rfq);
                $rfq->status = 'issued';
            } elseif ($action === 'no-award') {
                if ($rfq->status !== 'closed') {
                    throw new \DomainException('Close RFQ collection before marking its outcome No Award.');
                }
                foreach (SupplierQuotation::where('rfq_id', $id)->whereIn('status', ['draft', 'submitted', 'evaluated'])->lockForUpdate()->get() as $q) {
                    $old = $q->toArray();
                    $q->fill(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason, 'updated_by' => $user->id])->save();
                    $this->audit($user, 'quotation_no_award', $q, $old, ['status' => 'cancelled', 'reason' => $reason]);
                }
                $rfq->fill(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => 'No Award: '.$reason]);
            } else {
                throw new \DomainException('Unknown RFQ collection action.');
            }
            $rfq->updated_by = $user->id;
            $rfq->save();
            $this->audit($user, 'rfq_'.$action, $rfq, $before, ['status' => $rfq->status, 'reason' => $reason, 'original_issued_at' => $rfq->issued_at?->toIso8601String(), 'original_closed_at' => $rfq->closed_at?->toIso8601String()]);

            return $rfq;
        }, 5);
    }

    public function comparison(int $rfqId): array
    {
        $rfq = Rfq::with('items')->findOrFail($rfqId);
        $quotes = SupplierQuotation::where('rfq_id', $rfqId)->whereIn('status', ['submitted', 'evaluated', 'awarded'])->with(['items', 'supplier:id,is_active'])->orderBy('id')->get();
        $groups = [];
        foreach ($quotes->groupBy('currency_code') as $currency => $offers) {
            $valid = $offers->filter(fn ($q) => $q->supplier?->is_active && $q->valid_until->toDateString() >= now('Africa/Mogadishu')->toDateString() && $q->items->every(fn ($l) => $l->availability === 'available') && $rfq->items->every(fn ($r) => $q->items->contains(fn ($l) => $l->rfq_item_id === $r->id && BigDecimal::of($l->offered_quantity)->isEqualTo($r->quantity))));
            $lowest = $valid->sort(fn ($a, $b) => BigDecimal::of($a->total)->compareTo($b->total))->first()?->total;
            $groups[] = ['currency_code' => $currency, 'quotation_ids' => $offers->pluck('id'), 'lowest_comparable_total' => $lowest, 'lowest_quotation_ids' => $lowest === null ? [] : $valid->filter(fn ($q) => BigDecimal::of($q->total)->isEqualTo($lowest))->pluck('id')];
        }

        return ['rfq' => $rfq, 'quotations' => $quotes, 'currency_groups' => $groups, 'cost_basis' => 'Discount and tax are absolute line amounts; total = quantity × unit purchase price − discount + tax. Totals rank only complete, available, unexpired offers in the same currency. No exchange conversion or automatic award.'];
    }

    private function lockRfq(int $id): Rfq
    {
        $hint = Rfq::findOrFail($id);
        PurchaseRequest::whereKey($hint->purchase_request_id)->lockForUpdate()->firstOrFail();
        $rfq = Rfq::lockForUpdate()->findOrFail($id);
        if ($rfq->purchase_request_id !== $hint->purchase_request_id) {
            throw new \DomainException('RFQ changed while loading. Refresh.');
        }

        return $rfq;
    }

    private function isLate(Rfq $rfq, array $data): bool
    {
        return $data['received_date'] > $rfq->quotation_deadline->toDateString() || now('Africa/Mogadishu')->toDateString() > $rfq->quotation_deadline->toDateString();
    }

    private function entryAllowed(Rfq $rfq, array $data, User $user, bool $submission = false, ?SupplierQuotation $q = null): void
    {
        if ($rfq->status !== 'issued') {
            throw new \DomainException('Supplier quotation entry requires an issued/open RFQ. Reopen a prematurely closed RFQ through the authorized action.');
        }
        if ($data['quotation_date'] < $rfq->rfq_date->toDateString() || $data['received_date'] < substr($rfq->issued_at?->toDateTimeString() ?? $rfq->rfq_date->toDateString(), 0, 10)) {
            throw new \DomainException('Quotation and actual receipt dates cannot precede the RFQ invitation.');
        }
        if ($this->isLate($rfq, $data)) {
            if (trim($data['late_entry_reason'] ?? '') === '') {
                throw new \DomainException('Deadline has passed. Record the actual received date and an authorized late-entry reason.');
            }
            if (! $submission || ! $q?->late_authorized_by) {
                $this->authorize($user, 'can_approve');
            }
        }
    }

    private function validOffer(SupplierQuotation $q, Rfq $rfq): void
    {
        if (! in_array($rfq->status, ['issued', 'closed'], true)) {
            throw new \DomainException('Cancelled or draft RFQs cannot be evaluated or awarded.');
        }
        if ($q->valid_until->toDateString() < now('Africa/Mogadishu')->toDateString()) {
            throw new \DomainException('Expired quotations cannot be evaluated or awarded. Obtain a current supplier offer.');
        }
        if (! $q->supplier->is_active) {
            throw new \DomainException('The supplier must be active.');
        }
    }

    private function checkReservation(Rfq $rfq): void
    {
        if (! $rfq->purchaseRequest->isApproved()) {
            throw new \DomainException('The source PR is not approved.');
        }
        foreach ($rfq->items()->with('purchaseRequestItem')->get() as $line) {
            $pr = $line->purchaseRequestItem;
            $other = app(RfqWorkflowService::class)->committed([$pr->id], $rfq->id, true);
            if (BigDecimal::of($line->quantity)->plus($other[$pr->id] ?? '0')->isGreaterThan($pr->approved_quantity ?? '0')) {
                throw new \DomainException('RFQ quantities exceed the remaining approved PR allocation.');
            }
        }
    }

    private function noDownstream(Rfq $rfq): void
    {
        if (! Schema::hasTable('purchase_orders')) {
            return;
        }
        // Fail closed for any future PO schema until its actual linkage is integrated.
        if (Schema::hasColumn('purchase_orders', 'rfq_id')) {
            if (DB::table('purchase_orders')->where('rfq_id', $rfq->id)->exists()) {
                throw new \DomainException('A Purchase Order references this RFQ. This action is blocked.');
            }
        } elseif (Schema::hasColumn('purchase_orders', 'supplier_quotation_id')) {
            if (DB::table('purchase_orders')->whereIn('supplier_quotation_id', SupplierQuotation::where('rfq_id', $rfq->id)->select('id'))->exists()) {
                throw new \DomainException('A Purchase Order references this quotation. This action is blocked.');
            }
        } else {
            throw new \DomainException('Purchase Order linkage must be verified before this controlled action.');
        }
    }

    private function number(int $year): string
    {
        Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
        $last = SupplierQuotation::where('quotation_no', 'like', 'QT-'.$year.'%')->orderByDesc('quotation_no')->lockForUpdate()->value('quotation_no');
        if ($last && ! preg_match('/^QT-'.$year.'(\d{6})$/', $last, $match)) {
            throw new \DomainException('Existing quotation numbering is incompatible.');
        }$next = $last ? (int) $match[1] + 1 : 1;
        if ($next > 999999) {
            throw new \DomainException('Annual quotation sequence exhausted.');
        }

        return sprintf('QT-%04d%06d', $year, $next);
    }

    private function moneyLimit(BigDecimal $amount): void
    {
        if ($amount->isGreaterThan('9999999999999999.9999') || $amount->isLessThan(0)) {
            throw new \DomainException('Quotation amount exceeds supported precision.');
        }
    }

    private function audit(User $user, string $action, $record, ?array $before, array $after): void
    {
        AccountingAuditLog::create(['module' => 'procurement', 'action' => $action, 'record_type' => get_class($record), 'record_id' => $record->id, 'user_id' => $user->id, 'before_data' => $before, 'after_data' => $after]);
    }
}
