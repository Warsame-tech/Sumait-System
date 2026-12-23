<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AccountingAuditLog;
use App\Models\PurchaseOrder;
use App\Models\SupplierQuotation;
use App\Services\PermissionService;
use App\Services\Procurement\PurchaseOrderWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PurchaseOrderController extends Controller
{
    public function __construct(private readonly PurchaseOrderWorkflowService $workflow) {}

    private function can(Request $r, string $ability): bool
    {
        return app(PermissionService::class)->can($r->user(), 'procurement.purchase-orders.index', $ability);
    }

    private function internalPricing(Request $r): bool
    {
        return $this->can($r,'can_create') || $this->can($r,'can_edit') || $this->can($r,'can_approve');
    }

    public function index(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
                return view('procurement.purchase-orders.index', ['canCreate' => $this->can($r, 'can_create'), 'canEdit' => $this->can($r, 'can_edit'), 'canApprove' => $this->can($r, 'can_approve')]);
            }
            $d = Validator::make($r->all(), ['status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'partially_received', 'received', 'cancelled'])], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'], 'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
            $q = PurchaseOrder::query();
            $total = $q->count();
            if ($r->filled('status')) {
                $q->where('status', $d['status']);
            }
            if ($r->filled('date_from')) {
                $q->whereDate('po_date', '>=', $d['date_from']);
            }
            if ($r->filled('date_to')) {
                $q->whereDate('po_date', '<=', $d['date_to']);
            }
            $term = trim($r->input('search.value', ''));
            if ($term !== '') {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(function ($q) use ($term) {
                    foreach (['po_no', 'quotation_no', 'pr_no', 'rfq_no', 'supplier_name', 'department_name'] as $field) {
                        $q->orWhere($field, 'like', $term);
                    }
                });
            }
            $filtered = (clone $q)->count();
            $sort = ['po_no', 'po_date', 'supplier_name', 'pr_no', 'quotation_no', 'department_name', 'total', 'status'][(int) $r->input('order.0.column', 0)] ?? 'po_no';

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'summary' => PurchaseOrder::selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status'), 'data' => $q->withCount('items')->orderBy($sort, $r->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get()]);
        });
    }

    public function show(Request $r, int $purchaseOrder)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r,$purchaseOrder) {
            $po = PurchaseOrder::with('items')->findOrFail($purchaseOrder);
            if (! $this->internalPricing($r)) { $po->items->each->withoutInternalPricing(); }
            return response()->json(['data'=>$po,'audit'=>AccountingAuditLog::where('record_type',PurchaseOrder::class)->where('record_id',$purchaseOrder)->orderBy('id')->get(['action','user_id','created_at'])]);
        });
    }

    public function store(Request $r)
    {
        return $this->save($r);
    }

    public function update(Request $r, int $purchaseOrder)
    {
        return $this->save($r, $purchaseOrder);
    }

    private function save(Request $r, ?int $id = null)
    {
        return $this->safe($r, function () use ($r, $id) {
            $po = $this->workflow->save($r->user(), $r->all(), $id);

            return response()->json(['message' => 'Purchase Order '.$po->po_no.' saved.', 'data' => ['id' => $po->id, 'po_no' => $po->po_no]], $id ? 200 : 201);
        });
    }

    public function action(Request $r, int $purchaseOrder, string $action)
    {
        return $this->safe($r, function () use ($r, $purchaseOrder, $action) {
            $po = $this->workflow->decide($r->user(), $purchaseOrder, $action, $r->all());

            return response()->json(['message' => $po->po_no.' '.str_replace('_', ' ', $po->status).'.', 'status' => $po->status]);
        });
    }

    public function quotations(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $q = SupplierQuotation::awarded()->whereDate('valid_until', '>=', now('Africa/Mogadishu')->toDateString())->whereHas('supplier', fn ($s) => $s->where('is_active', true))->whereHas('rfq', fn ($rfq) => $rfq->where('status', 'closed')->whereHas('purchaseRequest', fn ($pr) => $pr->whereIn('status', ['approved', 'partially_approved'])));
            // Correlated current allocations prevent fully ordered awards appearing in entry lookup.
            $q->whereHas('items', fn ($items) => $items->whereRaw("supplier_quotation_items.offered_quantity > COALESCE((SELECT SUM(poi.quantity) FROM purchase_order_items poi INNER JOIN purchase_orders po ON po.id = poi.purchase_order_id WHERE poi.supplier_quotation_item_id = supplier_quotation_items.id AND po.status <> 'cancelled'), 0)"));
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            $q->where(fn ($q) => $q->where('quotation_no', 'like', $term)->orWhere('supplier_name', 'like', $term)->orWhereHas('rfq', fn ($rfq) => $rfq->where('rfq_no', 'like', $term)->orWhereHas('purchaseRequest', fn ($pr) => $pr->where('request_no', 'like', $term))));
            $page = $q->with('rfq.purchaseRequest')->orderByDesc('id')->paginate(20, ['supplier_quotations.*'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($q) => ['id' => $q->id, 'text' => $q->quotation_no.' | '.$q->supplier_name.' | '.$q->rfq->purchaseRequest->request_no.' | '.$q->currency_code]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    public function quotationDetails(Request $r, int $quotation)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r, $quotation) {
            $d = Validator::make($r->all(), ['purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id']])->validate();
            $exclude = $d['purchase_order_id'] ?? null;
            if ($exclude) {
                $po = PurchaseOrder::findOrFail($exclude);
                if ($po->status !== 'draft' || $po->supplier_quotation_id !== $quotation) {
                    throw new \DomainException('Only the matching draft allocation may be excluded.');
                }
            }
            $q = SupplierQuotation::with(['supplier', 'rfq.purchaseRequest.department', 'items.rfqItem.purchaseRequestItem'])->findOrFail($quotation);
            if ($q->status !== 'awarded' || $q->active_award_rfq_id !== $q->rfq_id) {
                throw new \DomainException('Select an awarded quotation.');
            }
            foreach ($q->items as $line) {
                $line->setAttribute('allocation', $this->workflow->remaining($line, $exclude));
                if ($this->internalPricing($r)) { $line->setAttribute('default_selling_price', \App\Models\Item::whereKey($line->item_id)->value('selling_price')); }
            }

            return response()->json(['data' => $q]);
        });
    }

    private function safe(Request $r, callable $fn)
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Correct the form or filters.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Purchase Order permission is required.'], 403);
        } catch (ModelNotFoundException $e) {
            return response()->json(['message' => 'Record not found.'], 404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('Purchase Order operation failed', ['user_id' => $r->user()?->id, 'exception' => $e]);

            return response()->json(['message' => 'Unable to complete the Purchase Order operation. Refresh and try again.'],500);
        }
    }
}
