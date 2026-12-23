<?php

namespace App\Http\Controllers;

use App\Models\City;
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

class CityController extends Controller
{
    private const SUBMENU_ROUTE = 'cities.index';

    public function __construct(
        private readonly PermissionService $permissions
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | INDEX / SERVER-SIDE DATATABLES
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
            try {
                $states = State::query()
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                        'is_active',
                    ]);

                return view('locations.cities.index', [
                    'states' => $states,
                    'canCreate' => $this->allowed(
                        $request,
                        'can_create'
                    ),
                    'canEdit' => $this->allowed(
                        $request,
                        'can_edit'
                    ),
                ]);

            } catch (Throwable $e) {
                Log::error('Cities page failed', [
                    'user_id' => $request->user()?->id,
                    'exception' => $e,
                ]);

                return view('locations.cities.index', [
                    'states' => collect(),
                    'canCreate' => false,
                    'canEdit' => false,
                    'lookupError' => true,
                ]);
            }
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
                0 => 'cities.id',
                1 => 'cities.name',
                2 => 'states.name',
                3 => 'cities.code',
                4 => 'cities.is_active',
                5 => 'cities.created_at',
            ];

            $columnIndex = (int) $request->input(
                'order.0.column',
                1
            );

            $sortColumn = $columns[$columnIndex] ?? 'cities.name';

            $direction = strtolower(
                (string) $request->input(
                    'order.0.dir',
                    'asc'
                )
            ) === 'desc' ? 'desc' : 'asc';

            $baseQuery = City::query()
                ->join(
                    'states',
                    'states.id',
                    '=',
                    'cities.state_id'
                );

            $total = City::query()->count();

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $baseQuery->where(function ($query) use ($term) {
                    $query
                        ->where(
                            'cities.name',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'states.name',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'cities.code',
                            'like',
                            "%{$term}%"
                        );
                });
            }

            $stateFilter = $request->input('state_id');

            if (
                $stateFilter !== null &&
                $stateFilter !== '' &&
                ctype_digit((string) $stateFilter)
            ) {
                $baseQuery->where(
                    'cities.state_id',
                    (int) $stateFilter
                );
            }

            $filtered = (clone $baseQuery)->count();

            $cities = $baseQuery
                ->orderBy($sortColumn, $direction)
                ->orderBy('cities.id')
                ->skip($start)
                ->take($length)
                ->get([
                    'cities.id',
                    'cities.state_id',
                    'cities.name',
                    'cities.code',
                    'cities.is_active',
                    'cities.created_at',
                    'states.name as state_name',
                    'states.is_active as state_is_active',
                ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $cities->map(
                    function ($city) {
                        return [
                            'id' => (int) $city->id,
                            'state_id' => (int) $city->state_id,
                            'state_name' => $city->state_name,
                            'state_is_active' =>
                                (bool) $city->state_is_active,
                            'name' => $city->name,
                            'code' => $city->code,
                            'is_active' =>
                                (bool) $city->is_active,
                            'created_at' =>
                                $city->created_at
                                    ? date(
                                    'Y-m-d H:i',
                                    strtotime(
                                        (string) $city->created_at
                                    )
                                )
                                    : null,
                        ];
                    }
                )->values()->all(),
            ]);

        } catch (Throwable $e) {
            Log::error('City listing failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' =>
                    'Unable to load cities. Please try again.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | STORE CITY
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateCity($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            City::query()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'City created successfully.',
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
    | UPDATE CITY
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        City $city
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateCity($request, $city);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $city->update($data);

            return response()->json([
                'success' => true,
                'message' => 'City updated successfully.',
            ]);

        } catch (QueryException $e) {
            return $this->databaseFailure($request, $e);

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'update',
                $city->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE
    |--------------------------------------------------------------------------
    */

    public function toggleStatus(
        Request $request,
        City $city
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            $city->load('state');

            if (
                !$city->is_active &&
                !$city->state?->is_active
            ) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Activate the parent state before activating this city.',
                ], 422);
            }

            $city->is_active = !$city->is_active;
            $city->save();

            return response()->json([
                'success' => true,
                'message' => $city->is_active
                    ? 'City activated successfully.'
                    : 'City deactivated successfully.',
            ]);

        } catch (QueryException $e) {
            return $this->databaseFailure($request, $e);

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'change status',
                $city->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DEPENDENT DROPDOWN
    |--------------------------------------------------------------------------
    |
    | Only active cities in an active state are returned.
    | This endpoint is for authenticated workflows.
    |
    */

    public function byState(
        Request $request,
        State $state
    ): JsonResponse {
        $user = $request->user();

        if (!$user || !$user->isActive()) {
            return $this->denied();
        }

        /*
         * Read access to the Cities master list.
         * Other modules can later use a specifically
         * authorized location lookup endpoint if needed.
         */
        if (!$this->allowed($request, 'can_view')) {
            return $this->denied();
        }

        try {
            if (!$state->is_active) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                ]);
            }

            $cities = City::query()
                ->where('state_id', $state->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'state_id']);

            return response()->json([
                'success' => true,
                'data' => $cities,
            ]);

        } catch (Throwable $e) {
            Log::error('Dependent city lookup failed', [
                'user_id' => $user->id,
                'state_id' => $state->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load cities.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validateCity(
        Request $request,
        ?City $city = null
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
                'state_id' => [
                    'required',
                    'integer',
                    Rule::exists('states', 'id')
                        ->where('is_active', true),
                ],
                'name' => [
                    'required',
                    'string',
                    'max:150',
                    Rule::unique('cities', 'name')
                        ->where(
                            'state_id',
                            $input['state_id'] ?? null
                        )
                        ->ignore($city?->id),
                ],
                'code' => [
                    'nullable',
                    'string',
                    'max:20',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique('cities', 'code')
                        ->where(
                            'state_id',
                            $input['state_id'] ?? null
                        )
                        ->ignore($city?->id),
                ],
                'is_active' => [
                    'required',
                    'boolean',
                ],
            ],
            [
                'state_id.required' =>
                    'Please select a state.',
                'state_id.exists' =>
                    'Select an active state.',
                'name.required' =>
                    'City name is required.',
                'name.unique' =>
                    'This city already exists in the selected state.',
                'code.unique' =>
                    'This code is already used in the selected state.',
                'code.regex' =>
                    'Code may contain letters, numbers, hyphens and underscores only.',
                'is_active.required' =>
                    'Please select a city status.',
            ]
        );

        try {
            $validator->after(function ($validator) use (
                $input,
                $city
            ) {
                if (
                    $validator->errors()->has('name') ||
                    $validator->errors()->has('state_id')
                ) {
                    return;
                }

                $duplicate = City::query()
                    ->where(
                        'state_id',
                        (int) $input['state_id']
                    )
                    ->whereRaw(
                        'LOWER(name) = LOWER(?)',
                        [$input['name']]
                    )
                    ->when(
                        $city,
                        fn ($query) =>
                        $query->whereKeyNot($city->id)
                    )
                    ->exists();

                if ($duplicate) {
                    $validator->errors()->add(
                        'name',
                        'This city already exists in the selected state.'
                    );
                }
            });

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Please correct the highlighted fields.',
                    'errors' => $validator->errors()->toArray(),
                ], 422);
            }

            $validated = $validator->validated();

            $validated['code'] = $validated['code'] ?? null;

            return $validated;

        } catch (Throwable $e) {
            Log::error('City validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to validate city information.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESS CONTROL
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

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' =>
                'You do not have permission to perform this action.',
        ], 403);
    }

    /*
    |--------------------------------------------------------------------------
    | DATABASE ERRORS
    |--------------------------------------------------------------------------
    */

    private function databaseFailure(
        Request $request,
        QueryException $e
    ): JsonResponse {
        Log::error('City database operation failed', [
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        $code = (int) ($e->errorInfo[1] ?? 0);

        if ($code === 1062) {
            return response()->json([
                'success' => false,
                'message' =>
                    'A city with this name or code already exists in the selected state.',
            ], 409);
        }

        if (in_array($code, [1451, 1452], true)) {
            return response()->json([
                'success' => false,
                'message' =>
                    'This operation conflicts with related hospital records.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to save the city. Please contact the administrator if this continues.',
        ], 500);
    }

    private function unexpectedFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $cityId = null
    ): JsonResponse {
        Log::error('City operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'city_id' => $cityId,
            'exception' => $e,
        ]);

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to complete the city operation. Please try again.',
        ], 500);
    }
}
