<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Permission;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class DepartmentController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->isActive()) {
            abort(403, 'Access denied.');
        }

        if (!$request->ajax()) {
            if (!$this->allowed($request, 'can_view')) {
                abort(403, 'Access denied.');
            }

            return view('management.departments.index', [
                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        if (!$this->allowed($request, 'can_view')) {
            return $this->denied();
        }

        try {
            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true)
                ? $length
                : 10;

            $start = max(0, (int) $request->input('start', 0));
            $page = intdiv($start, $length) + 1;
            $draw = max(0, (int) $request->input('draw', 0));

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            $columns = [
                0 => 'id',
                1 => 'name',
                2 => 'code',
                3 => 'department_type',
                4 => 'has_consultation',
                5 => 'has_admission',
                6 => 'is_active',
            ];

            $index = (int) $request->input('order.0.column', 1);
            $sortColumn = $columns[$index] ?? 'name';

            $direction = strtolower(
                (string) $request->input('order.0.dir', 'asc')
            ) === 'desc' ? 'desc' : 'asc';

            $query = Department::query();
            $total = Department::query()->count();

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('code', 'like', "%{$term}%")
                        ->orWhere('department_type', 'like', "%{$term}%");
                });
            }

            $departments = $query
                ->orderBy($sortColumn, $direction)
                ->orderBy('id')
                ->paginate(
                    $length,
                    [
                        'id',
                        'name',
                        'code',
                        'department_type',
                        'has_consultation',
                        'has_admission',
                        'is_active',
                    ],
                    'page',
                    $page
                );

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $departments->total(),
                'data' => $departments->getCollection()
                    ->map(fn ($department) => [
                        'id' => $department->id,
                        'name' => $department->name,
                        'code' => $department->code,
                        'type' => $department->department_type,
                        'has_consultation' =>
                            (bool) $department->has_consultation,
                        'has_admission' =>
                            (bool) $department->has_admission,
                        'is_active' =>
                            (bool) $department->is_active,
                    ])
                    ->values(),
            ]);

        } catch (Throwable $e) {
            Log::error('Department list failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => max(0, (int) $request->input('draw', 0)),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Departments could not be loaded. Please try again.',
            ], 500);
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateDepartment($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            Department::query()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'Department created successfully.',
            ], 201);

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

    public function update(
        Request $request,
        Department $department
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateDepartment($request, $department);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $department->update($data);

            return response()->json([
                'success' => true,
                'message' => 'Department updated successfully.',
            ]);

        } catch (QueryException $e) {
            return $this->databaseFailure(
                $request,
                $e,
                'update',
                $department->id
            );

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'update',
                $department->id
            );
        }
    }

    public function toggleStatus(
        Request $request,
        Department $department
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            $department->is_active = !$department->is_active;
            $department->save();

            return response()->json([
                'success' => true,
                'message' => $department->is_active
                    ? 'Department activated successfully.'
                    : 'Department deactivated successfully.',
            ]);

        } catch (QueryException $e) {
            return $this->databaseFailure(
                $request,
                $e,
                'change status',
                $department->id
            );

        } catch (Throwable $e) {
            return $this->unexpectedFailure(
                $request,
                $e,
                'change status',
                $department->id
            );
        }
    }

    /**
     * Return safe, field-specific validation messages.
     */
    private function validateDepartment(
        Request $request,
        ?Department $department = null
    ): array|JsonResponse {
        $input = $request->all();

        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        if (isset($input['code']) && is_string($input['code'])) {
            $input['code'] = strtoupper(trim($input['code']));
        }

        $validator = Validator::make(
            $input,
            [
                'name' => [
                    'required',
                    'string',
                    'max:150',
                ],
                'code' => [
                    'required',
                    'string',
                    'max:50',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique('departments', 'code')
                        ->ignore($department?->id),
                ],
                'type' => [
                    'required',
                    Rule::in([
                        'clinical',
                        'diagnostic',
                        'administrative',
                        'support',
                    ]),
                ],
                'has_consultation' => [
                    'required',
                    'boolean',
                ],
                'has_admission' => [
                    'required',
                    'boolean',
                ],
                'is_active' => [
                    'required',
                    'boolean',
                ],
            ],
            [
                'name.required' => 'Department name is required.',
                'name.max' => 'Department name cannot exceed 150 characters.',
                'code.required' => 'Department code is required.',
                'code.unique' => 'Department code is already in use.',
                'code.regex' =>
                    'Department code may contain letters, numbers, hyphens and underscores only.',
                'type.required' => 'Please select a department type.',
                'type.in' =>
                    'Department type must be Clinical, Diagnostic, Administrative or Support.',
                'has_consultation.boolean' =>
                    'Consultation setting must be Yes or No.',
                'has_admission.boolean' =>
                    'Admission setting must be Yes or No.',
                'is_active.boolean' =>
                    'Department status must be Active or Inactive.',
            ]
        );

        try {
            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please correct the following fields.',
                    'errors' => $validator->errors()->toArray(),
                ], 422);
            }

            return $validator->validated();

        } catch (Throwable $e) {
            Log::error('Department validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to validate department information. Please try again.',
            ], 500);
        }
    }

    /**
     * Translate known database constraint errors
     * without exposing internal database messages.
     */
    private function databaseFailure(
        Request $request,
        QueryException $e,
        string $action,
        ?int $departmentId = null
    ): JsonResponse {
        Log::error('Department database operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'department_id' => $departmentId,
            'exception' => $e,
        ]);

        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        if ($driverCode === 1062) {
            return response()->json([
                'success' => false,
                'message' =>
                    'A department with this code already exists. Please use a different code.',
            ], 409);
        }

        if (in_array($driverCode, [1451, 1452], true)) {
            return response()->json([
                'success' => false,
                'message' =>
                    'This operation conflicts with related hospital records.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'The department could not be saved because of a database constraint. Please check the information or contact the administrator.',
        ], 500);
    }

    private function unexpectedFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $departmentId = null
    ): JsonResponse {
        Log::error('Department operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'department_id' => $departmentId,
            'exception' => $e,
        ]);

        return response()->json([
            'success' => false,
            'message' =>
                'An unexpected error prevented this department from being saved. Please contact the administrator if it continues.',
        ], 500);
    }

    /**
     * Enforce permissions independently of the sidebar.
     */
    private function allowed(
        Request $request,
        string $permission
    ): bool {
        if (!in_array($permission, [
            'can_view',
            'can_create',
            'can_edit',
        ], true)) {
            return false;
        }

        $user = $request->user();

        if (!$user || !$user->isActive() || !$user->group_id) {
            return false;
        }

        try {
            return Permission::query()
                ->where('group_id', $user->group_id)
                ->where($permission, true)
                ->whereHas('submenu', function ($query) {
                    $query
                        ->where('route_name', 'departments.index')
                        ->where('is_active', true);
                })
                ->exists();

        } catch (Throwable $e) {
            Log::error('Department permission check failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
        ], 403);
    }
}
