<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Services\PermissionService;
use App\Services\Procurement\RfqWorkflowService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class RfqController extends Controller
{
    public function __construct(private readonly RfqWorkflowService $workflow) {}

    private function can(Request $request, string $ability): bool
    {
        return app(PermissionService::class)->can($request->user(), 'procurement.rfqs.index', $ability);
    }

    public function index(Request $request)
    {
        abort_unless($this->can($request, 'can_view'), 403);
        if (! $request->expectsJson() && ! $request->ajax() && ! $request->has('draw')) {
            return view('procurement.rfqs.index', ['canCreate' => $this->can($request, 'can_create'), 'canEdit' => $this->can($request, 'can_edit'), 'canApprove' => $this->can($request, 'can_approve')]);
        }

        return $this->safely($request, function () use ($request) {
            $filters = Validator::make($request->all(), [
                'status' => ['nullable', Rule::in(['draft', 'issued', 'closed', 'cancelled'])], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
                'draw' => ['nullable', 'integer', 'min:0'], 'start' => ['nullable', 'integer', 'min:0'], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
                'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,7'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
            ])->validate();
            $query = Rfq::query();
            $total = $query->count();
            $summary = Rfq::selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status');
            if ($request->filled('status')) {
                $query->where('status', $filters['status']);
            }
            if ($request->filled('date_from')) {
                $query->whereDate('rfq_date', '>=', $filters['date_from']);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('rfq_date', '<=', $filters['date_to']);
            }
            $term = addcslashes(trim($request->input('search.value', '')), '%_\\');
            if ($term !== '') {
                $query->where(fn ($q) => $q->where('rfq_no', 'like', "%{$term}%")->orWhereHas('purchaseRequest', fn ($p) => $p->where('request_no', 'like', "%{$term}%")->orWhere('legacy_request_no', 'like', "%{$term}%"))->orWhereHas('invitations', fn ($s) => $s->where('supplier_name', 'like', "%{$term}%")));
            }
            $filtered = (clone $query)->count();
            $query->with('purchaseRequest:id,request_no')->withCount(['items', 'invitations']);
            $sort = [0 => 'rfq_no', 1 => 'rfq_date', 2 => PurchaseRequest::select('request_no')->whereColumn('purchase_requests.id', 'rfqs.purchase_request_id'), 3 => 'quotation_deadline', 4 => 'items_count', 5 => 'invitations_count', 6 => 'status'][(int) $request->input('order.0.column', 0)] ?? 'rfq_no';

            return response()->json(['draw' => (int) ($filters['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'summary' => $summary,
                'data' => $query->orderBy($sort, $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset((int) ($filters['start'] ?? 0))->limit((int) ($filters['length'] ?? 10))->get()->map(fn ($r) => [
                    'id' => $r->id, 'rfq_no' => $r->rfq_no, 'rfq_date' => $r->rfq_date->format('Y-m-d'), 'purchase_request_no' => $r->purchaseRequest?->request_no, 'quotation_deadline' => $r->quotation_deadline->format('Y-m-d'),
                    'items_count' => $r->items_count, 'suppliers_count' => $r->invitations_count, 'status' => $r->status,
                ])]);
        });
    }

    public function show(Request $request, int $rfq)
    {
        abort_unless($this->can($request, 'can_view'), 403);

        return $this->safely($request, function () use ($rfq) {
            $record = Rfq::with(['purchaseRequest:id,request_no,status', 'items', 'invitations', 'creator:id,username', 'issuer:id,username', 'closer:id,username', 'canceller:id,username'])->findOrFail($rfq);

            return response()->json(['success' => true, 'data' => $record]);
        });
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $rfq)
    {
        return $this->save($request, $rfq);
    }

    private function save(Request $request, ?int $id = null)
    {
        abort_unless($this->can($request, $id ? 'can_edit' : 'can_create'), 403);

        return $this->safely($request, function () use ($request, $id) {
            $data = Validator::make($request->all(), [
                'rfq_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9999-12-31'],
                'quotation_deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:rfq_date'],
                'purchase_request_id' => ['required', 'integer', 'exists:purchase_requests,id'], 'remarks' => ['nullable', 'string', 'max:5000'],
                'supplier_ids' => ['required', 'array', 'min:1', 'max:100'], 'supplier_ids.*' => ['required', 'integer', 'distinct', 'exists:suppliers,id'],
                'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.purchase_request_item_id' => ['required', 'integer', 'distinct'],
                'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999999.999', 'decimal:0,3'], 'items.*.remarks' => ['nullable', 'string', 'max:2000'],
                'rfq_no' => ['prohibited'], 'status' => ['prohibited'],
            ])->validate();
            $record = $this->workflow->save($request->user(), $data, $id);

            return response()->json(['success' => true, 'message' => 'RFQ '.$record->rfq_no.' saved as Draft.', 'data' => ['id' => $record->id, 'rfq_no' => $record->rfq_no]], $id ? 200 : 201);
        });
    }

    public function issue(Request $request, int $rfq)
    {
        return $this->transition($request, $rfq, 'issue');
    }

    public function close(Request $request, int $rfq)
    {
        return $this->transition($request, $rfq, 'close');
    }

    public function cancel(Request $request, int $rfq)
    {
        return $this->transition($request, $rfq, 'cancel');
    }

    private function transition(Request $request, int $id, string $action)
    {
        abort_unless($this->can($request, 'can_view'), 403);

        return $this->safely($request, function () use ($request, $id, $action) {
            $data = Validator::make($request->all(), ['reason' => [$action === 'cancel' ? 'required' : 'nullable', 'string', 'max:5000']])->validate();
            $record = $this->workflow->transition($request->user(), $id, $action, $data['reason'] ?? null);

            return response()->json(['success' => true, 'status' => $record->status, 'message' => 'RFQ '.$record->rfq_no.' '.ucfirst($record->status).'.']);
        });
    }

    public function purchaseRequests(Request $request)
    {
        abort_unless($this->can($request, 'can_view'), 403);

        return $this->safely($request, function () use ($request) {
            $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'rfq_id' => ['nullable', 'integer', 'exists:rfqs,id']])->validate();
            $exclude = $data['rfq_id'] ?? null;
            if ($exclude && Rfq::findOrFail($exclude)->status !== 'draft') {
                throw new \DomainException('Only draft RFQs can be edited.');
            }
            $term = '%'.addcslashes(PurchaseRequest::normalizeAnnualReference(trim($data['q'] ?? '')), '%_\\').'%';
            $query = PurchaseRequest::whereIn('status', ['approved', 'partially_approved'])
                ->whereHas('items', function ($q) use ($exclude) {
                    $q->where('approved_quantity', '>', 0)->whereColumn('approved_quantity', '<=', 'quantity')
                        ->whereRaw('purchase_request_items.approved_quantity > (SELECT COALESCE(SUM(ri.quantity),0) FROM rfq_items ri JOIN rfqs r ON r.id=ri.rfq_id WHERE ri.purchase_request_item_id=purchase_request_items.id AND r.status IN (?,?,?)'.($exclude ? ' AND r.id != ?' : '').')', array_merge(RfqWorkflowService::COMMITTED_STATUSES, $exclude ? [$exclude] : []));
                })
                ->with(['department:id,name', 'requester:id,username,employee_id', 'requester.employee:id,first_name,middle_name,last_name'])
                ->withCount('items')->withSum('items as estimated_total_value', DB::raw('quantity * COALESCE(estimated_unit_cost,0)'));
            $query->where(function ($q) use ($term) {
                $q->where('request_no', 'like', $term)->orWhere('legacy_request_no', 'like', $term)
                    ->orWhereHas('department', fn ($d) => $d->where('name', 'like', $term))
                    ->orWhereHas('requester', fn ($u) => $u->where('username', 'like', $term)->orWhereHas('employee', fn ($e) => $e->where('first_name', 'like', $term)->orWhere('middle_name', 'like', $term)->orWhere('last_name', 'like', $term)))
                    ->orWhereRaw('CAST((SELECT COUNT(*) FROM purchase_request_items pi WHERE pi.purchase_request_id=purchase_requests.id) AS CHAR) LIKE ?', [$term])
                    ->orWhereRaw('CAST((SELECT COALESCE(SUM(pi.quantity * COALESCE(pi.estimated_unit_cost,0)),0) FROM purchase_request_items pi WHERE pi.purchase_request_id=purchase_requests.id) AS CHAR) LIKE ?', [$term]);
            });
            $page = $query->orderByDesc('id')->paginate(20, ['purchase_requests.*'], 'page', $data['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($r) => $this->prDetails($r)), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    public function approvedItems(Request $request, int $purchaseRequest)
    {
        abort_unless($this->can($request, 'can_view'), 403);

        return $this->safely($request, function () use ($request, $purchaseRequest) {
            $data = Validator::make($request->all(), ['rfq_id' => ['nullable', 'integer', 'exists:rfqs,id']])->validate();
            $parent = PurchaseRequest::with(['department:id,name', 'requester:id,username,employee_id', 'requester.employee:id,first_name,middle_name,last_name'])->withCount('items')->withSum('items as estimated_total_value', DB::raw('quantity * COALESCE(estimated_unit_cost,0)'))->findOrFail($purchaseRequest);
            if (! $parent->isApproved()) {
                throw new \DomainException('This Purchase Request is not approved.');
            }
            $exclude = $data['rfq_id'] ?? null;
            if ($exclude) {
                $rfq = Rfq::findOrFail($exclude);
                if ($rfq->status !== 'draft') {
                    throw new \DomainException('Only draft RFQ quantities can be edited.');
                }
            }
            $lines = PurchaseRequestItem::where('purchase_request_id', $parent->id)->eligibleForPurchaseOrder()->with('item')->orderBy('id')->get();
            $committed = $this->workflow->committed($lines->pluck('id')->all(), $exclude);

            return response()->json(['success' => true, 'purchase_request' => $this->prDetails($parent),
                'items' => $lines->map(function ($l) use ($committed) {
                    $available = BigDecimal::of($l->approved_quantity)->minus($committed[$l->id] ?? '0');

                    return [
                        'purchase_request_item_id' => $l->id, 'item_code' => $l->item?->item_code, 'item_name' => $l->item?->name, 'unit' => $l->item?->unit,
                        'estimated_unit_cost' => $l->estimated_unit_cost, 'approved_estimated_total' => (string) BigDecimal::of($l->approved_quantity)->multipliedBy($l->estimated_unit_cost ?? '0')->toScale(4, RoundingMode::HALF_UP),
                        'approved_quantity' => $l->approved_quantity, 'committed_quantity' => (string) BigDecimal::of($committed[$l->id] ?? '0')->toScale(3), 'available_quantity' => (string) ($available->isLessThan(0) ? BigDecimal::zero() : $available)->toScale(3),
                    ];
                })]);
        });
    }

    public function suppliers(Request $request)
    {
        abort_unless($this->can($request, 'can_view'), 403);

        return $this->safely($request, function () use ($request) {
            $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $term = '%'.addcslashes($data['q'] ?? '', '%_\\').'%';
            $page = Supplier::active()->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('supplier_code', 'like', $term))->orderBy('name')->paginate(20, ['id', 'supplier_code', 'name'], 'page', $data['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($s) => ['id' => $s->id, 'text' => $s->supplier_code.' â€” '.$s->name]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    private function prDetails(PurchaseRequest $record): array
    {
        $department = $record->department?->name ?? '—';
        $count = (int) $record->items_count;
        $amount = number_format((float) ($record->estimated_total_value ?? 0), 2, '.', '');

        return ['id' => $record->id, 'text' => $record->request_no.' | '.$department.' | '.$count.' '.($count === 1 ? 'Item' : 'Items').' | $'.$amount,
            'request_no' => $record->request_no, 'request_date' => $record->request_date->format('Y-m-d'), 'department' => $department,
            'requester' => $record->requester?->name ?? '—', 'items_count' => $count, 'estimated_total' => $amount];
    }

    private function safely(Request $request, callable $operation)
    {
        try {
            return $operation();
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Please correct the form or filters.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException $e) {
            return response()->json(['success' => false, 'message' => 'You do not have permission for this RFQ operation.'], 403);
        } catch (ModelNotFoundException $e) {
            return response()->json(['success' => false, 'message' => 'The requested record was not found.'], 404);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('RFQ operation failed', ['user_id' => $request->user()?->id, 'exception' => $e]);

            return response()->json(['success' => false, 'message' => 'The RFQ operation could not be completed. Please refresh and try again.'],500);
        }
    }
}
