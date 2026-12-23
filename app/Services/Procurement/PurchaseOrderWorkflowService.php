<?php

namespace App\Services\Procurement;

use App\Models\AccountingAuditLog;
use App\Models\Menu;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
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
use Illuminate\Support\Facades\Validator;

class PurchaseOrderWorkflowService
{
    public function authorize(User $user, string $ability): void
    {
        if (! app(PermissionService::class)->can($user, 'procurement.purchase-orders.index', $ability)) {
            throw new AuthorizationException('Purchase Order permission is required.');
        }
    }

    public function save(User $user, array $input, ?int $id = null): PurchaseOrder
    {
        $this->authorize($user, $id ? 'can_edit' : 'can_create');
        $data = Validator::make($input, [
            'supplier_quotation_id' => ['required', 'integer', 'exists:supplier_quotations,id'],
            'po_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expected_delivery_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:po_date'],
            'delivery_address' => ['required', 'string', 'max:5000'], 'remarks' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.supplier_quotation_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.unit_purchase_price' => ['sometimes','required','numeric','min:0','max:9999999999.9999','decimal:0,4'],
            'items.*.proposed_selling_price' => ['sometimes','nullable','numeric','min:0','max:9999999999.9999','decimal:0,4'],
            'items.*.price_amendment_reason' => ['nullable','string','max:2000'],
            'items.*.discount' => ['prohibited'], 'items.*.tax' => ['prohibited'],
            'items.*.price_amendment_approved_by' => ['prohibited'], 'items.*.price_amendment_approved_at' => ['prohibited'],
            'status' => ['prohibited'], 'po_no' => ['prohibited'],
        ])->validate();

        return DB::transaction(function () use ($data, $user, $id) {
            // The existing Procurement row serializes annual allocation, including the first PO of a year.
            $number = $id ? null : $this->number((int) substr($data['po_date'], 0, 4));
            $quote = $this->lockQuote((int) $data['supplier_quotation_id']);
            $po = $id ? PurchaseOrder::lockForUpdate()->findOrFail($id) : new PurchaseOrder;
            if ($id && ($po->status !== 'draft' || $po->supplier_quotation_id !== $quote->id)) {
                throw new \DomainException('Only drafts can be edited; their awarded quotation cannot be changed.');
            }
            if ($id && $po->po_date->format('Y') !== substr($data['po_date'], 0, 4)) {
                throw new \DomainException('The Purchase Order numbering year cannot change.');
            }
            if ($data['po_date'] < $quote->quotation_date->toDateString() || $data['po_date'] < $quote->awarded_at?->toDateString()) {
                throw new \DomainException('The PO date cannot precede its quotation or award.');
            }
            if ($data['po_date'] !== now('Africa/Mogadishu')->toDateString()) {
                $this->authorize($user, 'can_approve');
            }
            $supplier = Supplier::lockForUpdate()->findOrFail($quote->supplier_id);
            $this->eligible($quote, $supplier);
            $source = $quote->items()->with(['rfqItem.purchaseRequestItem','item'])->lockForUpdate()->get()->keyBy('id');
            $previous = $id ? $po->items()->get()->keyBy('supplier_quotation_item_id') : collect();
            $before = $id ? $po->load('items')->toArray() : null;
            $lines = [];
            $subtotal = BigDecimal::zero();
            $discount = BigDecimal::zero();
            $tax = BigDecimal::zero();
            foreach ($data['items'] as $inputLine) {
                $line = $source->get($inputLine['supplier_quotation_item_id']);
                if (! $line || $line->availability !== 'available') {
                    throw new \DomainException('Select available items from the awarded quotation.');
                }
                $quantity = BigDecimal::of($inputLine['quantity']);
                $remaining = $this->remaining($line, $id, true);
                if ($quantity->isGreaterThan($remaining['available_quantity'])) {
                    throw new \DomainException('Order quantity exceeds the remaining awarded or approved quantity for '.$line->item_code.'.');
                }
                $old = $previous->get($line->id);
                $purchasePrice = BigDecimal::of($inputLine['unit_purchase_price'] ?? $old?->unit_purchase_price ?? $line->unit_purchase_price);
                $amended = ! $purchasePrice->isEqualTo($line->unit_purchase_price);
                $reason = $amended ? trim($inputLine['price_amendment_reason'] ?? $old?->price_amendment_reason ?? '') : null;
                if ($amended) {
                    $this->authorize($user, 'can_approve');
                    if ($reason === '') { throw new \DomainException('Document the negotiated purchase cost amendment for '.$line->item_code.'.'); }
                }
                $selling = array_key_exists('proposed_selling_price', $inputLine) ? $inputLine['proposed_selling_price'] : ($old ? $old->proposed_selling_price : $line->item?->selling_price);
                $gross = $quantity->multipliedBy($purchasePrice)->toScale(4, RoundingMode::HALF_UP);
                $amounts = [];
                foreach (['discount', 'tax'] as $field) {
                    $unused = BigDecimal::of($line->$field)->minus($remaining['used_'.$field]);
                    $share = $quantity->isEqualTo($remaining['remaining_awarded_quantity']) ? $unused : BigDecimal::of($line->$field)->multipliedBy($quantity)->dividedBy($line->offered_quantity, 4, RoundingMode::HALF_UP);
                    $amounts[$field] = (string) BigDecimal::max(0, BigDecimal::min($unused, $share))->toScale(4);
                }
                if (BigDecimal::of($amounts['discount'])->isGreaterThan($gross)) { throw new \DomainException('Allocated quotation discount exceeds the amended purchase cost.'); }
                $net = $gross->minus($amounts['discount'])->plus($amounts['tax']);
                $this->moneyLimit($net);
                $lines[] = ['supplier_quotation_item_id' => $line->id, 'purchase_request_item_id' => $line->rfqItem->purchase_request_item_id, 'item_id' => $line->item_id, 'item_code' => $line->item_code, 'item_name' => $line->item_name, 'unit' => $line->unit, 'quantity' => (string) $quantity, 'received_quantity' => '0', 'unit_purchase_price' => $line->unit_purchase_price, ...$amounts, 'line_total' => (string) $net->toScale(4)];
                $last = array_key_last($lines);
                $lines[$last] = [...$lines[$last], 'unit_purchase_price'=>(string)$purchasePrice->toScale(4), 'awarded_unit_purchase_price'=>$old?->awarded_unit_purchase_price ?? $line->unit_purchase_price,
                    'proposed_selling_price'=>$selling, 'price_amendment_reason'=>$reason, 'price_amendment_requested_by'=>$amended ? $user->id : null, 'price_amendment_approved_by'=>null, 'price_amendment_approved_at'=>null];
                $subtotal = $subtotal->plus($gross);
                $discount = $discount->plus($amounts['discount']);
                $tax = $tax->plus($amounts['tax']);
            }
            $total = $subtotal->minus($discount)->plus($tax);
            foreach ([$subtotal, $discount, $tax, $total] as $amount) {
                $this->moneyLimit($amount);
            }
            $po->fill(collect($data)->except('items')->all());
            if (! $id) {
                $pr = $quote->rfq->purchaseRequest;
                $po->fill(['po_no' => $number, 'status' => 'draft', 'rfq_id' => $quote->rfq_id, 'purchase_request_id' => $pr->id, 'supplier_id' => $supplier->id, 'department_id' => $pr->department_id, 'supplier_code' => $supplier->supplier_code, 'supplier_name' => $quote->supplier_name, 'supplier_address' => $supplier->address, 'supplier_contact' => $supplier->contact_person, 'supplier_phone' => $supplier->phone, 'supplier_email' => $supplier->email, 'department_name' => $pr->department->name, 'pr_no' => $pr->request_no, 'rfq_no' => $quote->rfq->rfq_no, 'quotation_no' => $quote->quotation_no, 'supplier_reference' => $quote->supplier_reference, 'currency_code' => $quote->currency_code, 'payment_terms_days' => $quote->payment_terms_days, 'lead_time_days' => $quote->lead_time_days, 'delivery_terms' => $quote->delivery_terms, 'created_by' => $user->id, 'prepared_by_name' => $user->name]);
            }
            $po->fill(['updated_by' => $user->id, 'subtotal' => (string) $subtotal->toScale(4), 'discount' => (string) $discount->toScale(4), 'tax' => (string) $tax->toScale(4), 'total' => (string) $total->toScale(4)])->save();
            $po->items()->delete();
            foreach ($lines as $line) {
                $po->items()->create($line);
            }
            $this->audit($user, 'purchase_order_saved', $po, $before, $po->fresh('items')->toArray());

            return $po;
        }, 5);
    }

    public function decide(User $user, int $id, string $action, array $input): PurchaseOrder
    {
        $this->authorize($user, $action === 'approve' ? 'can_approve' : 'can_edit');
        $data = Validator::make($input, ['reason' => ['nullable', 'string', 'max:5000']])->validate();
        $reason = trim($data['reason'] ?? '');

        return DB::transaction(function () use ($user, $id, $action, $reason) {
            $hint = PurchaseOrder::findOrFail($id);
            $quote = $this->lockQuote($hint->supplier_quotation_id);
            $po = PurchaseOrder::lockForUpdate()->findOrFail($id);
            $before = $po->toArray();
            if ($action === 'submit' || $action === 'approve') {
                if ($po->status !== ($action === 'submit' ? 'draft' : 'submitted')) {
                    throw new \DomainException('This decision is no longer available. Refresh the directory.');
                }
                $this->eligible($quote, Supplier::lockForUpdate()->findOrFail($quote->supplier_id));
                if (! $po->items()->exists()) {
                    throw new \DomainException('Order items are required.');
                }
                foreach ($po->items()->with('quotationItem.rfqItem.purchaseRequestItem')->get() as $line) {
                    if (BigDecimal::of($line->quantity)->isGreaterThan($this->remaining($line->quotationItem, $po->id, true)['available_quantity'])) {
                        throw new \DomainException('The remaining approved or awarded quantity changed.');
                    }
                    $awarded = $line->awarded_unit_purchase_price ?? $line->quotationItem->unit_purchase_price;
                    if (! BigDecimal::of($line->unit_purchase_price)->isEqualTo($awarded)) {
                        if (! trim($line->price_amendment_reason ?? '')) { throw new \DomainException('A negotiated price amendment requires a documented reason.'); }
                        if ($action === 'approve') {
                            if ($reason === '') { throw new \DomainException('Enter approval remarks confirming the negotiated purchase cost amendments.'); }
                            DB::table('purchase_order_items')->where('id',$line->id)->update(['price_amendment_approved_by'=>$user->id,'price_amendment_approved_at'=>now()]);
                        }
                    }
                }
                if ($action === 'submit') {
                    $po->fill(['status' => 'submitted', 'submitted_by' => $user->id, 'submitted_at' => now()]);
                } else {
                    $po->fill(['status' => 'approved', 'approved_by' => $user->id, 'approved_by_name' => $user->name, 'approved_at' => now(), 'approval_remarks' => $reason]);
                }
            } elseif ($action === 'cancel') {
                if (\Illuminate\Support\Facades\Schema::hasTable('goods_receipts') && $po->goodsReceipts()->whereNotIn('status', ['cancelled', 'reversed'])->exists()) {
                    throw new \DomainException('Resolve active Goods Receipts before cancelling this Purchase Order.');
                }

                if (! in_array($po->status, ['draft', 'submitted', 'approved'], true) || $reason === '' || $po->items()->where('received_quantity', '>', 0)->exists()) {
                    throw new \DomainException('Only an unreceived active PO may be cancelled, with a reason.');
                }
                if ($po->status !== 'draft') {
                    $this->authorize($user, 'can_approve');
                }
                $po->fill(['status' => 'cancelled', 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            } else {
                throw new \DomainException('Unsupported Purchase Order action. Receipt status is maintained by Goods Receipt.');
            }
            $po->updated_by = $user->id;
            $po->save();
            $this->audit($user, 'purchase_order_'.$action, $po, $before, $po->toArray());

            return $po;
        }, 5);
    }

    public function remaining($line, ?int $exclude = null, bool $lock = false): array
    {
        $orders = PurchaseOrderItem::whereHas('purchaseOrder', fn ($q) => $q->where('status', '!=', 'cancelled'))->when($exclude, fn ($q) => $q->where('purchase_order_id', '!=', $exclude));
        $pr = $line->rfqItem->purchaseRequestItem;
        $rows = $orders->where('purchase_request_item_id', $pr->id)->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $awarded = BigDecimal::zero();
        $approved = BigDecimal::zero();
        $discount = BigDecimal::zero();
        $tax = BigDecimal::zero();
        foreach ($rows as $row) {
            $approved = $approved->plus($row->quantity);
            if ($row->supplier_quotation_item_id === $line->id) {
                $awarded = $awarded->plus($row->quantity);
                $discount = $discount->plus($row->discount);
                $tax = $tax->plus($row->tax);
            }
        }
        $remaining = BigDecimal::max(0, BigDecimal::of($line->offered_quantity)->minus($awarded));
        $prRemaining = BigDecimal::max(0, BigDecimal::of($pr->approved_quantity ?? 0)->minus($approved));

        return ['available_quantity' => (string) BigDecimal::min($remaining, $prRemaining)->toScale(3), 'remaining_awarded_quantity' => (string) $remaining->toScale(3), 'remaining_approved_quantity' => (string) $prRemaining->toScale(3), 'used_discount' => (string) $discount, 'used_tax' => (string) $tax];
    }

    private function lockQuote(int $id): SupplierQuotation
    {
        $hint = SupplierQuotation::with('rfq')->findOrFail($id);
        PurchaseRequest::whereKey($hint->rfq->purchase_request_id)->lockForUpdate()->firstOrFail();
        Rfq::whereKey($hint->rfq_id)->lockForUpdate()->firstOrFail();

        return SupplierQuotation::with('rfq.purchaseRequest.department')->lockForUpdate()->findOrFail($id);
    }

    private function eligible(SupplierQuotation $q, Supplier $supplier): void
    {
        if ($q->status !== 'awarded' || $q->active_award_rfq_id !== $q->rfq_id || $q->rfq->status !== 'closed' || ! $q->rfq->purchaseRequest->isApproved() || ! $supplier->is_active) {
            throw new \DomainException('Select a current awarded quotation from an approved PR and active supplier.');
        }
        if ($q->valid_until->toDateString() < now('Africa/Mogadishu')->toDateString()) {
            throw new \DomainException('This awarded quotation has expired.');
        }
    }

    private function number(int $year): string
    {
        Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
        $last = PurchaseOrder::where('po_no', 'like', 'PO-'.$year.'%')->orderByDesc('po_no')->lockForUpdate()->value('po_no');
        if ($last && ! preg_match('/^PO-'.$year.'(\d{6})$/', $last, $match)) {
            throw new \DomainException('Existing annual PO numbering is incompatible.');
        }
        $next = $last ? (int) $match[1] + 1 : 1;
        if ($next > 999999) {
            throw new \DomainException('Annual PO sequence exhausted.');
        }

        return sprintf('PO-%04d%06d', $year, $next);
    }

    private function moneyLimit(BigDecimal $money): void
    {
        if ($money->isLessThan(0) || $money->isGreaterThan('9999999999999999.9999')) {
            throw new \DomainException('PO amount exceeds supported precision.');
        }
    }

    private function audit(User $user, string $action, PurchaseOrder $po, ?array $before, array $after): void
    {
        AccountingAuditLog::create(['module' => 'procurement', 'action' => $action, 'record_type' => PurchaseOrder::class, 'record_id' => $po->id, 'user_id' => $user->id, 'before_data' => $before, 'after_data' => $after]);
    }
}
