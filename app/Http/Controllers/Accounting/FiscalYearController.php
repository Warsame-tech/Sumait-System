<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\FiscalYear;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FiscalYearController extends Controller
{
    private const PERMISSION_ROUTE = 'accounting.fiscal-years.index';

    private const LOCK_NAME = 'dsh_accounting_fiscal_years';

    public function __construct(
        private readonly PermissionService $permissions
    ) {}

    private function can(Request $request, string $action): bool
    {
        return (bool) $this->permissions->can(
            $request->user(),
            self::PERMISSION_ROUTE,
            $action
        );
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
        ], 403);
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->can($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->forbidden();
            }

            abort(403);
        }

        if (!$request->ajax()) {
            return view('accounting.fiscal-years.index', [
                'canCreate' => $this->can($request, 'can_create'),
                'canEdit' => $this->can($request, 'can_edit'),
                'canApprove' => $this->can($request, 'can_approve'),
                'canPost' => $this->can($request, 'can_post'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = FiscalYear::query();

            $total = FiscalYear::query()->count();

            $status = $request->input('status');

            if (in_array($status, ['draft', 'open', 'closed'], true)) {
                $query->where('status', $status);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', '%' . $search . '%')
                        ->orWhere('name', 'like', '%' . $search . '%');
                });
            }

            $filtered = (clone $query)->count();

            $columns = [
                0 => 'code',
                1 => 'name',
                2 => 'start_date',
                3 => 'end_date',
                4 => 'status',
                5 => 'is_current',
            ];

            $column = $columns[
            (int) $request->input('order.0.column', 2)
            ] ?? 'start_date';

            $direction = strtolower(
                (string) $request->input('order.0.dir', 'desc')
            ) === 'asc' ? 'asc' : 'desc';

            $length = (int) $request->input('length', 10);

            if (!in_array($length, [10, 25, 50, 100], true)) {
                $length = 10;
            }

            $rows = $query
                ->orderBy($column, $direction)
                ->orderBy('id')
                ->skip(max(0, (int) $request->input('start', 0)))
                ->take($length)
                ->get()
                ->map(function (FiscalYear $year) {
                    return [
                        'id' => $year->id,
                        'code' => $year->code,
                        'name' => $year->name,
                        'start_date' =>
                            $year->start_date->format('Y-m-d'),
                        'end_date' =>
                            $year->end_date->format('Y-m-d'),
                        'status' => $year->status,
                        'is_current' => (bool) $year->is_current,
                        'notes' => $year->notes,
                        'opened_at' =>
                            $year->opened_at?->format('Y-m-d H:i'),
                        'closed_at' =>
                            $year->closed_at?->format('Y-m-d H:i'),
                        'can_edit_record' =>
                            $year->status === FiscalYear::STATUS_DRAFT,
                    ];
                })
                ->values()
                ->all();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('Fiscal year listing failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load fiscal years.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->can($request, 'can_create')) {
            return $this->forbidden();
        }

        $validated = $this->validateData($request);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        try {
            $year = $this->withAccountingLock(
                function () use ($validated, $request) {

                    $this->assertNoOverlap(
                        $validated['start_date'],
                        $validated['end_date']
                    );

                    $year = FiscalYear::query()->create([
                        'code' => strtoupper($validated['code']),
                        'name' => $validated['name'],
                        'start_date' => $validated['start_date'],
                        'end_date' => $validated['end_date'],
                        'notes' => $validated['notes'] ?? null,
                        'status' => FiscalYear::STATUS_DRAFT,
                        'is_current' => false,
                        'created_by' => $request->user()->id,
                        'updated_by' => $request->user()->id,
                    ]);

                    $this->recordAudit(
                        'created',
                        $year,
                        $request,
                        null
                    );

                    return $year;
                }
            );

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year created successfully.',
                'id' => $year->id,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($e, 'create', $request);
        }
    }

    public function update(
        Request $request,
        FiscalYear $fiscalYear
    ): JsonResponse {
        if (!$this->can($request, 'can_edit')) {
            return $this->forbidden();
        }

        $validated = $this->validateData(
            $request,
            $fiscalYear
        );

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        try {
            $this->withAccountingLock(
                function () use ($validated, $request, $fiscalYear) {
                    $year = FiscalYear::query()
                        ->lockForUpdate()
                        ->findOrFail($fiscalYear->id);

                    if ($year->status !== FiscalYear::STATUS_DRAFT) {
                        throw new DomainException(
                            'Only draft fiscal years can be edited.'
                        );
                    }

                    if ($this->hasFinancialReferences($year)) {
                        throw new DomainException(
                            'This fiscal year has financial references ' .
                            'and cannot be structurally edited.'
                        );
                    }

                    $this->assertNoOverlap(
                        $validated['start_date'],
                        $validated['end_date'],
                        $year->id
                    );

                    $before = $year->getAttributes();

                    $year->fill([
                        'code' => strtoupper($validated['code']),
                        'name' => $validated['name'],
                        'start_date' => $validated['start_date'],
                        'end_date' => $validated['end_date'],
                        'notes' => $validated['notes'] ?? null,
                        'updated_by' => $request->user()->id,
                    ]);

                    $year->save();

                    $this->recordAudit(
                        'updated',
                        $year,
                        $request,
                        $before
                    );
                }
            );

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year updated successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'update', $request);
        }
    }

    public function open(
        Request $request,
        FiscalYear $fiscalYear
    ): JsonResponse {
        if (!$this->can($request, 'can_approve')) {
            return $this->forbidden();
        }

        try {
            $this->withAccountingLock(
                function () use ($request, $fiscalYear) {
                    $year = FiscalYear::query()
                        ->lockForUpdate()
                        ->findOrFail($fiscalYear->id);

                    if ($year->status !== FiscalYear::STATUS_DRAFT) {
                        throw new DomainException(
                            'Only draft fiscal years may be opened.'
                        );
                    }

                    if (
                        FiscalYear::query()
                            ->where('id', '!=', $year->id)
                            ->where(function ($query) {
                                $query->where('status', 'open')
                                    ->orWhere('is_current', true);
                            })
                            ->exists()
                    ) {
                        throw new DomainException(
                            'Close the current financial year ' .
                            'before opening another.'
                        );
                    }

                    $this->assertNoOverlap(
                        $year->start_date->toDateString(),
                        $year->end_date->toDateString(),
                        $year->id
                    );

                    $before = $year->getAttributes();

                    $year->status = FiscalYear::STATUS_OPEN;
                    $year->is_current = true;
                    $year->opened_at = now();
                    $year->opened_by = $request->user()->id;
                    $year->updated_by = $request->user()->id;
                    $year->save();

                    $this->recordAudit(
                        'opened',
                        $year,
                        $request,
                        $before
                    );
                }
            );

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year opened successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'open', $request);
        }
    }

    public function close(
        Request $request,
        FiscalYear $fiscalYear
    ): JsonResponse {
        if (!$this->can($request, 'can_post')) {
            return $this->forbidden();
        }

        try {
            $this->withAccountingLock(
                function () use ($request, $fiscalYear) {
                    $year = FiscalYear::query()
                        ->lockForUpdate()
                        ->findOrFail($fiscalYear->id);

                    if ($year->status !== FiscalYear::STATUS_OPEN) {
                        throw new DomainException(
                            'Only an open fiscal year may be closed.'
                        );
                    }

                    if (!$year->is_current) {
                        throw new DomainException(
                            'The fiscal year is not marked current.'
                        );
                    }

                    if (
                        CarbonImmutable::today()->toDateString()
                        <= $year->end_date->toDateString()
                    ) {
                        throw new DomainException(
                            'The fiscal year cannot be closed ' .
                            'before its end date has passed.'
                        );
                    }

                    $this->assertReadyForClosing($year);

                    $before = $year->getAttributes();

                    $year->status = FiscalYear::STATUS_CLOSED;
                    $year->is_current = false;
                    $year->closed_at = now();
                    $year->closed_by = $request->user()->id;
                    $year->updated_by = $request->user()->id;
                    $year->save();

                    $this->recordAudit(
                        'closed',
                        $year,
                        $request,
                        $before
                    );
                }
            );

            return response()->json([
                'success' => true,
                'message' => 'Fiscal year closed successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'close', $request);
        }
    }

    private function validateData(
        Request $request,
        ?FiscalYear $year = null
    ): array|JsonResponse {
        $validator = Validator::make($request->all(), [
            'code' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('fiscal_years', 'code')
                    ->ignore($year?->id),
            ],
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
            ],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the fiscal year information.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        return $validator->validated();
    }

    private function assertNoOverlap(
        string $start,
        string $end,
        ?int $ignoreId = null
    ): void {
        $query = FiscalYear::query()
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw new DomainException(
                'The selected dates overlap another fiscal year.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DEPENDENCY CHECKS
    |--------------------------------------------------------------------------
    |
    | These checks fail safely when the required financial components
    | have not been installed. Do not silently close an incomplete year.
    |
    */

    private function hasFinancialReferences(FiscalYear $year): bool
    {
        foreach ([
                     ['accounting_periods', 'fiscal_year_id'],
                     ['journal_entries', 'fiscal_year_id'],
                     ['accounting_opening_balances', 'fiscal_year_id'],
                     ['accounting_period_closures', 'fiscal_year_id'],
                 ] as [$table, $column]) {
            if (
                Schema::hasTable($table) &&
                Schema::hasColumn($table, $column) &&
                DB::table($table)
                    ->where($column, $year->id)
                    ->exists()
            ) {
                return true;
            }
        }

        return false;
    }

    private function assertReadyForClosing(FiscalYear $year): void
    {
        if (!Schema::hasTable('accounting_periods')) {
            throw new DomainException(
                'Accounting periods must be configured ' .
                'before closing the fiscal year.'
            );
        }

        foreach ([
                     'fiscal_year_id',
                     'start_date',
                     'end_date',
                     'status',
                 ] as $column) {
            if (!Schema::hasColumn('accounting_periods', $column)) {
                throw new DomainException(
                    'Accounting period configuration is incomplete.'
                );
            }
        }

        $periods = DB::table('accounting_periods')
            ->where('fiscal_year_id', $year->id)
            ->orderBy('start_date')
            ->get();

        if ($periods->isEmpty()) {
            throw new DomainException(
                'Create and close accounting periods first.'
            );
        }

        $expectedStart = $year->start_date->toDateString();

        foreach ($periods as $period) {
            if ($period->status !== 'closed') {
                throw new DomainException(
                    'All accounting periods must be closed first.'
                );
            }

            $periodStart = CarbonImmutable::parse(
                $period->start_date
            )->toDateString();

            $periodEnd = CarbonImmutable::parse(
                $period->end_date
            )->toDateString();

            if (
                $periodStart !== $expectedStart ||
                $periodEnd < $periodStart ||
                $periodEnd > $year->end_date->toDateString()
            ) {
                throw new DomainException(
                    'Accounting periods must cover the fiscal year ' .
                    'without gaps or overlaps.'
                );
            }

            $expectedStart = CarbonImmutable::parse(
                $periodEnd
            )->addDay()->toDateString();
        }

        if (
            $expectedStart !==
            $year->end_date->copy()->addDay()->toDateString()
        ) {
            throw new DomainException(
                'Accounting periods do not cover the entire fiscal year.'
            );
        }

        if (!Schema::hasTable('journal_entries')) {
            throw new DomainException(
                'Journal management must be installed before year closing.'
            );
        }

        foreach ([
                     'fiscal_year_id',
                     'status',
                 ] as $column) {
            if (!Schema::hasColumn('journal_entries', $column)) {
                throw new DomainException(
                    'Journal entry configuration is incomplete.'
                );
            }
        }

        $unposted = DB::table('journal_entries')
            ->where('fiscal_year_id', $year->id)
            ->whereNotIn('status', ['posted', 'reversed'])
            ->exists();

        if ($unposted) {
            throw new DomainException(
                'Resolve unposted, draft or pending journals ' .
                'before closing the fiscal year.'
            );
        }

        // Future: require year-end close checklist, reconciliations,
        // trial-balance validation and closing entries.
        // This safeguard deliberately prevents premature closure.
        throw new DomainException(
            'Year-end closing checklist and financial reconciliation ' .
            'service are not yet implemented. Fiscal year remains open.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | MYSQL NAMED LOCK
    |--------------------------------------------------------------------------
    |
    | Serializes all fiscal-year structural writes to stop concurrent
    | requests from creating overlapping or multiple open years.
    |
    */

    private function withAccountingLock(callable $operation): mixed
    {
        $connection = DB::connection();
        $acquired = false;

        try {
            $result = $connection->selectOne(
                'SELECT GET_LOCK(?, 10) AS acquired',
                [self::LOCK_NAME]
            );

            if ((int) ($result->acquired ?? 0) !== 1) {
                throw new DomainException(
                    'Accounting is processing another fiscal year action. ' .
                    'Please try again.'
                );
            }

            $acquired = true;

            return $connection->transaction(
                fn () => $operation(),
                3
            );
        } finally {
            if ($acquired) {
                try {
                    $connection->selectOne(
                        'SELECT RELEASE_LOCK(?) AS released',
                        [self::LOCK_NAME]
                    );
                } catch (Throwable $e) {
                    Log::warning('Fiscal year lock release failed', [
                        'exception' => $e,
                    ]);
                }
            }
        }
    }

    private function recordAudit(
        string $action,
        FiscalYear $year,
        Request $request,
        ?array $before
    ): void {
        Log::info('Fiscal year management action', [
            'module' => 'accounting.fiscal_years',
            'action' => $action,
            'fiscal_year_id' => $year->id,
            'user_id' => $request->user()?->id,
            'before' => $before,
            'after' => $year->getAttributes(),
        ]);
    }

    private function failure(
        Throwable $e,
        string $action,
        Request $request
    ): JsonResponse {
        Log::error('Fiscal year operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        if ($e instanceof DomainException) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if (
            $e instanceof \Illuminate\Database\QueryException &&
            (int) ($e->errorInfo[1] ?? 0) === 1062
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Fiscal year code already exists.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to ' . $action .
                ' the fiscal year. Please contact the administrator.',
        ], 500);
    }
}
