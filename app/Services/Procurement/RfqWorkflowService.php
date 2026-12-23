<?php

namespace App\Services\Procurement;

use App\Models\Menu;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Rfq;
use App\Models\RfqItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PermissionService;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RfqWorkflowService
{
    /** Drafts reserve quantities too; Closed retains its sourcing commitment. Cancellation releases it. */
    public const COMMITTED_STATUSES = ['draft', 'issued', 'closed'];

    public function save(User $actor, array $data, ?int $id = null): Rfq
    {
        $this->authorize($actor, $id ? 'can_edit' : 'can_create');
        $record = DB::transaction(function () use ($actor, $data, $id) {
            $number = $id ? null : $this->number((int) substr($data['rfq_date'], 0, 4));
            [$rfq,$pr] = $this->lockContext($id, (int) $data['purchase_request_id']);
            if ($rfq && $rfq->status !== 'draft') {
                throw new \DomainException('Only draft RFQs can be edited.');
            }
            if ($rfq && $rfq->rfq_date->format('Y') !== substr($data['rfq_date'], 0, 4)) {
                throw new \DomainException('The RFQ numbering year cannot change.');
            }
            if ($data['rfq_date'] < $pr->request_date->toDateString()) {
                throw new \DomainException('The RFQ date cannot precede the Purchase Request date.');
            }
            if ($data['rfq_date'] < now('Africa/Mogadishu')->toDateString() && $rfq?->rfq_date->toDateString() !== $data['rfq_date']) {
                $this->authorize($actor, 'can_approve');
            }
            $suppliers = Supplier::whereIn('id', $data['supplier_ids'])->orderBy('id')->lockForUpdate()->get();
            if ($suppliers->count() !== count($data['supplier_ids']) || $suppliers->contains(fn ($s) => ! $s->is_active)) {
                throw new \DomainException('Select active suppliers before saving this RFQ.');
            }
            $lines = $this->validateQuantities($pr, $data['items'], $id);
            $rfq ??= new Rfq(['rfq_no' => $number, 'status' => 'draft', 'created_by' => $actor->id]);
            $rfq->fill(['purchase_request_id' => $pr->id, 'rfq_date' => $data['rfq_date'], 'quotation_deadline' => $data['quotation_deadline'], 'remarks' => $data['remarks'] ?? null, 'updated_by' => $actor->id])->save();
            $rfq->items()->delete();
            $rfq->invitations()->delete();
            foreach ($data['items'] as $input) {
                $line = $lines[$input['purchase_request_item_id']];
                $rfq->items()->create(['purchase_request_item_id' => $line->id, 'item_id' => $line->item_id, 'item_code' => $line->item->item_code, 'item_name' => $line->item->name, 'unit' => $line->item->unit, 'quantity' => $input['quantity'], 'remarks' => $input['remarks'] ?? null]);
            }
            foreach ($suppliers as $s) {
                $rfq->invitations()->create(['supplier_id' => $s->id, 'supplier_code' => $s->supplier_code, 'supplier_name' => $s->name, 'contact_person' => $s->contact_person, 'phone' => $s->phone, 'email' => $s->email, 'address' => $s->address]);
            }

            return $rfq;
        }, 5);
        Log::info('RFQ draft saved', ['rfq_id' => $record->id, 'user_id' => $actor->id]);

        return $record;
    }

    public function transition(User $actor, int $id, string $action, ?string $reason = null): Rfq
    {
        $record = DB::transaction(function () use ($actor, $id, $action, $reason) {
            $hint = Rfq::findOrFail($id);
            [$rfq,$pr] = $this->lockContext($id, $hint->purchase_request_id);
            $this->authorize($actor, $action === 'cancel' && $rfq->status === 'draft' ? 'can_edit' : 'can_approve');
            if ($action === 'issue') {
                if ($rfq->status !== 'draft') {
                    throw new \DomainException('Only draft RFQs can be issued.');
                }
                if ($rfq->quotation_deadline->toDateString() < now('Africa/Mogadishu')->toDateString()) {
                    throw new \DomainException('Update the quotation deadline before issuing this RFQ.');
                }
                if ($rfq->rfq_date->toDateString() > now('Africa/Mogadishu')->toDateString()) {
                    throw new \DomainException('A future-dated RFQ cannot be issued yet.');
                }
                $lines = $rfq->items()->get();
                if ($lines->isEmpty()) {
                    throw new \DomainException('Add at least one approved item before issuance.');
                }
                $this->validateQuantities($pr, $lines->map(fn ($l) => ['purchase_request_item_id' => $l->purchase_request_item_id, 'quantity' => $l->quantity])->all(), $rfq->id);
                $ids = $rfq->invitations()->pluck('supplier_id');
                $suppliers = Supplier::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                if ($ids->isEmpty() || $suppliers->count() !== $ids->count() || $suppliers->contains(fn ($s) => ! $s->is_active)) {
                    throw new \DomainException('Every selected supplier must be active before issuance.');
                }
                $rfq->fill(['status' => 'issued', 'issued_by' => $actor->id, 'issued_at' => now()]);
            } elseif ($action === 'close') {
                if ($rfq->status !== 'issued') {
                    throw new \DomainException('Only issued RFQs can be closed.');
                }
                $rfq->fill(['status' => 'closed', 'closed_by' => $actor->id, 'closed_at' => now()]);
            } elseif ($action === 'cancel') {
                if (! in_array($rfq->status, ['draft', 'issued'], true)) {
                    throw new \DomainException('Only draft or issued RFQs can be cancelled.');
                }
                if (trim((string) $reason) === '') {
                    throw new \DomainException('A cancellation reason is required.');
                }
                $rfq->fill(['status' => 'cancelled', 'cancelled_by' => $actor->id, 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            } else {
                throw new \DomainException('Invalid RFQ operation.');
            }
            $rfq->updated_by = $actor->id;
            $rfq->save();

            return $rfq;
        }, 5);
        Log::info('RFQ state changed', ['rfq_id' => $id, 'action' => $action, 'user_id' => $actor->id]);

        return $record;
    }

    private function lockContext(?int $id, int $newPr): array
    {
        $hint = $id ? Rfq::findOrFail($id) : null;
        $ids = array_values(array_unique(array_filter([$hint?->purchase_request_id, $newPr])));
        sort($ids);
        $parents = PurchaseRequest::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $rfq = $id ? Rfq::lockForUpdate()->findOrFail($id) : null;
        if ($rfq && $rfq->purchase_request_id !== $hint->purchase_request_id) {
            throw new \DomainException('This RFQ changed while loading. Refresh before saving.');
        }
        $pr = $parents->get($newPr);
        if (! $pr) {
            throw new \DomainException('Purchase request not found.');
        }

        return [$rfq, $pr];
    }

    private function validateQuantities(PurchaseRequest $pr, array $input, ?int $exclude): Collection
    {
        if (! $pr->isApproved()) {
            throw new \DomainException('Select an approved or partially approved Purchase Request.');
        }
        $lines = PurchaseRequestItem::where('purchase_request_id', $pr->id)->orderBy('id')->lockForUpdate()->get();
        $committed = $this->committed($lines->pluck('id')->all(), $exclude, true);
        $lines->load('item');
        $keyed = $lines->keyBy('id');
        foreach ($input as $row) {
            $line = $keyed->get($row['purchase_request_item_id']);
            if (! $line || ! $line->item || $line->approved_quantity === null || BigDecimal::of($line->approved_quantity)->isLessThanOrEqualTo(0)) {
                throw new \DomainException('RFQ lines must belong to the selected PR and have a positive approved quantity.');
            }
            $available = BigDecimal::of($line->approved_quantity)->minus($committed[$line->id] ?? '0');
            $quantity = BigDecimal::of($row['quantity']);
            if ($quantity->isLessThanOrEqualTo(0) || $quantity->isGreaterThan($available)) {
                throw new \DomainException('Requested RFQ quantity exceeds the remaining approved quantity for '.$line->item->name.'. Refresh the PR allocation.');
            }
        }

return $keyed;
    }

    public function committed(array $lineIds, ?int $exclude = null, bool $lock = false): array
    {
        $query = RfqItem::join('rfqs', 'rfqs.id', '=', 'rfq_items.rfq_id')->whereIn('rfq_items.purchase_request_item_id', $lineIds)->whereIn('rfqs.status', self::COMMITTED_STATUSES);
        if ($exclude) {
            $query->where('rfqs.id', '!=', $exclude);
        }
        if ($lock) {
            $query->lockForUpdate();
        }
        $result = [];
        foreach ($query->get(['rfq_items.purchase_request_item_id', 'rfq_items.quantity']) as $row) {
            $result[$row->purchase_request_item_id] = (string) BigDecimal::of($result[$row->purchase_request_item_id] ?? '0')->plus($row->quantity);
        }

        return $result;
    }

    private function number(int $year): string
    {
        if ($year < 1000 || $year > 9999) {
            throw new \DomainException('Invalid RFQ numbering year.');
        }
        // A single existing Procurement menu row serializes all RFQ allocations; no extra sequence table.
        Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
        $last = Rfq::where('rfq_no', 'like', 'RFQ-'.$year.'%')->orderByDesc('rfq_no')->lockForUpdate()->value('rfq_no');
        if ($last && ! preg_match('/^RFQ-'.$year.'(\d{6})$/', $last, $match)) {
            throw new \DomainException('An RFQ number is incompatible with the annual format.');
        }
        $sequence = $last ? (int) $match[1] + 1 : 1;
        if ($sequence > 999999) {
            throw new \DomainException('The annual RFQ sequence is exhausted.');
        }

        return sprintf('RFQ-%04d%06d', $year, $sequence);
    }

    private function authorize(User $actor,string $ability): void
    {
        if (! app(PermissionService::class)->can($actor,'procurement.rfqs.index',$ability)) {
            throw new AuthorizationException('You do not have permission for this RFQ operation.');
        }
    }
}
