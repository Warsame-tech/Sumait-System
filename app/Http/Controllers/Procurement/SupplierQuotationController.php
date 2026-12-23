<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AccountingAuditLog;
use App\Models\Currency;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Services\PermissionService;
use App\Services\Procurement\QuotationWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupplierQuotationController extends Controller
{
    public function __construct(private readonly QuotationWorkflowService $workflow) {}

    private function can(Request $r, string $ability): bool
    {
        return app(PermissionService::class)->can($r->user(), 'procurement.quotations.index', $ability);
    }

    public function index(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
                return view('procurement.quotations.index', ['canCreate' => $this->can($r, 'can_create'), 'canEdit' => $this->can($r, 'can_edit'), 'canApprove' => $this->can($r, 'can_approve'), 'currencies' => Currency::active()->orderBy('code')->get(['code', 'name'])]);
            }
            $d = Validator::make($r->all(), ['status' => ['nullable', Rule::in(['draft', 'submitted', 'evaluated', 'awarded', 'rejected', 'cancelled'])], 'rfq_id' => ['nullable', 'integer', 'exists:rfqs,id'], 'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'], 'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
            $q = SupplierQuotation::query();
            $total = $q->count();
            $summary = SupplierQuotation::selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status');
            foreach (['status', 'rfq_id', 'supplier_id'] as $f) {
                if ($r->filled($f)) {
                    $q->where($f, $d[$f]);
                }
            }
            if ($r->filled('date_from')) {
                $q->whereDate('quotation_date', '>=', $d['date_from']);
            }if ($r->filled('date_to')) {
                $q->whereDate('quotation_date', '<=', $d['date_to']);
            }
            $term = '%'.addcslashes(trim($r->input('search.value', '')), '%_\\').'%';
            if ($term !== '%%') {
                $q->where(fn ($q) => $q->where('quotation_no', 'like', $term)->orWhere('supplier_reference', 'like', $term)->orWhere('supplier_name', 'like', $term)->orWhereHas('rfq', fn ($r) => $r->where('rfq_no', 'like', $term)));
            }
            $filtered = (clone $q)->count();
            $sort = [0 => 'quotation_no', 1 => Rfq::select('rfq_no')->whereColumn('rfqs.id', 'supplier_quotations.rfq_id'), 2 => 'supplier_name', 3 => 'quotation_date', 4 => 'valid_until', 5 => 'total', 6 => 'currency_code', 7 => 'status'][(int) $r->input('order.0.column', 0)] ?? 'quotation_no';

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'summary' => $summary, 'data' => $q->with('rfq:id,rfq_no,status')->orderBy($sort, $r->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset((int) ($d['start'] ?? 0))->limit((int) ($d['length'] ?? 10))->get(['supplier_quotations.id', 'quotation_no', 'rfq_id', 'supplier_name', 'supplier_reference', 'quotation_date', 'valid_until', 'total', 'currency_code', 'status'])]);
        });
    }

    public function show(Request $r, int $quotation)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($quotation) {
            $q = SupplierQuotation::with(['rfq:id,rfq_no,status', 'items.rfqItem', 'supplier:id,supplier_code,name', 'creator:id,username', 'submitter:id,username', 'evaluator:id,username', 'awarder:id,username'])->findOrFail($quotation);

            return response()->json(['success' => true, 'data' => $q, 'audit' => AccountingAuditLog::where('module', 'procurement')->where('record_type', SupplierQuotation::class)->where('record_id', $quotation)->orderBy('id')->get(['action', 'user_id', 'created_at', 'after_data'])]);
        });
    }

    public function store(Request $r)
    {
        abort_unless($this->can($r, 'can_create'), 403);

        return $this->save($r);
    }

    public function update(Request $r, int $quotation)
    {
        abort_unless($this->can($r, 'can_edit'), 403);

        return $this->save($r, $quotation);
    }

    private function save(Request $r, ?int $id = null)
    {
        return $this->safe($r, function () use ($r, $id) {
            $q = $this->workflow->save($r->user(), $r->all(), $id);

            return response()->json(['success' => true, 'message' => 'Quotation '.$q->quotation_no.' saved.', 'data' => ['id' => $q->id, 'quotation_no' => $q->quotation_no]], $id ? 200 : 201);
        });
    }

    public function action(Request $r, int $quotation, string $action)
    {
        abort_unless($this->can($r, in_array($action, ['submit', 'cancel'], true) ? 'can_edit' : 'can_approve'), 403);

        return $this->safe($r, function () use ($r, $quotation, $action) {
            $q = $this->workflow->decide($r->user(), $quotation, $action, $r->all());

            return response()->json(['success' => true, 'message' => 'Quotation '.$q->quotation_no.' '.ucfirst($q->status).'.', 'status' => $q->status]);
        });
    }

    public function rfqAction(Request $r, int $rfq, string $action)
    {
        abort_unless($this->can($r, 'can_approve'), 403);

        return $this->safe($r, function () use ($r, $rfq, $action) {
            $d = Validator::make($r->all(), ['reason' => ['required', 'string', 'max:5000']])->validate();
            $q = $this->workflow->rfqAction($r->user(), $rfq, $action, $d['reason']);

            return response()->json(['success' => true, 'message' => 'RFQ '.$q->rfq_no.' '.($action === 'reopen' ? 'reopened.' : 'recorded as No Award; reservations released.'), 'status' => $q->status]);
        });
    }

    public function rfqs(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'mode' => ['nullable', Rule::in(['entry', 'all'])]])->validate();
            $q = Rfq::with(['purchaseRequest.department', 'invitations'])->withCount('items');
            if (($d['mode'] ?? 'entry') === 'entry') {
                $q->where('status', 'issued');
            }
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            $q->where(function ($query) use ($term) {
                $query->where('rfq_no', 'like', $term)
                    ->orWhereHas('purchaseRequest', fn ($pr) => $pr->where('request_no', 'like', $term)->orWhere('legacy_request_no', 'like', $term))
                    ->orWhereHas('purchaseRequest.department', fn ($department) => $department->where('name', 'like', $term))
                    ->orWhereHas('invitations', fn ($supplier) => $supplier->where('supplier_name', 'like', $term)->orWhere('supplier_code', 'like', $term));
            });
            $page = $q->orderByDesc('id')->paginate(20, ['rfqs.*'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($rfq) => [
                'id' => $rfq->id,
                'text' => implode(' | ', [$rfq->rfq_no, $rfq->purchaseRequest?->request_no ?? '—', $rfq->purchaseRequest?->department?->name ?? '—', $rfq->invitations->pluck('supplier_name')->implode(', '), $rfq->items_count.' Items', $rfq->quotation_deadline->toDateString()]),
            ]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    public function rfqDetails(Request $r, int $rfq)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($rfq) {
            $q = Rfq::with(['purchaseRequest.department', 'items', 'invitations.supplier:id,name,is_active,payment_terms_days,currency_code'])->findOrFail($rfq);
            $outcome = $q->status === 'cancelled' && str_starts_with($q->cancellation_reason ?? '', 'No Award:') ? 'No Award' : (SupplierQuotation::awarded()->where('rfq_id', $rfq)->exists() ? 'Awarded' : ($q->status === 'closed' ? 'Closed — No Award Selected' : 'Collection '.ucfirst($q->status)));

            return response()->json(['success' => true, 'data' => $q, 'outcome' => $outcome, 'has_active_award' => SupplierQuotation::awarded()->where('rfq_id', $rfq)->exists(), 'audit' => AccountingAuditLog::where('module', 'procurement')->where('record_type', Rfq::class)->where('record_id', $rfq)->orderBy('id')->get(['action', 'user_id', 'created_at', 'after_data'])]);
        });
    }

    public function comparison(Request $r, int $rfq)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, fn () => response()->json(['success' => true, ...$this->workflow->comparison($rfq)]));
    }

    public function suppliers(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $page = Supplier::where('name', 'like', '%'.addcslashes($d['q'] ?? '', '%_\\').'%')->orderBy('name')->paginate(20, ['id', 'supplier_code', 'name'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($s) => ['id' => $s->id, 'text' => $s->supplier_code.' — '.$s->name]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    private function safe(Request $r, callable $fn)
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Please correct the form or filters.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException $e) {
            return response()->json(['message' => 'Permission is required for this operation.'], 403);
        } catch (ModelNotFoundException $e) {
            return response()->json(['message' => 'Record not found.'], 404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('Supplier quotation operation failed', ['user_id' => $r->user()?->id, 'exception' => $e]);

            return response()->json(['message' => 'The quotation operation could not be completed. Refresh and try again.'], 500);
        }
    }
}
