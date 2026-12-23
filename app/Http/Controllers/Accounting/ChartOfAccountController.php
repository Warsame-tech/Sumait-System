<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountType;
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

class ChartOfAccountController extends Controller
{
    private const PERMISSION_ROUTE = 'accounting.accounts.index';

    private const STRUCTURAL_FIELDS = [
        'account_code',
        'account_type_id',
        'parent_id',
        'normal_balance',
        'is_contra',
        'is_postable',
        'is_control_account',
        'allow_manual_posting',
    ];

    public function __construct(
        private readonly PermissionService $permissions
    ) {}

    private function allowed(Request $request, string $permission): bool
    {
        return (bool) $this->permissions->can(
            $request->user(),
            self::PERMISSION_ROUTE,
            $permission
        );
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
        ], 403);
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403);
        }

        if (!$request->ajax()) {
            return view('accounting.accounts.index', [
                'types' => AccountType::query()
                    ->active()
                    ->orderBy('id')
                    ->get([
                        'id', 'name', 'category', 'normal_balance',
                    ]),

                'parents' => Account::query()
                    ->where('is_active', true)
                    ->where('is_postable', false)
                    ->orderBy('account_code')
                    ->get([
                        'id', 'account_code', 'account_name',
                        'account_type_id',
                    ]),

                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = Account::query()->with([
                'accountType:id,name,category',
                'parent:id,account_code,account_name',
            ])->withExists('children');

            $total = Account::query()->count();

            $typeId = $request->input('account_type_id');

            if (ctype_digit((string) $typeId) && (int) $typeId > 0) {
                $query->where('account_type_id', (int) $typeId);
            }

            $active = $request->input('active');

            if (in_array((string) $active, ['0', '1'], true)) {
                $query->where('is_active', (int) $active);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            if ($search !== '') {
                $term = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(function ($q) use ($term) {
                    $q->where('account_code', 'like', $term)
                        ->orWhere('account_name', 'like', $term);
                });
            }

            $filtered = (clone $query)->count();

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length : 10;

            $start = max(0, (int) $request->input('start', 0));

            $columns = [
                0 => 'account_code',
                1 => 'account_name',
                2 => 'account_type_id',
                3 => 'parent_id',
                4 => 'normal_balance',
                5 => 'is_postable',
                6 => 'is_active',
            ];

            $sortColumn = $columns[
            (int) $request->input('order.0.column', 0)
            ] ?? 'account_code';

            $sortDirection = strtolower(
                (string) $request->input('order.0.dir', 'asc')
            ) === 'desc' ? 'desc' : 'asc';

            $accounts = $query
                ->orderBy($sortColumn, $sortDirection)
                ->orderBy('id')
                ->skip($start)
                ->take($length)
                ->get();

            $data = $accounts->map(function (Account $account) {
                $hasChildren = (bool) $account->children_exists;
                $hasReferences = $this->hasFinancialReferences($account);

                return [
                    'id' => $account->id,
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'account_type_id' => $account->account_type_id,
                    'account_type' => $account->accountType?->name,
                    'category' => $account->accountType?->category,
                    'parent_id' => $account->parent_id,
                    'parent_name' => $account->parent?->display_name,
                    'normal_balance' => $account->normal_balance,
                    'is_contra' => (bool) $account->is_contra,
                    'is_postable' => (bool) $account->is_postable,
                    'is_control_account' =>
                        (bool) $account->is_control_account,
                    'allow_manual_posting' =>
                        (bool) $account->allow_manual_posting,
                    'is_system' => (bool) $account->is_system,
                    'is_active' => (bool) $account->is_active,
                    'description' => $account->description,
                    'has_children' => $hasChildren,
                    'has_financial_references' => $hasReferences,
                    'structure_locked' =>
                        $hasChildren || $hasReferences,
                ];
            })->values()->all();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $data,
            ]);

        } catch (Throwable $e) {
            Log::error('Chart of Accounts listing failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load accounts.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $validated = $this->validateAccount($request);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        try {
            $account = DB::transaction(function () use (
                $validated, $request
            ) {
                $this->validateHierarchy($validated);

                return Account::query()->create(array_merge(
                    $validated,
                    [
                        'is_system' => false,
                        'created_by' => $request->user()->id,
                        'updated_by' => $request->user()->id,
                    ]
                ));
            }, 3);

            return response()->json([
                'success' => true,
                'message' => 'Account created successfully.',
                'account' => $account->display_name,
                'refresh_options' => true,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($e, 'create', $request);
        }
    }

    public function update(
        Request $request,
        Account $account
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            return DB::transaction(function () use ($request, $account) {
                $account = Account::query()
                    ->lockForUpdate()
                    ->findOrFail($account->id);

                $locked = $account->children()->exists() ||
                    $this->hasFinancialReferences($account);

                /*
                 * The protection is based on financial dependency,
                 * not merely on is_system.
                 */
                if ($locked) {
                    $validated = $this->validateLimitedUpdate(
                        $request,
                        $account
                    );

                    if ($validated instanceof JsonResponse) {
                        return $validated;
                    }

                    $account->account_name =
                        trim($validated['account_name']);

                    $account->description =
                        $validated['description'] ?? null;

                    $account->updated_by = $request->user()->id;
                    $account->save();

                    Log::info('Protected ledger account updated', [
                        'account_id' => $account->id,
                        'account_code' => $account->account_code,
                        'user_id' => $request->user()->id,
                        'limited_update' => true,
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => 'Account name and description updated.',
                        'refresh_options' => true,
                    ]);
                }

                $validated = $this->validateAccount(
                    $request,
                    $account
                );

                if ($validated instanceof JsonResponse) {
                    return $validated;
                }

                $this->validateHierarchy($validated, $account);

                if (!$validated['is_active'] &&
                    $this->hasActiveConfigurationReferences($account)) {
                    throw new DomainException(
                        'This account is required by active financial configuration.'
                    );
                }

                $account->fill($validated);
                $account->updated_by = $request->user()->id;
                $account->save();

                Log::info('Ledger account updated', [
                    'account_id' => $account->id,
                    'account_code' => $account->account_code,
                    'user_id' => $request->user()->id,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Ledger account updated successfully.',
                    'refresh_options' => true,
                ]);
            }, 3);

        } catch (Throwable $e) {
            return $this->failure($e, 'update', $request);
        }
    }

    private function validateLimitedUpdate(
        Request $request,
        Account $account
    ): array|JsonResponse {
        $validator = Validator::make($request->all(), [
            'account_name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the account information.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        /*
         * Reject protected changes if supplied.
         * The normal UI only sends name and description.
         */
        foreach (array_merge(
                     self::STRUCTURAL_FIELDS,
                     ['is_active', 'is_system']
                 ) as $field) {
            if (!$request->exists($field)) {
                continue;
            }

            if (!$this->sameField(
                $account->{$field},
                $request->input($field)
            )) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account structure is protected.',
                    'errors' => [
                        $field => [
                            'This property cannot be changed while the account has financial dependencies or children.',
                        ],
                    ],
                ], 422);
            }
        }

        return $validator->validated();
    }

    private function validateAccount(
        Request $request,
        ?Account $account = null
    ): array|JsonResponse {
        $validator = Validator::make($request->all(), [
            'account_code' => [
                'required', 'string', 'max:30',
                'regex:/^[A-Za-z0-9.-]+$/',
                Rule::unique('accounts', 'account_code')
                    ->ignore($account?->id),
            ],
            'account_name' => [
                'required', 'string', 'max:180',
            ],
            'account_type_id' => [
                'required', 'integer',
                Rule::exists('account_types', 'id')
                    ->where('is_active', true),
            ],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('accounts', 'id'),
            ],
            'normal_balance' => [
                'required',
                Rule::in(['debit', 'credit']),
            ],
            'is_contra' => ['required', 'boolean'],
            'is_postable' => ['required', 'boolean'],
            'is_control_account' => ['required', 'boolean'],
            'allow_manual_posting' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the account information.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        return $validator->validated();
    }

    private function validateHierarchy(
        array $data,
        ?Account $current = null
    ): void {
        $type = AccountType::query()
            ->findOrFail($data['account_type_id']);

        if (!$type->is_active) {
            throw new DomainException('Account type is inactive.');
        }

        $parentId = $data['parent_id'] ?? null;

        if ($parentId !== null) {
            if ($current && (int) $parentId === (int) $current->id) {
                throw new DomainException(
                    'An account cannot be its own parent.'
                );
            }

            $parent = Account::query()
                ->lockForUpdate()
                ->findOrFail($parentId);

            if (!$parent->is_active || $parent->is_postable) {
                throw new DomainException(
                    'Select an active, non-postable parent account.'
                );
            }

            if ((int) $parent->account_type_id !==
                (int) $type->id) {
                throw new DomainException(
                    'Parent and child account types must match.'
                );
            }

            $visited = [];

            while ($parent) {
                if (isset($visited[$parent->id])) {
                    throw new DomainException(
                        'Circular account hierarchy detected.'
                    );
                }

                $visited[$parent->id] = true;

                if ($current &&
                    (int) $parent->id === (int) $current->id) {
                    throw new DomainException(
                        'An account cannot be placed below its descendant.'
                    );
                }

                $parent = $parent->parent_id
                    ? Account::query()->find($parent->parent_id)
                    : null;
            }
        }

        if ($current && $current->children()->exists()) {
            throw new DomainException(
                'Accounts with children require limited editing.'
            );
        }

        if ($data['is_control_account']) {
            if (!$data['is_postable'] ||
                $data['allow_manual_posting']) {
                throw new DomainException(
                    'Control accounts must be postable and block manual posting.'
                );
            }
        }

        if (!$data['is_postable'] &&
            $data['allow_manual_posting']) {
            throw new DomainException(
                'Non-postable accounts cannot allow manual posting.'
            );
        }

        $expected = in_array(
            $type->category,
            ['asset', 'expense'],
            true
        ) ? 'debit' : 'credit';

        if ($data['is_contra']) {
            $expected = $expected === 'debit'
                ? 'credit' : 'debit';
        }

        if ($data['normal_balance'] !== $expected) {
            throw new DomainException(
                'Normal balance does not match account classification.'
            );
        }
    }

    public function toggleStatus(
        Request $request,
        Account $account
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            DB::transaction(function () use ($request, $account) {
                $account = Account::query()
                    ->lockForUpdate()
                    ->findOrFail($account->id);

                if ($account->children()
                        ->where('is_active', true)
                        ->exists() && $account->is_active) {
                    throw new DomainException(
                        'Deactivate active child accounts first.'
                    );
                }

                if ($account->is_active &&
                    $this->hasActiveConfigurationReferences($account)) {
                    throw new DomainException(
                        'This account is referenced by active posting configuration.'
                    );
                }

                if (!$account->is_active && $account->parent_id) {
                    $parent = Account::query()
                        ->findOrFail($account->parent_id);

                    if (!$parent->is_active) {
                        throw new DomainException(
                            'Activate the parent account first.'
                        );
                    }
                }

                $account->is_active = !$account->is_active;
                $account->updated_by = $request->user()->id;
                $account->save();

                Log::info('Ledger account status changed', [
                    'account_id' => $account->id,
                    'active' => $account->is_active,
                    'user_id' => $request->user()->id,
                ]);
            }, 3);

            return response()->json([
                'success' => true,
                'message' => 'Account status changed successfully.',
                'refresh_options' => true,
            ]);

        } catch (Throwable $e) {
            return $this->failure(
                $e,
                'change status',
                $request
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | FINANCIAL REFERENCE CHECKS
    |--------------------------------------------------------------------------
    |
    | New accounting modules must register their account foreign keys
    | here or move this into a centralized reference policy service.
    |
    */

    private function hasFinancialReferences(Account $account): bool
    {
        $references = [
            ['journal_entry_lines', 'account_id'],
            ['account_posting_rule_lines', 'account_id'],
            ['payment_accounts', 'account_id'],
            ['accounting_opening_balance_lines', 'account_id'],
        ];

        foreach ($references as [$table, $column]) {
            if (
                Schema::hasTable($table) &&
                Schema::hasColumn($table, $column) &&
                DB::table($table)
                    ->where($column, $account->id)
                    ->exists()
            ) {
                return true;
            }
        }

        return false;
    }

    private function hasActiveConfigurationReferences(
        Account $account
    ): bool {
        if (
            Schema::hasTable('account_posting_rule_lines') &&
            Schema::hasTable('account_posting_rules')
        ) {
            if (
                DB::table('account_posting_rule_lines as l')
                    ->join(
                        'account_posting_rules as r',
                        'r.id',
                        '=',
                        'l.account_posting_rule_id'
                    )
                    ->where('l.account_id', $account->id)
                    ->where('r.is_active', true)
                    ->exists()
            ) {
                return true;
            }
        }

        if (
            Schema::hasTable('payment_accounts') &&
            Schema::hasColumn('payment_accounts', 'account_id')
        ) {
            $query = DB::table('payment_accounts')
                ->where('account_id', $account->id);

            if (Schema::hasColumn('payment_accounts', 'is_active')) {
                $query->where('is_active', true);
            }

            if ($query->exists()) {
                return true;
            }
        }

        return false;
    }

    private function sameField(mixed $first, mixed $second): bool
    {
        if ($first === null || $first === '') {
            return $second === null || $second === '';
        }

        if (is_bool($first)) {
            if (is_bool($second)) {
                return $first === $second;
            }

            if (in_array($second, [0, 1, '0', '1'], true)) {
                return $first === (bool) $second;
            }

            return false;
        }

        return (string) $first === (string) $second;
    }

    private function failure(
        Throwable $e,
        string $operation,
        Request $request
    ): JsonResponse {
        Log::error('Chart of Accounts operation failed', [
            'operation' => $operation,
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
                'message' => 'Account code already exists.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to ' . $operation .
                ' the account. Please contact the administrator.',
        ], 500);
    }
}
