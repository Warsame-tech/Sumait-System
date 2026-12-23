<?php

namespace App\Http\Controllers;

use App\Models\State;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class StateController extends Controller
{
    private const SUBMENU_ROUTE = 'states.index';

    public function __construct(
        private readonly PermissionService $permissions
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | LIST STATES / SERVER-SIDE DATATABLE
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$request->ajax()) {
            return view('locations.states.index', [
                'canCreate' => $this->allowed(
                    $request,
                    'can_create'
                ),
                'canEdit' => $this->allowed(
                    $request,
                    'can_edit'
                ),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $length = (int) $request->input('length', 10);

            if (!in_array($length, [10, 25, 50, 100], true)) {
                $length = 10;
            }

            $start = max(
                0,
                (int) $request->input('start', 0)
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
                0 => 'id',
                1 => 'name',
                2 => 'code',
                3 => 'is_active',
                4 => 'created_at',
            ];

            $columnIndex = (int) $request->input(
                'order.0.column',
                1
            );

            $sortColumn = $columns[$columnIndex] ?? 'name';

            $direction = strtolower(
                (string) $request->input(
                    'order.0.dir',
                    'asc'
                )
            ) === 'desc' ? 'desc' : 'asc';

            $total = State::query()->count();

            $query = State::query();

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where(
                        'name',
                        'like',
                        "%{$term}%"
                    )->orWhere(
                        'code',
                        'like',
                        "%{$term}%"
                    );
                });
            }

            $filtered = (clone $query)->count();

            $states = $query
                ->orderBy($sortColumn, $direction)
                ->orderBy('id', 'asc')
                ->skip($start)
                ->take($length)
                ->get([
                    'id',
                    'name',
                    'code',
                    'is_active',
                    'created_at',
                ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $states->map(
                    fn (State $state) => [
                        'id' => $state->id,
                        'name' => $state->name,
                        'code' => $state->code,
                        'is_active' =>
                            (bool) $state->is_active,
                        'created_at' =>
                            $state->created_at?->format(
                                'Y-m-d H:i'
                            ),
                    ]
                )->values()->all(),
            ]);

        } catch (Throwable $e) {
            Log::error('State listing failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' =>
                    'Unable to load states. Please try again.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE STATE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateState($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            State::query()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'State created successfully.',
            ], 201);

        } catch (QueryException $e) {
            return $this->databaseFailure($request, $e);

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
    | UPDATE STATE
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        State $state
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateState(
            $request,
            $state
        );

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $state->update($data);

            return response()->json([
                'success' => true,
                'message' => 'State updated successfully.',
            ]);

        } catch (QueryException $e) {
            return $this->databaseFailure($request, $e);

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'update',
                $state->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE STATE
    |--------------------------------------------------------------------------
    */

    public function toggleStatus(
        Request $request,
        State $state
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            $state->is_active = !$state->is_active;
            $state->save();

            return response()->json([
                'success' => true,
                'message' => $state->is_active
                    ? 'State activated successfully.'
                    : 'State deactivated successfully.',
                'is_active' => (bool) $state->is_active,
            ]);

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'change status',
                $state->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validateState(
        Request $request,
        ?State $state = null
    ): array|JsonResponse {
        $input = $request->all();

        if (is_string($input['name'] ?? null)) {
            $input['name'] = trim(
                preg_replace(
                    '/\s+/u',
                    ' ',
                    $input['name']
                ) ?? $input['name']
            );
        }

        if (is_string($input['code'] ?? null)) {
            $code = strtoupper(trim($input['code']));

            $input['code'] = $code === ''
                ? null
                : $code;
        }

        $validator = Validator::make(
            $input,
            [
                'name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('states', 'name')
                        ->ignore($state?->id),
                ],
                'code' => [
                    'nullable',
                    'string',
                    'max:20',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique('states', 'code')
                        ->ignore($state?->id),
                ],
                'is_active' => [
                    'required',
                    'boolean',
                ],
            ],
            [
                'name.required' =>
                    'State name is required.',
                'name.unique' =>
                    'This state already exists.',
                'name.max' =>
                    'State name cannot exceed 150 characters.',
                'code.unique' =>
                    'This state code is already in use.',
                'code.regex' =>
                    'Code may contain letters, numbers, hyphens and underscores only.',
                'is_active.required' =>
                    'Please select the state status.',
                'is_active.boolean' =>
                    'State status must be Active or Inactive.',
            ]
        );

        /*
         * Check case-insensitive duplicates explicitly.
         * This also protects databases using a case-sensitive
         * collation for the name field.
         */
        $validator->after(function ($validator) use (
            $input,
            $state
        ) {
            if (
                $validator->errors()->has('name') ||
                !is_string($input['name'] ?? null)
            ) {
                return;
            }

            $exists = State::query()
                ->whereRaw(
                    'LOWER(name) = LOWER(?)',
                    [$input['name']]
                )
                ->when(
                    $state,
                    fn ($query) =>
                    $query->where(
                        'id',
                        '!=',
                        $state->id
                    )
                )
                ->exists();

            if ($exists) {
                $validator->errors()->add(
                    'name',
                    'This state already exists.'
                );
            }
        });

        try {
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Please correct the highlighted fields.',
                    'errors' =>
                        $validator->errors()->toArray(),
                ], 422);
            }

            $validated = $validator->validated();

            $validated['code'] =
                $validated['code'] ?? null;

            return $validated;

        } catch (Throwable $e) {
            Log::error('State validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to validate state information.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PERMISSION CHECK
    |--------------------------------------------------------------------------
    */

    private function allowed(
        Request $request,
        string $permission
    ): bool {
        return $this->permissions->can(
            $request->user(),
            self::SUBMENU_ROUTE,
            $permission
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE ERROR RESPONSES
    |--------------------------------------------------------------------------
    */

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' =>
                'You do not have permission to perform this action.',
        ], 403);
    }

    private function databaseFailure(
        Request $request,
        QueryException $e
    ): JsonResponse {
        Log::error('State database operation failed', [
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 1062) {
            return response()->json([
                'success' => false,
                'message' =>
                    'A state with this name or code already exists.',
            ], 409);
        }

        if (in_array($code, [1451, 1452], true)) {
            return response()->json([
                'success' => false,
                'message' =>
                    'This operation conflicts with related records.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to save the state. Please contact the administrator if the problem continues.',
        ], 500);
    }

    private function unexpectedFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $stateId = null
    ): JsonResponse {
        Log::error('State operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'state_id' => $stateId,
            'exception' => $e,
        ]);

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to complete the state operation. Please try again.',
        ], 500);
    }
}
