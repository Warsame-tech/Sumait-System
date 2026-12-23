<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AccountingPeriod;
use App\Models\FiscalYear;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AccountingPeriodController extends Controller
{
    private const PERMISSION = 'accounting.periods.index';

    // Use the same lock as FiscalYearController.
    private const LOCK = 'dsh_accounting_fiscal_years';

    public function __construct(
        private readonly PermissionService $permissions
    ) {}

    private function can(Request $request, string $action): bool
    {
        return (bool) $this->permissions->can(
            $request->user(),
            self::PERMISSION,
            $action
        );
    }

    private function forbidden(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission.',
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
            return view('accounting.periods.index', [
                'fiscalYears' => FiscalYear::query()
                    ->orderByDesc('start_date')
                    ->get(['id', 'code', 'name', 'status']),
                'canCreate' => $this->can($request, 'can_create'),
                'canEdit' => $this->can($request, 'can_edit'),
                'canApprove' => $this->can($request, 'can_approve'),
                'canPost' => $this->can($request, 'can_post'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = AccountingPeriod::query()
                ->with('fiscalYear:id,code,name,status');

            $total = AccountingPeriod::query()->count();

            if (
                ctype_digit((string) $request->input('fiscal_year_id'))
                && (int) $request->input('fiscal_year_id') > 0
            ) {
                $query->where(
                    'fiscal_year_id',
                    (int) $request->input('fiscal_year_id')
                );
            }

            if (in_array(
                $request->input('status'),
                ['draft', 'open', 'closed'],
                true
            )) {
                $query->where('status', $request->input('status'));
            }

            $search = trim((string) $request->input('search.value', ''));

            if ($search !== '') {
                $search = mb_substr($search, 0, 100);
                $search = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($search) {
                    $q->where('code', 'like', '%' . $search . '%')
                        ->orWhere('name', 'like', '%' . $search . '%');
                });
            }

            $filtered = (clone $query)->count();

            $columns = [
                0 => 'code',
                1 => 'name',
                2 => 'fiscal_year_id',
                3 => 'period_number',
                4 => 'start_date',
                5 => 'end_date',
                6 => 'status',
            ];

            $column = $columns[
            (int) $request->input('order.0.column', 4)
            ] ?? 'start_date';

            $direction = $request->input('order.0.dir') === 'asc'
                ? 'asc' : 'desc';

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length : 10;

            $rows = $query
                ->orderBy($column, $direction)
                ->orderBy('id')
                ->skip(max(0, (int) $request->input('start', 0)))
                ->take($length)
                ->get()
                ->map(fn (AccountingPeriod $period) => [
                    'id' => $period->id,
                    'fiscal_year_id' => $period->fiscal_year_id,
                    'fiscal_year' => $period->fiscalYear?->code,
                    'fiscal_year_status' =>
                        $period->fiscalYear?->status,
                    'period_number' => $period->period_number,
                    'code' => $period->code,
                    'name' => $period->name,
                    'start_date' =>
                        $period->start_date->format('Y-m-d'),
                    'end_date' =>
                        $period->end_date->format('Y-m-d'),
                    'status' => $period->status,
                    'notes' => $period->notes,
                    'opened_at' =>
                        $period->opened_at?->format('Y-m-d H:i'),
                    'closed_at' =>
                        $period->closed_at?->format('Y-m-d H:i'),
                ])
                ->values()
                ->all();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('Accounting period listing failed', [
                'exception' => $e,
                'user_id' => $request->user()?->id,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load accounting periods.',
            ], 500);
        }
    }

    private function validatePeriod(
        Request $request,
        ?AccountingPeriod $period = null
    ): array|JsonResponse {
        $validator = Validator::make($request->all(), [
            'fiscal_year_id' => [
                'required', 'integer',
                Rule::exists('fiscal_years', 'id'),
            ],
            'period_number' => [
                'required', 'integer', 'min:1', 'max:366',
                Rule::unique('accounting_periods', 'period_number')
                    ->where(
                        'fiscal_year_id',
                        $request->input('fiscal_year_id')
                    )
                    ->ignore($period?->id),
            ],
            'code' => [
                'required', 'string', 'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('accounting_periods', 'code')
                    ->ignore($period?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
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
                'message' => 'Please correct the accounting period.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        return $validator->validated();
    }

    private function assertValidDates(
        array $data,
        ?int $ignoreId = null
    ): void {
        $year = FiscalYear::query()
            ->lockForUpdate()
            ->findOrFail($data['fiscal_year_id']);

        if ($year->status === FiscalYear::STATUS_CLOSED) {
            throw new DomainException(
                'Cannot modify periods in a closed fiscal year.'
            );
        }

        $start = $data['start_date'];
        $end = $data['end_date'];

        if (
            $start < $year->start_date->toDateString()
            || $end > $year->end_date->toDateString()
        ) {
            throw new DomainException(
                'Accounting period dates must fall inside the fiscal year.'
            );
        }

        $query = AccountingPeriod::query()
            ->where('fiscal_year_id', $year->id)
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            throw new DomainException(
                'Period dates overlap an existing accounting period.'
            );
        }

        /*
         * Period numbers must reflect chronological order.
         * This also prevents later editing from rearranging
         * the sequence incorrectly.
         */
        $prior = AccountingPeriod::query()
            ->where('fiscal_year_id', $year->id)
            ->where('period_number', '<', $data['period_number']);

        $next = AccountingPeriod::query()
            ->where('fiscal_year_id', $year->id)
            ->where('period_number', '>', $data['period_number']);

        if ($ignoreId !== null) {
            $prior->where('id', '!=', $ignoreId);
            $next->where('id', '!=', $ignoreId);
        }

        if ($prior->whereDate('end_date', '>=', $start)->exists()) {
            throw new DomainException(
                'Period number conflicts with chronological order.'
            );
        }

        if ($next->whereDate('start_date', '<=', $end)->exists()) {
            throw new DomainException(
                'Period number conflicts with chronological order.'
            );
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->can($request, 'can_create')) {
            return $this->forbidden();
        }

        $data = $this->validatePeriod($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $period = $this->locked(function () use ($data, $request) {
                $this->assertValidDates($data);

                $period = AccountingPeriod::query()->create([
                    ...$data,
                    'code' => strtoupper($data['code']),
                    'status' => AccountingPeriod::STATUS_DRAFT,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                $this->audit('created', $period, $request);

                return $period;
            });

            return response()->json([
                'success' => true,
                'message' => 'Accounting period created successfully.',
                'id' => $period->id,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($e, 'create', $request);
        }
    }

    public function update(
        Request $request,
        AccountingPeriod $accountingPeriod
    ): JsonResponse {
        if (!$this->can($request, 'can_edit')) {
            return $this->forbidden();
        }

        $data = $this->validatePeriod($request, $accountingPeriod);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $this->locked(function () use (
                $accountingPeriod, $data, $request
            ) {
                $period = AccountingPeriod::query()
                    ->lockForUpdate()
                    ->findOrFail($accountingPeriod->id);

                if ($period->status !== AccountingPeriod::STATUS_DRAFT) {
                    throw new DomainException(
                        'Only draft accounting periods can be edited.'
                    );
                }

                if ($this->hasJournalReferences($period)) {
                    throw new DomainException(
                        'Period has journal references and cannot be edited.'
                    );
                }

                $this->assertValidDates($data, $period->id);

                $period->fill([
                    ...$data,
                    'code' => strtoupper($data['code']),
                    'updated_by' => $request->user()->id,
                ]);

                $period->save();
                $this->audit('updated', $period, $request);
            });

            return response()->json([
                'success' => true,
                'message' => 'Accounting period updated successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'update', $request);
        }
    }

    public function generateMonthly(Request $request): JsonResponse
    {
        if (!$this->can($request, 'can_create')) {
            return $this->forbidden();
        }

        $validator = Validator::make($request->all(), [
            'fiscal_year_id' => [
                'required', 'integer',
                Rule::exists('fiscal_years', 'id'),
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Select a valid fiscal year.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $count = $this->locked(function () use ($request) {
                $year = FiscalYear::query()
                    ->lockForUpdate()
                    ->findOrFail($request->integer('fiscal_year_id'));

                if ($year->status === FiscalYear::STATUS_CLOSED) {
                    throw new DomainException(
                        'Cannot generate periods for a closed fiscal year.'
                    );
                }

                if (AccountingPeriod::query()
                    ->where('fiscal_year_id', $year->id)
                    ->exists()) {
                    throw new DomainException(
                        'This fiscal year already contains accounting periods. ' .
                        'Monthly generation is only available for an empty year.'
                    );
                }

                $start = CarbonImmutable::parse($year->start_date);
                $end = CarbonImmutable::parse($year->end_date);

                $cursor = $start;
                $number = 0;

                while ($cursor->lessThanOrEqualTo($end)) {
                    $number++;

                    if ($number > 366) {
                        throw new DomainException(
                            'Fiscal year exceeds the supported period limit.'
                        );
                    }

                    $periodEnd = $cursor->endOfMonth();

                    if ($periodEnd->greaterThan($end)) {
                        $periodEnd = $end;
                    }

                    $code = $year->code
                        . '-P'
                        . str_pad((string) $number, 2, '0', STR_PAD_LEFT);

                    $period = AccountingPeriod::query()->create([
                        'fiscal_year_id' => $year->id,
                        'period_number' => $number,
                        'code' => $code,
                        'name' => $cursor->format('F Y'),
                        'start_date' => $cursor->toDateString(),
                        'end_date' => $periodEnd->toDateString(),
                        'status' => AccountingPeriod::STATUS_DRAFT,
                        'notes' => 'Automatically generated monthly period.',
                        'created_by' => $request->user()->id,
                        'updated_by' => $request->user()->id,
                    ]);

                    $this->audit('generated', $period, $request);

                    $cursor = $periodEnd->addDay()->startOfDay();
                }

                return $number;
            });

            return response()->json([
                'success' => true,
                'message' => "{$count} monthly accounting periods generated.",
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'generate', $request);
        }
    }

    public function open(
        Request $request,
        AccountingPeriod $accountingPeriod
    ): JsonResponse {
        if (!$this->can($request, 'can_approve')) {
            return $this->forbidden();
        }

        try {
            $this->locked(function () use ($request, $accountingPeriod) {
                $period = AccountingPeriod::query()
                    ->lockForUpdate()
                    ->findOrFail($accountingPeriod->id);

                $year = FiscalYear::query()
                    ->lockForUpdate()
                    ->findOrFail($period->fiscal_year_id);

                if (
                    $year->status !== FiscalYear::STATUS_OPEN
                    || !$year->is_current
                ) {
                    throw new DomainException(
                        'The fiscal year must be open and current.'
                    );
                }

                if ($period->status !== AccountingPeriod::STATUS_DRAFT) {
                    throw new DomainException(
                        'Only draft periods can be opened.'
                    );
                }

                if (AccountingPeriod::query()
                    ->where('fiscal_year_id', $year->id)
                    ->where('status', AccountingPeriod::STATUS_OPEN)
                    ->exists()) {
                    throw new DomainException(
                        'Close the existing open period first.'
                    );
                }

                // Require previous periods to be closed.
                if (AccountingPeriod::query()
                    ->where('fiscal_year_id', $year->id)
                    ->where('period_number', '<', $period->period_number)
                    ->where('status', '!=', AccountingPeriod::STATUS_CLOSED)
                    ->exists()) {
                    throw new DomainException(
                        'Earlier accounting periods must be closed first.'
                    );
                }

                // Ensure the period begins at the correct boundary.
                $previous = AccountingPeriod::query()
                    ->where('fiscal_year_id', $year->id)
                    ->where('period_number', '<', $period->period_number)
                    ->orderByDesc('period_number')
                    ->first();

                $expectedStart = $previous
                    ? $previous->end_date->copy()->addDay()->toDateString()
                    : $year->start_date->toDateString();

                if ($period->start_date->toDateString() !== $expectedStart) {
                    throw new DomainException(
                        'Periods must be opened in continuous date order.'
                    );
                }

                $period->status = AccountingPeriod::STATUS_OPEN;
                $period->opened_at = now();
                $period->opened_by = $request->user()->id;
                $period->updated_by = $request->user()->id;
                $period->save();

                $this->audit('opened', $period, $request);
            });

            return response()->json([
                'success' => true,
                'message' => 'Accounting period opened successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'open', $request);
        }
    }

    public function close(
        Request $request,
        AccountingPeriod $accountingPeriod
    ): JsonResponse {
        if (!$this->can($request, 'can_post')) {
            return $this->forbidden();
        }

        /*
         * Do not mark periods closed without journal validation,
         * trial balance, reconciliations and the official period
         * closing workflow.
         *
         * Keeping this endpoint explicitly blocked is safer
         * than treating a database status update as a financial close.
         */
        return response()->json([
            'success' => false,
            'message' =>
                'Period closing is not available yet. ' .
                'Journal posting, reconciliation, and the official ' .
                'closing checklist must be implemented first.',
        ], 422);
    }

    private function hasJournalReferences(
        AccountingPeriod $period
    ): bool {
        if (
            !\Illuminate\Support\Facades\Schema::hasTable('journal_entries')
            || !\Illuminate\Support\Facades\Schema::hasColumn(
                'journal_entries', 'accounting_period_id'
            )
        ) {
            return false;
        }

        return DB::table('journal_entries')
            ->where('accounting_period_id', $period->id)
            ->exists();
    }

    private function locked(callable $callback): mixed
    {
        $connection = DB::connection();
        $acquired = false;

        try {
            $row = $connection->selectOne(
                'SELECT GET_LOCK(?, 10) AS acquired',
                [self::LOCK]
            );

            if ((int) ($row->acquired ?? 0) !== 1) {
                throw new DomainException(
                    'Another accounting operation is in progress. ' .
                    'Please try again.'
                );
            }

            $acquired = true;

            return $connection->transaction(
                fn () => $callback(),
                3
            );
        } finally {
            if ($acquired) {
                try {
                    $connection->selectOne(
                        'SELECT RELEASE_LOCK(?) AS released',
                        [self::LOCK]
                    );
                } catch (Throwable $e) {
                    Log::warning('Accounting lock release failed', [
                        'exception' => $e,
                    ]);
                }
            }
        }
    }

    private function audit(
        string $action,
        AccountingPeriod $period,
        Request $request
    ): void {
        Log::info('Accounting period action', [
            'module' => 'accounting.periods',
            'action' => $action,
            'period_id' => $period->id,
            'fiscal_year_id' => $period->fiscal_year_id,
            'user_id' => $request->user()?->id,
            'attributes' => $period->getAttributes(),
        ]);
    }

    private function failure(
        Throwable $e,
        string $action,
        Request $request
    ): JsonResponse {
        Log::error('Accounting period operation failed', [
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
            $e instanceof \Illuminate\Database\QueryException
            && (int) ($e->errorInfo[1] ?? 0) === 1062
        ) {
            return response()->json([
                'success' => false,
                'message' =>
                    'An accounting period with this code or number already exists.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                "Unable to {$action} the accounting period. " .
                'Please contact the administrator.',
        ], 500);
    }
}
