<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\CostCenter;
use App\Models\Department;
use App\Services\PermissionService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class CostCenterController extends Controller
{
    private const PERMISSION = 'accounting.cost-centers.index';

    private const LOCK = 'dsh_accounting_cost_centers';

    public function __construct(
        private readonly PermissionService $permissions
    ) {}

    private function allowed(Request $request, string $action): bool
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
            'message' => 'You do not have permission for this action.',
        ], 403);
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax() || $request->expectsJson()) {
                return $this->forbidden();
            }

            abort(403);
        }

        if (!$request->ajax() && !$request->expectsJson()) {
            return view('accounting.cost-centers.index', [
                'departments' => Department::query()
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = CostCenter::query()
                ->with([
                    'department:id,name',
                    'parent:id,code,name',
                ])
                ->withExists('children');

            $total = CostCenter::query()->count();

            $status = (string) $request->input('active', '');

            if (in_array($status, ['0', '1'], true)) {
                $query->where('is_active', (int) $status);
            }

            $departmentId = $request->input('department_id');

            if (ctype_digit((string) $departmentId)
                && (int) $departmentId > 0) {
                $query->where('department_id', (int) $departmentId);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            if ($search !== '') {
                $escaped = addcslashes($search, '%_\\');

                $query->where(function ($builder) use ($escaped) {
                    $builder
                        ->where('code', 'like', "%{$escaped}%")
                        ->orWhere('name', 'like', "%{$escaped}%");
                });
            }

            $filtered = (clone $query)->count();

            $columns = [
                0 => 'code',
                1 => 'name',
                2 => 'department_id',
                3 => 'parent_id',
                4 => 'is_active',
            ];

            $column = $columns[
            (int) $request->input('order.0.column', 0)
            ] ?? 'code';

            $direction = strtolower(
                (string) $request->input('order.0.dir', 'asc')
            ) === 'desc' ? 'desc' : 'asc';

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length : 10;

            $rows = $query
                ->orderBy($column, $direction)
                ->orderBy('id')
                ->skip(max(0, (int) $request->input('start', 0)))
                ->take($length)
                ->get()
                ->map(function (CostCenter $center) {
                    $hasChildren = (bool) $center->children_exists;
                    $hasReferences = $this->hasFinancialReferences($center);

                    return [
                        'id' => $center->id,
                        'code' => $center->code,
                        'name' => $center->name,
                        'department_id' => $center->department_id,
                        'department' => $center->department?->name,
                        'parent_id' => $center->parent_id,
                        'parent' => $center->parent?->display_name,
                        'description' => $center->description,
                        'is_active' => (bool) $center->is_active,
                        'is_system' => (bool) $center->is_system,
                        'has_children' => $hasChildren,
                        'has_financial_references' => $hasReferences,
                        'structure_locked' =>
                            $hasChildren || $hasReferences,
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
            Log::error('Cost center listing failed', [
                'exception' => $e,
                'user_id' => $request->user()?->id,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load cost centers.',
            ], 500);
        }
    }

    public function options(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            return $this->forbidden();
        }

        try {
            return response()->json([
                'data' => CostCenter::query()
                    ->active()
                    ->orderBy('code')
                    ->get(['id', 'code', 'name']),
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, 'load', $request);
        }
    }

    private function validateData(
        Request $request,
        ?CostCenter $center = null
    ): array|JsonResponse {
        $validator = Validator::make($request->all(), [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('cost_centers', 'code')
                    ->ignore($center?->id),
            ],
            'name' => ['required', 'string', 'max:150'],
            'department_id' => [
                'nullable', 'integer',
                Rule::exists('departments', 'id'),
            ],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('cost_centers', 'id'),
            ],
            'description' => [
                'nullable', 'string', 'max:5000',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the cost center details.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        return $validator->validated();
    }

    private function assertHierarchy(
        array $data,
        ?CostCenter $current = null
    ): void {
        $parentId = $data['parent_id'] ?? null;

        if ($parentId === null) {
            return;
        }

        if ($current && (int) $current->id === (int) $parentId) {
            throw new DomainException(
                'A cost center cannot be its own parent.'
            );
        }

        $parent = CostCenter::query()
            ->lockForUpdate()
            ->findOrFail($parentId);

        if (!$parent->is_active) {
            throw new DomainException(
                'The parent cost center must be active.'
            );
        }

        $visited = [];

        while ($parent !== null) {
            if (isset($visited[$parent->id])) {
                throw new DomainException(
                    'Circular cost center hierarchy detected.'
                );
            }

            $visited[$parent->id] = true;

            if ($current &&
                (int) $parent->id === (int) $current->id) {
                throw new DomainException(
                    'A cost center cannot be moved beneath its descendant.'
                );
            }

            $parent = $parent->parent_id
                ? CostCenter::query()->find($parent->parent_id)
                : null;
        }
    }

    private function hasFinancialReferences(CostCenter $center): bool
    {
        foreach ([
                     ['journal_entry_lines', 'cost_center_id'],
                     ['account_posting_rule_lines', 'cost_center_id'],
                     ['accounting_opening_balance_lines', 'cost_center_id'],
                     ['accounting_period_closures', 'cost_center_id'],
                 ] as [$table, $column]) {
            if (
                Schema::hasTable($table) &&
                Schema::hasColumn($table, $column) &&
                DB::table($table)
                    ->where($column, $center->id)
                    ->exists()
            ) {
                return true;
            }
        }

        return false;
    }

    private function withLock(callable $callback): mixed
    {
        $db = DB::connection();
        $acquired = false;

        try {
            $row = $db->selectOne(
                'SELECT GET_LOCK(?, 10) AS acquired',
                [self::LOCK]
            );

            if ((int) ($row->acquired ?? 0) !== 1) {
                throw new DomainException(
                    'Another cost center operation is in progress. Try again.'
                );
            }

            $acquired = true;

            return $db->transaction(fn () => $callback(), 3);
        } finally {
            if ($acquired) {
                try {
                    $db->selectOne(
                        'SELECT RELEASE_LOCK(?) AS released',
                        [self::LOCK]
                    );
                } catch (Throwable $e) {
                    Log::warning('Cost center lock release failed', [
                        'exception' => $e,
                    ]);
                }
            }
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->forbidden();
        }

        $data = $this->validateData($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $center = $this->withLock(function () use ($data, $request) {
                $this->assertHierarchy($data);

                $center = CostCenter::query()->create([
                    ...$data,
                    'code' => strtoupper($data['code']),
                    'is_active' => true,
                    'is_system' => false,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                Log::info('Cost center created', [
                    'cost_center_id' => $center->id,
                    'user_id' => $request->user()->id,
                ]);

                return $center;
            });

            return response()->json([
                'success' => true,
                'message' => 'Cost center created successfully.',
                'id' => $center->id,
                'refresh_options' => true,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($e, 'create', $request);
        }
    }

    public function update(
        Request $request,
        CostCenter $costCenter
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->forbidden();
        }

        try {
            return $this->withLock(
                function () use ($request, $costCenter) {
                    $center = CostCenter::query()
                        ->lockForUpdate()
                        ->findOrFail($costCenter->id);

                    $locked = $center->children()->exists()
                        || $this->hasFinancialReferences($center);

                    if ($locked) {
                        $validator = Validator::make($request->all(), [
                            'name' => ['required', 'string', 'max:150'],
                            'description' => [
                                'nullable', 'string', 'max:5000',
                            ],
                        ]);

                        if ($validator->fails()) {
                            return response()->json([
                                'success' => false,
                                'message' => 'Please correct the information.',
                                'errors' => $validator->errors()->toArray(),
                            ], 422);
                        }

                        $center->name = $validator->validated()['name'];
                        $center->description =
                            $validator->validated()['description'] ?? null;

                    } else {
                        $data = $this->validateData($request, $center);

                        if ($data instanceof JsonResponse) {
                            return $data;
                        }

                        $this->assertHierarchy($data, $center);

                        $center->fill([
                            ...$data,
                            'code' => strtoupper($data['code']),
                        ]);
                    }

                    $center->updated_by = $request->user()->id;
                    $center->save();

                    Log::info('Cost center updated', [
                        'cost_center_id' => $center->id,
                        'user_id' => $request->user()->id,
                        'limited_update' => $locked,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => 'Cost center updated successfully.',
                        'refresh_options' => true,
                    ]);
                }
            );

        } catch (Throwable $e) {
            return $this->failure($e, 'update', $request);
        }
    }

    public function toggleStatus(
        Request $request,
        CostCenter $costCenter
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->forbidden();
        }

        try {
            $this->withLock(function () use ($request, $costCenter) {
                $center = CostCenter::query()
                    ->lockForUpdate()
                    ->findOrFail($costCenter->id);

                if ($center->is_active) {
                    if ($center->children()
                        ->where('is_active', true)->exists()) {
                        throw new DomainException(
                            'Deactivate child cost centers first.'
                        );
                    }

                    if ($this->hasFinancialReferences($center)) {
                        throw new DomainException(
                            'This cost center is referenced by financial ' .
                            'configuration or records and cannot be deactivated.'
                        );
                    }
                } elseif ($center->parent_id) {
                    $parent = CostCenter::query()
                        ->findOrFail($center->parent_id);

                    if (!$parent->is_active) {
                        throw new DomainException(
                            'Activate the parent cost center first.'
                        );
                    }
                }

                $center->is_active = !$center->is_active;
                $center->updated_by = $request->user()->id;
                $center->save();

                Log::info('Cost center status changed', [
                    'cost_center_id' => $center->id,
                    'active' => $center->is_active,
                    'user_id' => $request->user()->id,
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Cost center status updated successfully.',
                'refresh_options' => true,
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, 'change status', $request);
        }
    }

    private function failure(
        Throwable $e,
        string $action,
        Request $request
    ): JsonResponse {
        Log::error('Cost center operation failed', [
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

        if ($e instanceof QueryException &&
            (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return response()->json([
                'success' => false,
                'message' => 'Cost center code already exists.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unable to ' . $action .
                ' cost center. Contact the administrator.',
        ], 500);
    }
}
