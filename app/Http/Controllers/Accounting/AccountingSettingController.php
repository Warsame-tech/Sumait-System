<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountingSetting;
use App\Services\PermissionService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AccountingSettingController extends Controller
{
    private const PERMISSION = 'accounting.settings.index';
    private const LOCK_NAME = 'dsh_accounting_settings';

    private const MAPPINGS = [
        'receipts' => [
            'receipt_account' => 'Receipt Account',
        ],
        'payments' => [
            'payment_account' => 'Payment Account',
        ],
        'billing' => [
            'receivable_account' => 'Patient Receivables',
            'consultation_revenue_account' => 'Consultation Revenue',
            'consultation_discount_account' => 'Consultation Discounts',
        ],
        'pharmacy' => [
            'discount_account' => 'Pharmacy Discounts',
            'revenue_account' => 'Pharmacy Revenue',
            'inventory_account' => 'Pharmacy Inventory',
            'cogs_account' => 'Pharmacy Cost of Goods Sold',
        ],
        'inpatient' => [
            'deposit_account' => 'Patient Advances and Deposits',
            'bed_revenue_account' => 'IPD Room and Bed Revenue',
            'nursing_revenue_account' => 'IPD Nursing Care Revenue',
            'procedure_revenue_account' => 'IPD OT and Bed Procedure Revenue',
            'package_revenue_account' => 'IPD Package Revenue',
            'doctor_visit_revenue_account' => 'IPD Doctor Visit Revenue',
            'service_revenue_account' => 'IPD Other Charges, Medical Records and Diet Revenue',
            'discount_account' => 'Inpatient Discounts',
        ],
        'laboratory' => [
            'discount_account' => 'Laboratory Discounts',
            'revenue_account' => 'Laboratory Revenue',
        ],
        'radiology' => [
            'discount_account' => 'Radiology Discounts',
            'revenue_account' => 'Radiology Revenue',
        ],
        'procurement' => [
            'payable_account' => 'Supplier Payables',
            'grni_account' => 'Goods Received Not Invoiced (GRNI)',
            'inventory_in_transit_account' => 'Inventory in Transit',
            'purchase_price_variance_account' => 'Purchase Price Variance (Expense Policy)',
            'purchase_expense_account' => 'Purchase Expense',
        ],
        'store' => [
            'inventory_account' => 'Store Inventory',
            'expense_account' => 'Store Supplies Expense',
        ],
        'payroll' => [
            'salary_expense_account' => 'Salary Expense',
            'salary_payable_account' => 'Salary Payable',
        ],
        'general' => [
            'discount_account' => 'General Discounts and Revenue Adjustments',
            'rounding_account' => 'Rounding Adjustment',
        ],
    ];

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

    private function denied(): JsonResponse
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
                return $this->denied();
            }
            abort(403);
        }

        if (!$request->ajax() && !$request->expectsJson()) {
            return view('accounting.settings.index', [
                'mappings' => self::MAPPINGS,
                'serviceAreas' => AccountingSetting::SERVICE_AREAS,
                'accounts' => Account::query()
                    ->where('is_active', true)
                    ->where('is_postable', true)
                    ->whereDoesntHave('children')
                    ->orderBy('account_code')
                    ->get([
                        'id', 'account_code', 'account_name',
                    ]),
                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $query = AccountingSetting::query()->where(fn ($q) => $q->where('setting_group', '!=', 'store')->orWhere('setting_key', 'not like', 'STR-%'))->with([
                'account:id,account_code,account_name,is_active,is_postable',
            ]);

            $total = AccountingSetting::query()->where(fn ($q) => $q->where('setting_group', '!=', 'store')->orWhere('setting_key', 'not like', 'STR-%'))->count();

            $group = $request->input('setting_group');
            if (is_string($group) && isset(self::MAPPINGS[$group])) {
                $query->where('setting_group', $group);
            }

            $active = (string) $request->input('active', '');
            if (array_key_exists((string) $request->input('service_area', ''), AccountingSetting::SERVICE_AREAS)) {
                $query->where('service_area', $request->input('service_area'));
            }
            if (in_array($active, ['0', '1'], true)) {
                $query->where('is_active', (int) $active);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($builder) use ($term) {
                    $builder
                        ->where('setting_group', 'like', "%{$term}%")
                        ->orWhere('service_area', 'like', "%{$term}%")
                        ->orWhere('setting_key', 'like', "%{$term}%")
                        ->orWhereHas('account', function ($account) use ($term) {
                            $account
                                ->where('account_code', 'like', "%{$term}%")
                                ->orWhere('account_name', 'like', "%{$term}%");
                        });
                });
            }

            $filtered = (clone $query)->count();

            $columns = [
                0 => 'setting_group',
                1 => 'setting_key',
                2 => 'account_id',
                3 => 'service_area',
                4 => 'is_default',
                5 => 'is_active',
            ];

            $column = $columns[
            (int) $request->input('order.0.column', 0)
            ] ?? 'setting_group';

            $direction = $request->input('order.0.dir') === 'desc'
                ? 'desc' : 'asc';

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length : 10;

            $rows = $query
                ->orderBy($column, $direction)
                ->orderBy('id')
                ->skip(max(0, (int) $request->input('start', 0)))
                ->take($length)
                ->get()
                ->map(fn (AccountingSetting $setting) => [
                    'id' => $setting->id,
                    'setting_group' => $setting->setting_group,
                    'setting_key' => $setting->setting_key,
                    'service_area' => $setting->service_area,
                    'service_area_label' => AccountingSetting::SERVICE_AREAS[$setting->service_area] ?? $setting->service_area,
                    'setting_label' =>
                        self::MAPPINGS[$setting->setting_group]
                        [$setting->setting_key]
                        ?? $setting->setting_key,
                    'account_id' => $setting->account_id,
                    'account_display' => $setting->account
                        ? $setting->account->display_name
                        : 'Not assigned',
                    'is_default' => $setting->is_default,
                    'is_active' => $setting->is_active,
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
            Log::error('Accounting settings listing failed', [
                'exception' => $e,
                'user_id' => $request->user()?->id,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load account mappings.',
            ], 500);
        }
    }

    private function validateData(Request $request): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'setting_group' => [
                'required', 'string',
                Rule::in(array_keys(self::MAPPINGS)),
            ],
            'setting_key' => ['required', 'string', 'max:100'],
            'service_area' => ['required', Rule::in(array_keys(AccountingSetting::SERVICE_AREAS))],
            'account_id' => [
                'required', 'integer',
                Rule::exists('accounts', 'id'),
            ],
            'is_default' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the account mapping.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $data = $validator->validated();
        if (!in_array($data['setting_group'], ['receipts', 'payments'], true)) {
            $data['service_area'] = AccountingSetting::discountServiceArea($data['setting_group'], $data['setting_key']) ?? 'general';
        }

        if (!isset(
            self::MAPPINGS[$data['setting_group']][$data['setting_key']]
        )) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid mapping type for this group.',
            ], 422);
        }

        return $data;
    }

    private function withLock(callable $operation): mixed
    {
        $connection = DB::connection();
        if ($connection->getDriverName() === 'sqlite') {
            return $connection->transaction(fn () => $operation(), 3);
        }
        $acquired = false;

        try {
            $result = $connection->selectOne(
                'SELECT GET_LOCK(?, 10) AS acquired',
                [self::LOCK_NAME]
            );

            if ((int) ($result->acquired ?? 0) !== 1) {
                throw new DomainException(
                    'Another accounting settings update is in progress.'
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
                    Log::warning('Accounting settings lock release failed', [
                        'exception' => $e,
                    ]);
                }
            }
        }
    }

    private function assertAccount(int $accountId): void
    {
        $account = Account::query()
            ->whereKey($accountId)
            ->lockForUpdate()
            ->first();

        if (!$account || !$account->canReceivePosting(false)) {
            throw new DomainException(
                'Choose an active, postable leaf ledger account.'
            );
        }
    }

    private function applyDefault(
        AccountingSetting $setting
    ): void {
        if ($setting->is_default && $setting->is_active) {
            AccountingSetting::query()
                ->where('setting_group', $setting->setting_group)
                ->where('setting_key', $setting->setting_key)
                ->where('service_area', $setting->service_area)
                ->where('id', '!=', $setting->id)
                ->update([
                    'is_default' => false,
                    'updated_at' => now(),
                ]);
        }
    }

    private function assertNoDuplicate(
        array $data,
        ?int $exceptId = null
    ): void {
        if ($data['setting_group'] === 'inpatient' && $data['setting_key'] === 'deposit_account') {
            $account = Account::with('accountType')->findOrFail($data['account_id']);
            if ($account->accountType?->category !== 'liability' || !$account->accountType->is_active || $account->normal_balance !== 'credit' || $account->is_contra) {
                throw new DomainException('Patient deposits require an active credit-balance liability account.');
            }
        }
        if ($data['setting_group'] === 'inpatient' && str_ends_with($data['setting_key'], '_revenue_account')) {
            $account = Account::with('accountType')->findOrFail($data['account_id']);
            if ($account->accountType?->category !== 'revenue' || $account->normal_balance !== 'credit' || $account->is_contra) {
                throw new DomainException('IPD revenue mappings require a credit-balance revenue account.');
            }
        }
        if ($data['setting_group'] === 'procurement' && $data['setting_key'] === 'inventory_in_transit_account') {
            if (! app(\App\Services\Procurement\StoreManagementService::class)->eligibleAccounts()->whereKey($data['account_id'])->exists()) {
                throw new DomainException('Inventory in Transit requires a postable debit inventory asset account.');
            }
        }
        if ($data['setting_group'] === 'procurement' && in_array($data['setting_key'], ['grni_account','payable_account'], true)) {
            $account = Account::with('accountType')->findOrFail($data['account_id']);
            if ($account->accountType?->category !== 'liability' || $account->normal_balance !== 'credit' || $account->is_contra) {
                throw new DomainException('GRNI and Supplier Payables require active, postable credit liability accounts.');
            }
        }
        if ($data['setting_group']==='procurement' && $data['setting_key']==='purchase_price_variance_account') {
            $account=Account::with('accountType')->findOrFail($data['account_id']);
            if($account->accountType?->category!=='expense'||$account->normal_balance!=='debit'||$account->is_contra){throw new DomainException('Purchase Price Variance uses the expense policy and requires a debit expense account.');}
        }
        if (AccountingSetting::discountServiceArea($data['setting_group'], $data['setting_key']) !== null) {
            $account = Account::query()->findOrFail($data['account_id']);
            if (!$account->is_contra || $account->normal_balance !== 'debit') {
                throw new DomainException('Discount mappings require a debit-balance contra-revenue account.');
            }
            $shared = AccountingSetting::query()->active()->where('account_id', $data['account_id'])
                ->whereIn('setting_key', ['discount_account', 'consultation_discount_account'])
                ->where('service_area', '!=', $data['service_area'])
                ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))->exists();
            if ($shared) {
                throw new DomainException('Use a separate discount ledger account for each service area so discounts remain reportable independently.');
            }
        }
        $query = AccountingSetting::query()
            ->where('setting_group', $data['setting_group'])
            ->where('setting_key', $data['setting_key'])
            ->where('service_area', $data['service_area'])
            ->where('account_id', $data['account_id']);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        if ($query->exists()) {
            throw new DomainException(
                'This ledger account is already mapped to the selected setting.'
            );
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateData($request);
        if ($data instanceof JsonResponse) return $data;

        try {
            $setting = $this->withLock(function () use (
                $data, $request
            ) {
                $this->assertAccount((int) $data['account_id']);
                $this->assertNoDuplicate($data);

                if (!$data['is_active'] && $data['is_default']) {
                    throw new DomainException(
                        'An inactive mapping cannot be the default.'
                    );
                }

                $setting = AccountingSetting::query()->create([
                    'setting_group' => $data['setting_group'],
                    'setting_key' => $data['setting_key'],
                    'service_area' => $data['service_area'],
                    'account_id' => $data['account_id'],
                    'setting_value' => null,
                    'is_default' => $data['is_default'],
                    'is_active' => $data['is_active'],
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);

                $this->applyDefault($setting);

                Log::info('Accounting mapping created', [
                    'mapping_id' => $setting->id,
                    'user_id' => $request->user()->id,
                ]);

                return $setting;
            });

            return response()->json([
                'success' => true,
                'message' => 'Account mapping created successfully.',
                'id' => $setting->id,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    public function update(
        Request $request,
        AccountingSetting $accountingSetting
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        if ($accountingSetting->setting_group === 'store' && preg_match('/^STR-\d{6}$/', $accountingSetting->setting_key)) {
            return response()->json(['message' => 'Manage this inventory assignment through Procurement → Stores.'], 422);
        }

        $data = $this->validateData($request);
        if ($data instanceof JsonResponse) return $data;

        try {
            $this->withLock(function () use (
                $request, $accountingSetting, $data
            ) {
                $setting = AccountingSetting::query()
                    ->lockForUpdate()
                    ->findOrFail($accountingSetting->id);

                $this->assertAccount((int) $data['account_id']);
                $this->assertNoDuplicate($data, $setting->id);

                if (!$data['is_active'] && $data['is_default']) {
                    throw new DomainException(
                        'An inactive mapping cannot be the default.'
                    );
                }

                $setting->fill([
                    'setting_group' => $data['setting_group'],
                    'setting_key' => $data['setting_key'],
                    'service_area' => $data['service_area'],
                    'account_id' => $data['account_id'],
                    'is_default' => $data['is_default'],
                    'is_active' => $data['is_active'],
                    'updated_by' => $request->user()->id,
                ]);

                $setting->save();

                $this->applyDefault($setting);

                Log::info('Accounting mapping updated', [
                    'mapping_id' => $setting->id,
                    'user_id' => $request->user()->id,
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Account mapping updated successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    private function failure(
        Throwable $e,
        Request $request
    ): JsonResponse {
        Log::error('Accounting settings operation failed', [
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
                'message' => 'This account mapping already exists.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to save account mapping. Contact the administrator.',
        ], 500);
    }
}
