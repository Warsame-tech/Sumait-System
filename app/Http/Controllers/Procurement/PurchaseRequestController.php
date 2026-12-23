<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Item;
use App\Models\PurchaseRequest;
use App\Services\PermissionService;
use App\Services\Procurement\PurchaseRequestApprovalService;
use App\Services\PurchaseRequestNumbering;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PurchaseRequestController extends Controller
{
    private const SUBMENU_ROUTE = 'procurement.purchase-requests.index';

    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();

        if (! $user || ! $user->isActive()) {
            abort(403, 'Access denied.');
        }

        if (! $this->allowed($request, 'can_view')) {
            abort(403, 'Access denied.');
        }

        if ($request->expectsJson() || $request->ajax() || $request->has('draw')) {
            return $this->datatable($request);
        }

        try {
            $departments = Department::query()
                ->when(! $this->allowed($request, 'can_approve') && $user->employee?->department_id, fn ($q) => $q->whereKey($user->employee->department_id))
                ->active()
                ->orderBy('name')
                ->get(['id', 'name']);

            return view(
                'procurement.purchase-requests.index',
                [
                    'departments' => $departments,
                    'canCreate' => $this->allowed(
                        $request,
                        'can_create'
                    ),
                    'canEdit' => $this->allowed(
                        $request,
                        'can_edit'
                    ),
                    'canApprove' => $this->allowed(
                        $request,
                        'can_approve'
                    ),
                ]
            );

        } catch (Throwable $e) {
            Log::error('Purchase Request page failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            abort(500, 'Unable to load Purchase Requests.');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 2. SERVER-SIDE DATATABLES
    |--------------------------------------------------------------------------
    */

    private function datatable(Request $request): JsonResponse
    {
        $user = $request->user();

        try {
            $length = (int) $request->input('length', 10);

            $length = in_array(
                $length,
                [10, 25, 50, 100],
                true
            ) ? $length : 10;

            $start = max(
                0,
                (int) $request->input('start', 0)
            );

            $draw = max(
                0,
                (int) $request->input('draw', 0)
            );

            $search = mb_substr(
                trim((string) $request->input(
                    'search.value',
                    ''
                )),
                0,
                100
            );

            $columns = [
                0 => 'request_no',
                1 => 'request_date',
                4 => 'priority',
                7 => 'status',
            ];

            $columnIndex = (int) $request->input(
                'order.0.column',
                0
            );

            $sortColumn = $columns[$columnIndex] ?? 'id';

            $direction = strtolower(
                (string) $request->input(
                    'order.0.dir',
                    'desc'
                )
            ) === 'asc' ? 'asc' : 'desc';

            $query = PurchaseRequest::query();
            if (! $this->allowed($request, 'can_approve')) {
                $query->where('requested_by', $request->user()->id);
            }

            /*
             * Keep existing group permissions.
             * Add department-scoped visibility here if
             * your hospital policy requires it.
             */

            $recordsTotal = (clone $query)->count();

            if ($request->filled('status')) {
                $status = (string) $request->input('status');

                if (in_array($status, [
                    'draft',
                    'submitted',
                    'approved',
                    'partially_approved',
                    'rejected',
                    'cancelled',
                ], true)) {
                    $query->where('status', $status);
                }
            }

            if ($request->filled('department_id')) {
                $query->where(
                    'department_id',
                    (int) $request->input('department_id')
                );
            }

            if ($request->filled('priority')) {
                $priority = (string) $request->input('priority');

                if (in_array(
                    $priority,
                    ['normal', 'urgent'],
                    true
                )) {
                    $query->where('priority', $priority);
                }
            }

            if ($search !== '') {
                $term = addcslashes(PurchaseRequest::normalizeAnnualReference($search), '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where(
                        'request_no',
                        'like',
                        "%{$term}%"
                    )->orWhere('legacy_request_no', 'like', "%{$term}%")
                        ->orWhereHas(
                            'department',
                            function ($department) use ($term) {
                                $department->where(
                                    'name',
                                    'like',
                                    "%{$term}%"
                                );
                            }
                        )
                        ->orWhereHas(
                            'requester',
                            function ($requester) use ($term) {
                                $requester
                                    ->where(
                                        'username',
                                        'like',
                                        "%{$term}%"
                                    )
                                    ->orWhere(
                                        'email',
                                        'like',
                                        "%{$term}%"
                                    );
                            }
                        );
                });
            }

            $recordsFiltered = (clone $query)->count();

            $requests = $query
                ->with([
                    'department',
                    'requester',
                ])
                ->withCount('items')
                ->orderBy($sortColumn, $direction)
                ->orderBy('id', 'desc')
                ->offset($start)
                ->limit($length)
                ->get();

            /*
             * Calculate page totals using one grouped query.
             * Avoid N+1 queries.
             */

            $amounts = DB::table('purchase_request_items')
                ->whereIn(
                    'purchase_request_id',
                    $requests->pluck('id')->all()
                )
                ->select('purchase_request_id')
                ->selectRaw(
                    'COALESCE(SUM(quantity * COALESCE(estimated_unit_cost, 0)), 0) AS amount'
                )
                ->groupBy('purchase_request_id')
                ->pluck('amount', 'purchase_request_id');

            $data = $requests->map(
                function ($record) use ($amounts) {
                    return [
                        'id' => $record->id,

                        'request_no' => $record->request_no,

                        'request_date' => $record->request_date
                                ? $record->request_date
                                    ->format('Y-m-d')
                                : '',

                        'department_name' => $record->department?->name ?? '—',

                        'requested_by_name' => $record->requester?->username
                            ?? $record->requester?->email
                                ?? '—',

                        'priority' => $record->priority,

                        'items_count' => $record->items_count,

                        'estimated_amount' => (string) $amounts->get(
                            $record->id,
                            '0'
                        ),

                        'status' => $record->status,
                        'can_manage' => (int) $record->requested_by === (int) request()->user()->id,
                        'can_review' => (int) $record->requested_by !== (int) request()->user()->id,
                    ];
                }
            )->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data,
            ]);

        } catch (Throwable $e) {
            Log::error('Purchase Request DataTable failed', [
                'user_id' => $user?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => max(
                    0,
                    (int) $request->input('draw', 0)
                ),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Purchase requests could not be loaded.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 3. SHOW PURCHASE REQUEST
    |--------------------------------------------------------------------------
    */

    public function show(
        Request $request,
        PurchaseRequest $purchaseRequest
    ): JsonResponse {

        if (! $this->allowed($request, 'can_view') || (! $this->allowed($request, 'can_approve') && (int) $purchaseRequest->requested_by !== (int) $request->user()->id)) {
            return $this->denied();
        }

        try {
            $purchaseRequest->load([
                'department',
                'requester',
                'approver',
                'rejecter',
                'canceller',
                'items.item',
            ]);

            $data = $purchaseRequest->toArray();

            $data['items'] = $purchaseRequest->items
                ->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'item_id' => $item->item_id,
                        'item_name' => $item->item?->name ?? 'Unavailable item',
                        'item_code' => $item->item?->item_code,
                        'unit' => $item->item?->unit,
                        'quantity' => $item->quantity,
                        'approved_quantity' => $item->approved_quantity,
                        'estimated_unit_cost' => $item->estimated_unit_cost,
                        'remarks' => $item->remarks,
                        'approval_remarks' => $item->approval_remarks,
                    ];
                })
                ->values()
                ->all();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'view',
                $purchaseRequest->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 4. STORE PURCHASE REQUEST
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (! $this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validatePurchaseRequest($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        $itemsCheck = $this->validateItemMaster(
            $data['items']
        );

        if ($itemsCheck instanceof JsonResponse) {
            return $itemsCheck;
        }

        try {
            $cache = Cache::store('file');
            $token = $data['submission_token'] ?? (string) Str::uuid();
            $key = 'purchase-request-create:'.hash('sha256', $request->user()->id.'|'.$token);
            $fingerprint = hash('sha256', json_encode(collect($data)->except('submission_token')->all()));

            return $cache->lock($key.':lock', 30)->block(5, function () use ($cache, $key, $fingerprint, $request, $data) {
                if ($previous = $cache->get($key)) {
                    if ($previous['fingerprint'] !== $fingerprint) {
                        return response()->json(['success' => false, 'message' => 'This submission has already been saved. Open a new request for different items.'], 409);
                    }
                    $existing = PurchaseRequest::where('requested_by', $request->user()->id)->find($previous['id']);
                    if ($existing) {
                        return response()->json(['success' => true, 'message' => 'Purchase request already saved.', 'data' => ['id' => $existing->id, 'request_no' => $existing->request_no]]);
                    }
                }
                $record = DB::transaction(
                    function () use ($request, $data) {

                        $this->lockItems($data['items']);
                        $record = PurchaseRequest::query()->create([
                            'request_no' => app(PurchaseRequestNumbering::class)->next((int) substr($data['request_date'], 0, 4)),
                            'request_date' => $data['request_date'],
                            'department_id' => $data['department_id'],
                            'requested_by' => $request->user()->id,
                            'required_date' => $data['required_date'] ?? null,
                            'priority' => $data['priority'],
                            'remarks' => $data['remarks'] ?? null,
                            'status' => 'draft',
                        ]);

                        foreach ($data['items'] as $item) {
                            $record->items()->create([
                                'item_id' => $item['item_id'],
                                'quantity' => $item['quantity'],
                                'approved_quantity' => null,
                                'estimated_unit_cost' => $item['estimated_unit_cost'] ?? null,
                                'remarks' => $item['remarks'] ?? null,
                            ]);
                        }

                        return $record;
                    }, 5
                );

                $cache->put($key, ['id' => $record->id, 'fingerprint' => $fingerprint], now()->addDay());

                return response()->json([
                    'success' => true,
                    'message' => 'Purchase request '.$record->request_no.' created successfully.',
                    'data' => [
                        'id' => $record->id,
                        'request_no' => $record->request_no,
                    ],
                ], 201);

            });

        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());
        } catch (QueryException $e) {
            return $this->databaseFailure(
                $request,
                $e,
                'create'
            );

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'create'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 5. UPDATE DRAFT PURCHASE REQUEST
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        PurchaseRequest $purchaseRequest
    ): JsonResponse {

        if (! $this->allowed($request, 'can_edit') || (int) $purchaseRequest->requested_by !== (int) $request->user()->id) {
            return $this->denied();
        }

        $data = $this->validatePurchaseRequest($request, $purchaseRequest);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        $itemsCheck = $this->validateItemMaster(
            $data['items'], $purchaseRequest ?? null
        );

        if ($itemsCheck instanceof JsonResponse) {
            return $itemsCheck;
        }

        try {
            DB::transaction(function () use (

                $purchaseRequest,
                $data
            ) {

                $record = PurchaseRequest::query()
                    ->lockForUpdate()
                    ->findOrFail($purchaseRequest->id);

                if ($record->status !== 'draft') {
                    throw new \DomainException(
                        'Only draft purchase requests can be edited.'
                    );
                }

                if ((int) substr($data['request_date'], 0, 4) !== (int) $record->request_date->format('Y')) {
                    throw new \DomainException('The numbering year cannot change after a purchase request has been created.');
                }
                $this->lockItems($data['items'], $record);
                $record->update([
                    'request_date' => $data['request_date'],
                    'department_id' => $data['department_id'],
                    'required_date' => $data['required_date'] ?? null,
                    'priority' => $data['priority'],
                    'remarks' => $data['remarks'] ?? null,
                ]);

                /*
                 * Only draft request lines may be replaced.
                 * Use database transaction and parent lock.
                 */

                $record->items()->delete();

                foreach ($data['items'] as $item) {
                    $record->items()->create([
                        'item_id' => $item['item_id'],
                        'quantity' => $item['quantity'],
                        'approved_quantity' => null,
                        'estimated_unit_cost' => $item['estimated_unit_cost'] ?? null,
                        'remarks' => $item['remarks'] ?? null,
                    ]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Purchase request updated successfully.',
            ]);

        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());

        } catch (QueryException $e) {
            return $this->databaseFailure(
                $request,
                $e,
                'update',
                $purchaseRequest->id
            );

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'update',
                $purchaseRequest->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 6. SUBMIT FOR APPROVAL
    |--------------------------------------------------------------------------
    */

    public function submit(
        Request $request,
        PurchaseRequest $purchaseRequest
    ): JsonResponse {

        if (! $this->allowed($request, 'can_edit') || (int) $purchaseRequest->requested_by !== (int) $request->user()->id) {
            return $this->denied();
        }

        try {
            DB::transaction(function () use ($purchaseRequest) {

                $record = PurchaseRequest::query()
                    ->lockForUpdate()
                    ->findOrFail($purchaseRequest->id);

                if ($record->status !== 'draft') {
                    throw new \DomainException(
                        'Only draft requests can be submitted.'
                    );
                }

                if (! $record->items()->exists()) {
                    throw new \DomainException(
                        'Add at least one item before submission.'
                    );
                }

                $this->lockItems($record->items()->get()->toArray());
                $record->update([
                    'status' => 'submitted',
                    'submitted_at' => now(),
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Purchase request submitted for approval.',
            ]);

        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'submit',
                $purchaseRequest->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 7. APPROVE / PARTIALLY APPROVE
    |--------------------------------------------------------------------------
    */

    public function approve(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $service = app(PurchaseRequestApprovalService::class);
        if (! $request->user() || ! $service->can($request->user(), 'can_approve')) {
            return $this->denied();
        }
        try {
            $status = $service->approve($request->user(), $purchaseRequest->id, $request->all());

            return response()->json(['success' => true, 'status' => $status, 'message' => 'Purchase Request '.$purchaseRequest->request_no.' '.str_replace('_', ' ', $status).' successfully.']);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Please correct the approval information.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());
        } catch (Throwable $e) {
            return $this->unexpectedFailure($request, $e, 'approve', $purchaseRequest->id);
        }
    }

    public function reject(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $service = app(PurchaseRequestApprovalService::class);
        if (! $request->user() || ! $service->can($request->user(), 'can_approve')) {
            return $this->denied();
        }
        try {
            $service->reject($request->user(), $purchaseRequest->id, $request->all());
            $status = 'rejected';

            return response()->json(['success' => true, 'status' => $status, 'message' => 'Purchase Request '.$purchaseRequest->request_no.' '.str_replace('_', ' ', $status).' successfully.']);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => 'Please correct the approval information.', 'errors' => $e->errors()], 422);
        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());
        } catch (Throwable $e) {
            return $this->unexpectedFailure($request, $e, 'reject', $purchaseRequest->id);
        }
    }

    public function cancel(
        Request $request,
        PurchaseRequest $purchaseRequest
    ): JsonResponse {

        if (! $this->allowed($request, 'can_edit') || (int) $purchaseRequest->requested_by !== (int) $request->user()->id) {
            return $this->denied();
        }

        $validator = Validator::make(
            $request->all(),
            [
                'cancellation_reason' => [
                    'required',
                    'string',
                    'max:5000',
                ],
            ]
        );

        if ($validator->fails()) {
            return $this->validationFailure($validator);
        }

        $data = $validator->validated();

        try {
            DB::transaction(function () use (
                $request,
                $purchaseRequest,
                $data
            ) {

                $record = PurchaseRequest::query()
                    ->lockForUpdate()
                    ->findOrFail($purchaseRequest->id);

                if (! in_array($record->status, [
                    'draft',
                    'submitted',
                ], true)) {
                    throw new \DomainException(
                        'This purchase request cannot be cancelled.'
                    );
                }

                $record->update([
                    'status' => 'cancelled',
                    'cancelled_by' => $request->user()->id,
                    'cancelled_at' => now(),
                    'cancellation_reason' => $data['cancellation_reason'],
                ]);
            });

            return response()->json([
                'success' => true,
                'message' => 'Purchase request cancelled successfully.',
            ]);

        } catch (\DomainException $e) {
            return $this->businessError($e->getMessage());

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'cancel',
                $purchaseRequest->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 10. PURCHASE REQUEST VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validatePurchaseRequest(
        Request $request,
        ?PurchaseRequest $existing = null
    ): array|JsonResponse {

        $validator = Validator::make(
            $request->all(),
            [
                'submission_token' => ['nullable', 'uuid'],
                'request_date' => [
                    'required',
                    'date_format:Y-m-d',
                    'after_or_equal:1000-01-01',
                    'before_or_equal:9999-12-31',
                ],

                'department_id' => [
                    'required',
                    'integer',
                    'exists:departments,id',
                ],

                'required_date' => [
                    'nullable',
                    'date',
                    'after_or_equal:request_date',
                ],

                'priority' => [
                    'required',
                    'in:normal,urgent',
                ],

                'remarks' => [
                    'nullable',
                    'string',
                    'max:5000',
                ],

                'items' => [
                    'required',
                    'array',
                    'min:1',
                    'max:100',
                ],

                'items.*.item_id' => [
                    'required',
                    'integer',
                    'min:1',
                    'distinct',
                ],

                'items.*.quantity' => [
                    'required',
                    'numeric',
                    'gt:0',
                    'max:99999999999.999',
                    'decimal:0,3',
                ],

                'items.*.estimated_unit_cost' => [
                    'nullable',
                    'numeric',
                    'min:0',
                    'max:9999999999.9999',
                    'decimal:0,4',
                ],

                'items.*.remarks' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],
            ],
            [
                'items.required' => 'Add at least one requested item.',

                'items.*.item_id.required' => 'Please select an item.',

                'items.*.item_id.distinct' => 'The same item cannot be selected twice.',

                'items.*.quantity.gt' => 'Requested quantity must be greater than zero.',

                'department_id.required' => 'Please select the requesting department.',
            ]
        );

        if ($validator->fails()) {
            return $this->validationFailure($validator);
        }

        $data = $validator->validated();
        if ($data['request_date'] < now('Africa/Mogadishu')->toDateString() && $existing?->request_date?->format('Y-m-d') !== $data['request_date'] && ! $this->allowed($request, 'can_approve')) {
            return $this->businessError('Approval permission is required to backdate a purchase request.');
        }
        $department = Department::find($data['department_id']);
        if (! $department?->is_active) {
            return $this->businessError('Select an active department.');
        }
        $departmentId = $request->user()->employee?->department_id;
        if (! $this->allowed($request, 'can_approve') && $departmentId && (int) $data['department_id'] !== (int) $departmentId) {
            return $this->denied();
        }

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | 11. ITEM MASTER AVAILABILITY
    |--------------------------------------------------------------------------
    */

    private function lockItems(array $lines, ?PurchaseRequest $record = null): void
    {
        $ids = collect($lines)->pluck('item_id')->unique()->sort()->values();
        $items = Item::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $historical = $record?->items()->pluck('item_id')->all() ?? [];
        foreach ($ids as $id) {
            $item = $items->get($id);
            if (! $item || ((! $item->is_active || ! $item->category->is_active) && ! in_array((int) $id, $historical, true))) {
                throw new \DomainException('One or more items are inactive or unavailable. Review the request lines.');
            }
        }
    }

    public function itemOptions(Request $request): JsonResponse
    {
        if (! $this->allowed($request, 'can_create') && ! $this->allowed($request, 'can_edit')) {
            return $this->denied();
        }
        $term = addcslashes(mb_substr(trim((string) $request->input('q', '')), 0, 100), '%_\\');
        $page = Item::selectable()->where(fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('item_code', 'like', "%{$term}%"))
            ->orderBy('name')->paginate(20, ['id', 'item_code', 'name', 'unit', 'purchase_cost'], 'page', max(1, (int) $request->input('page', 1)));

        return response()->json(['results' => $page->map(fn ($i) => ['id' => $i->id, 'text' => $i->item_code.' — '.$i->name, 'unit' => $i->unit, 'purchase_cost' => $i->purchase_cost]), 'pagination' => ['more' => $page->hasMorePages()]]);
    }

    private function validateItemMaster(array $items, ?PurchaseRequest $record = null): ?JsonResponse
    {
        $historical = $record?->items()->pluck('item_id')->all() ?? [];
        $available = Item::selectable()->whereIn('id', collect($items)->pluck('item_id'))->pluck('id')->all();
        foreach ($items as $line) {
            if (! in_array((int) $line['item_id'], $available, true) && ! in_array((int) $line['item_id'], $historical, true)) {
                return $this->businessError('Select active inventory items for new request lines.');
            }
        }

        return null;
    }

    private function allowed(
        Request $request,
        string $permission
    ): bool {

        return app(PermissionService::class)->can($request->user(), self::SUBMENU_ROUTE, $permission);
    }

    private function validationFailure(
        \Illuminate\Validation\Validator $validator
    ): JsonResponse {

        return response()->json([
            'success' => false,
            'message' => 'Please correct the highlighted information.',
            'errors' => $validator->errors()->toArray(),
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | 16. BUSINESS VALIDATION ERROR
    |--------------------------------------------------------------------------
    */

    private function businessError(
        string $message
    ): JsonResponse {

        return response()->json([
            'success' => false,
            'message' => $message,
        ], 422);
    }

    /*
    |--------------------------------------------------------------------------
    | 17. DATABASE FAILURE HANDLER
    |--------------------------------------------------------------------------
    */

    private function databaseFailure(
        Request $request,
        QueryException $e,
        string $action,
        ?int $requestId = null
    ): JsonResponse {

        Log::error('Purchase Request database operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'purchase_request_id' => $requestId,
            'exception' => $e,
        ]);

        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 1062) {
            return response()->json([
                'success' => false,
                'message' => 'A duplicate purchase request value was detected.',
            ], 409);
        }

        if (in_array($code, [1451, 1452], true)) {
            return response()->json([
                'success' => false,
                'message' => 'The operation conflicts with related hospital records.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' => 'The purchase request could not be saved because of a database constraint.',
        ], 500);
    }

    /*
    |--------------------------------------------------------------------------
    | 18. UNEXPECTED FAILURE HANDLER
    |--------------------------------------------------------------------------
    */

    private function unexpectedFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $requestId = null
    ): JsonResponse {

        Log::error('Purchase Request operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'purchase_request_id' => $requestId,
            'exception' => $e,
        ]);

        return response()->json([
            'success' => false,
            'message' => 'An unexpected error prevented the operation. Please contact the administrator if it continues.',
        ], 500);
    }

    /*
    |--------------------------------------------------------------------------
    | 19. ACCESS DENIED
    |--------------------------------------------------------------------------
    */

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
        ], 403);
    }
}
