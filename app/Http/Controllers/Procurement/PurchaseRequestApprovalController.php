<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Procurement\PurchaseRequestApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class PurchaseRequestApprovalController extends Controller
{
    public function __construct(private readonly PurchaseRequestApprovalService $approval) {}

    public function index(Request $request)
    {
        abort_unless($request->user() && $this->approval->can($request->user(), 'can_view'), 403);
        if (! $request->expectsJson() && ! $request->ajax() && ! $request->has('draw')) {
            return view('procurement.purchase-request-approvals.index', [
                'canApprove' => $this->approval->can($request->user(), 'can_approve'),
                'departments' => Department::whereIn('id', $this->approval->visibleTo($request->user())->select('department_id')->distinct())->orderBy('name')->get(['id', 'name']),
            ]);
        }
        $filters = Validator::make($request->all(), [
            'status' => ['nullable', Rule::in(['submitted', 'approved', 'partially_approved', 'rejected', 'cancelled'])],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'priority' => ['nullable', Rule::in(['normal', 'urgent'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('date_from'), 'after_or_equal:date_from')],
            'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
            'start' => ['nullable', 'integer', 'min:0'],
            'draw' => ['nullable', 'integer', 'min:0'],
            'search.value' => ['nullable', 'string', 'max:100'],
            'order.0.column' => ['nullable', 'integer', 'between:0,9'],
            'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ])->validate();
        try {
            $canApprove = $this->approval->can($request->user(), 'can_approve');
            $query = $this->approval->visibleTo($request->user());
            $total = (clone $query)->count();
            $summary = (clone $query)->selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status');
            $status = $request->has('status') ? ($filters['status'] ?? null) : 'submitted';
            if ($status) {
                $query->where('status', $status);
            }
            foreach (['department_id', 'priority'] as $field) {
                if (! empty($filters[$field])) {
                    $query->where($field, $filters[$field]);
                }
            }
            if (! empty($filters['date_from'])) {
                $query->whereDate('request_date', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate('request_date', '<=', $filters['date_to']);
            }
            $term = addcslashes(PurchaseRequest::normalizeAnnualReference(trim($request->input('search.value', ''))), '%_\\');
            if ($term !== '') {
                $query->where(fn ($q) => $q->where('request_no', 'like', "%{$term}%")->orWhere('legacy_request_no', 'like', "%{$term}%")
                    ->orWhereHas('department', fn ($d) => $d->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('requester', fn ($u) => $u->where('username', 'like', "%{$term}%")->orWhereHas('employee', fn ($e) => $e->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%"))));
            }
            $filtered = (clone $query)->count();
            $query->with(['department:id,name', 'requester:id,username,employee_id', 'requester.employee:id,first_name,middle_name,last_name'])
                ->withCount('items')->withSum('items as estimated_amount', DB::raw('quantity * COALESCE(estimated_unit_cost, 0)'));
            $sort = [0 => 'request_no', 1 => 'request_date', 2 => Department::select('name')->whereColumn('departments.id', 'purchase_requests.department_id'),
                3 => User::select('username')->whereColumn('users.id', 'purchase_requests.requested_by'), 4 => 'priority', 5 => 'items_count', 6 => 'estimated_amount', 7 => 'status', 8 => 'submitted_at'][(int) $request->input('order.0.column', 8)] ?? 'submitted_at';
            $rows = $query->orderBy($sort, $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')
                ->offset((int) ($filters['start'] ?? 0))->limit((int) ($filters['length'] ?? 10))->get();

            return response()->json(['draw' => (int) ($filters['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'summary' => $summary,
                'data' => $rows->map(fn ($r) => [
                    'id' => $r->id, 'request_no' => $r->request_no, 'request_date' => $r->request_date->format('Y-m-d'),
                    'department_name' => $r->department?->name ?? '—', 'requested_by_name' => $r->requester?->name ?? '—',
                    'priority' => $r->priority, 'items_count' => $r->items_count, 'estimated_amount' => $r->estimated_amount ?? '0',
                    'status' => $r->status, 'submitted_at' => $r->submitted_at?->toIso8601String(),
                    'can_review' => $this->approval->reviewBlockReason($r, $request->user(), $canApprove) === null,
                    'review_block_reason' => $this->approval->reviewBlockReason($r, $request->user(), $canApprove),
                ])]);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless($request->user() && $this->approval->can($request->user(), 'can_view'), 403);
        try {
            $record = $this->approval->visibleTo($request->user())->find($purchaseRequest->id);
            if (! $record) {
                return response()->json(['success' => false, 'message' => 'Request not found within your approval visibility scope.'], 404);
            }
            $record->load([
                'department:id,name',
                'requester:id,username,employee_id', 'requester.employee:id,first_name,middle_name,last_name',
                'approver:id,username,employee_id', 'approver.employee:id,first_name,middle_name,last_name',
                'rejecter:id,username,employee_id', 'rejecter.employee:id,first_name,middle_name,last_name',
                'canceller:id,username,employee_id', 'canceller.employee:id,first_name,middle_name,last_name',
                'items.item:id,item_code,name,unit,is_active',
            ]);

            $record->items->each(fn ($line) => $line->append('rejected_quantity'));
            $reason = $this->approval->reviewBlockReason($record, $request->user());

            return response()->json(['success' => true, 'data' => $record, 'can_review' => $reason === null, 'review_block_reason' => $reason]);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function approve(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless($request->user() && $this->approval->can($request->user(), 'can_approve'), 403);
        try {
            $status = $this->approval->approve($request->user(), $purchaseRequest->id, $request->all());

            return response()->json(['success' => true, 'status' => $status, 'message' => 'Purchase Request '.$purchaseRequest->request_no.' '.str_replace('_', ' ', $status).' successfully.']);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Please correct the approval decisions.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest)
    {
        abort_unless($request->user() && $this->approval->can($request->user(), 'can_approve'), 403);
        try {
            $this->approval->reject($request->user(), $purchaseRequest->id, $request->all());

            return response()->json(['success' => true, 'status' => 'rejected', 'message' => 'Purchase Request '.$purchaseRequest->request_no.' rejected successfully.']);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'A rejection reason is required.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    private function failure(Throwable $e)
    {
        Log::error('Purchase request approval operation failed', ['exception' => $e, 'user_id' => auth()->id()]);

        return response()->json(['success' => false, 'message' => 'The approval operation could not be completed. Please refresh and try again.'], 500);
    }
}
