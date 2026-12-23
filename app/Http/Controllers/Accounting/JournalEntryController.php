<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class JournalEntryController extends Controller
{
    private const PERMISSION = 'accounting.journals.index';

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly JournalWorkflowService $workflow
    ) {}

    private function can(Request $request, string $action): bool
    {
        return (bool) $this->permissions->can(
            $request->user(),
            self::PERMISSION,
            $action
        );
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission for this action.',
        ], 403);
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->can($request, 'can_view')) {
            if ($request->ajax() || $request->expectsJson()) {
                return $this->denied();
            }

            abort(403);
        }

        if (!$request->ajax() && !$request->expectsJson()) {
            return view('accounting.journals.index', [
                'canCreate' => $this->can($request, 'can_create'),
                'canEdit' => $this->can($request, 'can_edit'),
                'canApprove' => $this->can($request, 'can_approve'),
                'canPost' => $this->can($request, 'can_post'),
                'canReverse' => $this->can($request, 'can_reverse'),

                'years' => FiscalYear::query()
                    ->orderByDesc('start_date')
                    ->get(['id', 'code', 'status', 'is_current']),

                'periods' => AccountingPeriod::query()
                    ->orderByDesc('start_date')
                    ->get([
                        'id', 'fiscal_year_id', 'code',
                        'name', 'start_date', 'end_date', 'status',
                    ]),

                'accounts' => Account::query()
                    ->where('is_active', true)
                    ->where('is_postable', true)
                    ->where('allow_manual_posting', true)
                    ->where('is_control_account', false)
                    ->whereDoesntHave('children')
                    ->orderBy('account_code')
                    ->get(['id', 'account_code', 'account_name']),

                'centers' => CostCenter::query()
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['id', 'code', 'name']),

                'usd' => Currency::query()
                    ->where('code', 'USD')
                    ->where('is_active', true)
                    ->first(['id', 'code']),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = JournalEntry::query()
                ->with([
                    'fiscalYear:id,code',
                    'accountingPeriod:id,code',
                ])
                ->where('source_type', 'manual');

            $total = (clone $query)->count();

            $status = $request->input('status');
            if (in_array($status, [
                'draft', 'submitted', 'approved', 'posted', 'cancelled'
            ], true)) {
                $query->where('status', $status);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where('journal_number', 'like', "%{$term}%")
                        ->orWhere('reference', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%");
                });
            }

            $filtered = (clone $query)->count();

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length : 10;

            $sort = [
                0 => 'journal_number',
                1 => 'entry_date',
                2 => 'reference',
                3 => 'description',
                4 => 'total_debit',
                5 => 'status',
            ];

            $column = $sort[
            (int) $request->input('order.0.column', 1)
            ] ?? 'entry_date';

            $direction = $request->input('order.0.dir') === 'asc'
                ? 'asc' : 'desc';

            $rows = $query
                ->orderBy($column, $direction)
                ->orderByDesc('id')
                ->skip(max(0, (int) $request->input('start', 0)))
                ->take($length)
                ->get()
                ->map(fn (JournalEntry $entry) => [
                    'id' => $entry->id,
                    'journal_number' => $entry->journal_number
                        ?? 'DRAFT-' . $entry->id,
                    'entry_date' => $entry->entry_date->format('Y-m-d'),
                    'reference' => $entry->reference,
                    'description' => $entry->description,
                    'total_debit' => $entry->total_debit,
                    'total_credit' => $entry->total_credit,
                    'status' => $entry->status,
                    'created_by' => $entry->created_by,
                    'approved_by' => $entry->approved_by,
                    'reversal_of_id' => $entry->reversal_of_id,
                ])->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('Journal listing failed', [
                'exception' => $e,
                'user_id' => $request->user()?->id,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load journals.',
            ], 500);
        }
    }

    public function show(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_view')) {
            return $this->denied();
        }

        if ($journalEntry->source_type !== 'manual') {
            return $this->denied();
        }

        $journalEntry->load('lines');

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $journalEntry->id,
                'journal_number' => $journalEntry->journal_number,
                'entry_date' => $journalEntry->entry_date->format('Y-m-d'),
                'fiscal_year_id' => $journalEntry->fiscal_year_id,
                'accounting_period_id' =>
                    $journalEntry->accounting_period_id,
                'reference' => $journalEntry->reference,
                'description' => $journalEntry->description,
                'status' => $journalEntry->status,
                'reversal_of_id' => $journalEntry->reversal_of_id,
                'total_debit' => $journalEntry->total_debit,
                'total_credit' => $journalEntry->total_credit,
                'lines' => $journalEntry->lines->map(fn ($line) => [
                    'account_id' => $line->account_id,
                    'cost_center_id' => $line->cost_center_id,
                    'description' => $line->description,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ])->values(),
            ],
        ]);
    }

    private function validatedEntry(Request $request): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'fiscal_year_id' => [
                'required', 'integer',
                Rule::exists('fiscal_years', 'id'),
            ],
            'accounting_period_id' => [
                'required', 'integer',
                Rule::exists('accounting_periods', 'id'),
            ],
            'reference' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => [
                'required', 'integer',
                Rule::exists('accounts', 'id'),
            ],
            'lines.*.cost_center_id' => [
                'nullable', 'integer',
                Rule::exists('cost_centers', 'id'),
            ],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.debit' => [
                'required', 'regex:/^\d{1,16}(\.\d{1,2})?$/',
            ],
            'lines.*.credit' => [
                'required', 'regex:/^\d{1,16}(\.\d{1,2})?$/',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the journal information.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        return $validator->validated();
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->can($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validatedEntry($request);
        if ($data instanceof JsonResponse) return $data;

        try {
            $entry = $this->workflow->create(
                $data,
                (int) $request->user()->id
            );

            return response()->json([
                'success' => true,
                'message' => 'Draft journal created successfully.',
                'id' => $entry->id,
            ], 201);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    public function update(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validatedEntry($request);
        if ($data instanceof JsonResponse) return $data;

        try {
            $this->workflow->update(
                $journalEntry,
                $data,
                (int) $request->user()->id
            );

            return response()->json([
                'success' => true,
                'message' => 'Draft journal updated successfully.',
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    public function submit(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_edit')) {
            return $this->denied();
        }

        return $this->perform(
            $request,
            fn () => $this->workflow->submit(
                $journalEntry,
                (int) $request->user()->id
            ),
            'Journal submitted for approval.'
        );
    }

    public function approve(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_approve')) {
            return $this->denied();
        }

        return $this->perform(
            $request,
            fn () => $this->workflow->approve(
                $journalEntry,
                (int) $request->user()->id
            ),
            'Journal approved successfully.'
        );
    }

    public function post(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_post')) {
            return $this->denied();
        }

        return $this->perform(
            $request,
            fn () => $this->workflow->post(
                $journalEntry,
                (int) $request->user()->id
            ),
            'Journal posted to the General Ledger.'
        );
    }

    public function cancel(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_edit')) {
            return $this->denied();
        }

        return $this->perform(
            $request,
            fn () => $this->workflow->cancel(
                $journalEntry,
                (int) $request->user()->id
            ),
            'Unposted journal cancelled.'
        );
    }

    public function reverse(
        Request $request,
        JournalEntry $journalEntry
    ): JsonResponse {
        if (!$this->can($request, 'can_reverse')) {
            return $this->denied();
        }

        $validator = Validator::make($request->all(), [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'fiscal_year_id' => [
                'required', 'integer',
                Rule::exists('fiscal_years', 'id'),
            ],
            'accounting_period_id' => [
                'required', 'integer',
                Rule::exists('accounting_periods', 'id'),
            ],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Provide a valid reversal date and reason.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        try {
            $reversal = $this->workflow->prepareReversal(
                $journalEntry,
                $validator->validated(),
                (int) $request->user()->id
            );

            return response()->json([
                'success' => true,
                'message' => 'Reversal draft created. It must be submitted, approved and posted separately.',
                'id' => $reversal->id,
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    private function perform(
        Request $request,
        callable $action,
        string $message
    ): JsonResponse {
        try {
            $action();

            return response()->json([
                'success' => true,
                'message' => $message,
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    private function failure(
        Throwable $e,
        Request $request
    ): JsonResponse {
        Log::error('Journal management operation failed', [
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        if ($e instanceof DomainException) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json([
                'success' => false,
                'message' => 'The required accounting record was not found.',
            ], 404);
        }

        if ($e instanceof \Illuminate\Database\QueryException &&
            (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return response()->json([
                'success' => false,
                'message' => 'Duplicate journal or reversal reference.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unable to process this journal. Please contact the administrator.',
        ], 500);
    }
}
