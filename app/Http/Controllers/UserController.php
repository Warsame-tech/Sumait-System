<?php

namespace App\Http\Controllers;

use App\Models\Dashboard;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class UserController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | USERS MANAGEMENT
    |--------------------------------------------------------------------------
    | One or more dashboards must be assigned to every saved user.
    | Exactly one assigned dashboard must be the default.
    | User + dashboard updates are saved within a transaction.
    */

    public function index(Request $request): View|JsonResponse
    {
        $actor = $request->user();

        if (!$actor || !$actor->isActive()) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$request->ajax()) {
            $groups = collect();
            $employees = collect();
            $dashboards = collect();
            $lookupError = false;

            try {
                $groups = Group::query()
                    ->active()
                    ->orderBy('name')
                    ->get(['id', 'name']);

                $employees = Employee::query()
                    ->active()
                    ->orderBy('first_name')
                    ->orderBy('id')
                    ->get([
                        'id',
                        'employee_no',
                        'first_name',
                        'middle_name',
                        'last_name',
                    ])
                    ->map(fn (Employee $employee) => [
                        'id' => $employee->id,
                        'name' => $employee->employee_no
                            . ' — ' . $employee->full_name,
                    ]);

                /*
                 * Reuse the existing Dashboard model.
                 * Avoid assuming that dashboards have a specific
                 * status column.
                 */
                $dashboards = Dashboard::query()
                    ->orderBy('id')
                    ->get()
                    ->map(function (Dashboard $dashboard) {
                        $label = $dashboard->name
                            ?? $dashboard->title
                            ?? $dashboard->display_name
                            ?? ('Dashboard #' . $dashboard->id);

                        return [
                            'id' => $dashboard->id,
                            'name' => (string) $label,
                        ];
                    });

            } catch (Throwable $e) {
                $lookupError = true;

                Log::error('User management lookups failed', [
                    'actor_id' => $actor->id,
                    'exception' => $e,
                ]);
            }

            return view('management.users.index', [
                'groups' => $groups,
                'employees' => $employees,
                'dashboards' => $dashboards,
                'lookupError' => $lookupError,
                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $length = (int) $request->input('length', 10);

            if (!in_array($length, [10, 25, 50, 100], true)) {
                $length = 10;
            }

            $start = max(0, (int) $request->input('start', 0));
            $page = intdiv($start, $length) + 1;

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0,
                100
            );

            $sortColumns = [
                0 => 'users.id',
                1 => 'users.username',
                2 => 'users.email',
                3 => 'users.group_id',
                4 => 'users.employee_id',
                6 => 'users.is_active',
                7 => 'users.last_login_at',
            ];

            $orderIndex = (int) $request->input(
                'order.0.column', 1
            );

            $sortColumn = $sortColumns[$orderIndex]
                ?? 'users.username';

            $direction = strtolower(
                (string) $request->input('order.0.dir', 'asc')
            ) === 'desc' ? 'desc' : 'asc';

            $total = User::query()->count();

            $query = User::query()->with([
                'group',
                'employee',
                'dashboards',
            ]);

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where(
                            'users.username',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'users.email',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhereHas(
                            'group',
                            fn ($g) => $g->where(
                                'name',
                                'like',
                                "%{$term}%"
                            )
                        )
                        ->orWhereHas(
                            'employee',
                            fn ($e) => $e
                                ->where(
                                    'first_name',
                                    'like',
                                    "%{$term}%"
                                )
                                ->orWhere(
                                    'last_name',
                                    'like',
                                    "%{$term}%"
                                )
                                ->orWhere(
                                    'employee_no',
                                    'like',
                                    "%{$term}%"
                                )
                        )
                        ->orWhereHas(
                            'dashboards',
                            fn ($d) => $d->where(
                                'name',
                                'like',
                                "%{$term}%"
                            )
                        );
                });
            }

            $users = $query
                ->orderBy($sortColumn, $direction)
                ->orderBy('users.id')
                ->paginate(
                    $length,
                    ['users.*'],
                    'page',
                    $page
                );

            $currentUserId = (int) $actor->id;

            $rows = $users->getCollection()
                ->map(function (User $user) use ($currentUserId) {
                    $assigned = $user->dashboards
                        ->map(function (Dashboard $dashboard) {
                            return [
                                'id' => (int) $dashboard->id,
                                'name' => (string) (
                                    $dashboard->name
                                    ?? $dashboard->title
                                    ?? $dashboard->display_name
                                    ?? ('Dashboard #' . $dashboard->id)
                                ),
                                'is_default' =>
                                    (bool) $dashboard->pivot->is_default,
                            ];
                        })
                        ->values();

                    $default = $assigned->firstWhere(
                        'is_default',
                        true
                    );

                    return [
                        'id' => $user->id,
                        'username' => $user->username,
                        'email' => $user->email,
                        'group_id' => $user->group_id,
                        'group_name' =>
                            $user->group?->name ?? '—',
                        'group_is_active' =>
                            (bool) ($user->group?->is_active ?? false),

                        'employee_id' => $user->employee_id,
                        'employee_name' =>
                            $user->employee?->full_name,
                        'employee_no' =>
                            $user->employee?->employee_no,

                        'is_active' => (bool) $user->is_active,
                        'must_change_password' =>
                            (bool) $user->must_change_password,
                        'last_login_at' =>
                            $user->last_login_at?->format('Y-m-d H:i'),

                        'dashboards' => $assigned,
                        'dashboard_ids' => $assigned
                            ->pluck('id')
                            ->all(),
                        'dashboard_names' => $assigned
                            ->pluck('name')
                            ->implode(', '),
                        'dashboard_count' => $assigned->count(),

                        'default_dashboard_id' =>
                            $default['id'] ?? null,
                        'default_dashboard_name' =>
                            $default['name'] ?? null,

                        'is_self' =>
                            (int) $user->id === $currentUserId,
                        'is_super_admin' =>
                            $user->group?->name
                            === 'Super Administrator',
                    ];
                })
                ->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $users->total(),
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('User management listing failed', [
                'actor_id' => $actor->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load users.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE USER WITH DASHBOARDS
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateUser($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $newUser = DB::transaction(function () use ($data) {
                $dashboardIds = $data['dashboard_ids'];
                $defaultId = (int) $data['default_dashboard_id'];

                unset(
                    $data['dashboard_ids'],
                    $data['default_dashboard_id']
                );

                $user = User::query()->create($data);

                $this->syncDashboards(
                    $user,
                    $dashboardIds,
                    $defaultId
                );

                return $user;
            });

            return response()->json([
                'success' => true,
                'message' =>
                    'User and dashboard assignments created successfully.',
                'user_id' => $newUser->id,
            ], 201);

        } catch (Throwable $e) {
            return $this->failure($request, $e, 'create');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE USER AND DASHBOARDS
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        User $user
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateUser($request, $user);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            return DB::transaction(function () use (
                $request,
                $user,
                $data
            ) {
                $locked = User::query()
                    ->whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($this->wouldRemoveOwnAccess(
                    $request,
                    $locked,
                    $data
                )) {
                    return $this->conflict(
                        'You cannot deactivate your own account or change your own group or employee assignment here.'
                    );
                }

                if ($this->wouldRemoveLastAdministrator(
                    $locked,
                    $data
                )) {
                    return $this->conflict(
                        'The last active Super Administrator account must be preserved.'
                    );
                }

                $dashboardIds = $data['dashboard_ids'];
                $defaultId = (int) $data['default_dashboard_id'];

                unset(
                    $data['dashboard_ids'],
                    $data['default_dashboard_id'],
                    $data['password'],
                    $data['password_confirmation']
                );

                $locked->update($data);

                $this->syncDashboards(
                    $locked,
                    $dashboardIds,
                    $defaultId
                );

                return response()->json([
                    'success' => true,
                    'message' =>
                        'User and dashboard assignments updated successfully.',
                ]);
            });

        } catch (Throwable $e) {
            return $this->failure(
                $request,
                $e,
                'update',
                $user->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SYNCHRONIZE USER DASHBOARDS
    |--------------------------------------------------------------------------
    */

    private function syncDashboards(
        User $user,
        array $dashboardIds,
        int $defaultDashboardId
    ): void {
        $sync = [];

        foreach ($dashboardIds as $id) {
            $id = (int) $id;

            $sync[$id] = [
                'is_default' => $id === $defaultDashboardId,
            ];
        }

        /*
         * One pivot record per selected dashboard.
         * Exactly one has is_default = true.
         *
         * Existing unselected assignments are removed,
         * but dashboard records themselves are never deleted.
         */
        $user->dashboards()->sync($sync);
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE ACCOUNT STATUS
    |--------------------------------------------------------------------------
    */

    public function changeStatus(
        Request $request,
        User $user
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $validator = Validator::make($request->all(), [
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a valid account status.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $active = (bool) $validator->validated()['is_active'];

        try {
            return DB::transaction(function () use (
                $request,
                $user,
                $active
            ) {
                $locked = User::query()
                    ->whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    !$active &&
                    (int) $locked->id === (int) $request->user()->id
                ) {
                    return $this->conflict(
                        'You cannot deactivate your own account.'
                    );
                }

                if ($this->wouldRemoveLastAdministrator(
                    $locked,
                    ['is_active' => $active]
                )) {
                    return $this->conflict(
                        'The last active Super Administrator account must be preserved.'
                    );
                }

                if ($active && !$locked->dashboards()->exists()) {
                    return $this->conflict(
                        'Assign at least one dashboard before activating this user.'
                    );
                }

                $locked->is_active = $active;
                $locked->save();

                return response()->json([
                    'success' => true,
                    'message' => 'User status updated successfully.',
                ]);
            });

        } catch (Throwable $e) {
            return $this->failure(
                $request,
                $e,
                'change status',
                $user->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ADMINISTRATOR PASSWORD RESET
    |--------------------------------------------------------------------------
    */

    public function resetPassword(
        Request $request,
        User $user
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $validator = Validator::make($request->all(), [
            'password' => [
                'required',
                'string',
                'min:12',
                'max:128',
                'confirmed',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the password fields.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        try {
            $user->update([
                'password' => $validator->validated()['password'],
                'must_change_password' => true,
            ]);

            return response()->json([
                'success' => true,
                'message' =>
                    'Password reset successfully. The user must change it at the next login.',
            ]);

        } catch (Throwable $e) {
            return $this->failure(
                $request,
                $e,
                'reset password',
                $user->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE ACCOUNT AND DASHBOARD ASSIGNMENT
    |--------------------------------------------------------------------------
    */

    private function validateUser(
        Request $request,
        ?User $user = null
    ): array|JsonResponse {
        try {
            $input = $request->all();

            foreach (['username', 'email'] as $field) {
                if (is_string($input[$field] ?? null)) {
                    $input[$field] = trim($input[$field]);
                }
            }

            if (is_string($input['username'] ?? null)) {
                $input['username'] = strtolower(
                    $input['username']
                );
            }

            $validator = Validator::make(
                $input,
                [
                    'group_id' => [
                        'required',
                        'integer',
                        Rule::exists('groups', 'id')
                            ->where('is_active', true),
                    ],
                    'employee_id' => [
                        'nullable',
                        'integer',
                        Rule::exists('employees', 'id')
                            ->where('employment_status', 'active'),
                        Rule::unique('users', 'employee_id')
                            ->ignore($user?->id),
                    ],
                    'username' => [
                        'required',
                        'string',
                        'max:100',
                        'regex:/^[a-z0-9._-]+$/',
                        Rule::unique('users', 'username')
                            ->ignore($user?->id),
                    ],
                    'email' => [
                        'nullable',
                        'email',
                        'max:150',
                        Rule::unique('users', 'email')
                            ->ignore($user?->id),
                    ],
                    'password' => $user
                        ? ['nullable', 'string', 'min:12',
                            'max:128', 'confirmed']
                        : ['required', 'string', 'min:12',
                            'max:128', 'confirmed'],

                    /*
                     * Dashboard requirements apply to
                     * both Add and Edit.
                     */
                    'dashboard_ids' => [
                        'required',
                        'array',
                        'min:1',
                    ],
                    'dashboard_ids.*' => [
                        'required',
                        'integer',
                        'distinct',
                        Rule::exists('dashboards', 'id'),
                    ],
                    'default_dashboard_id' => [
                        'required',
                        'integer',
                        Rule::exists('dashboards', 'id'),
                    ],

                    'is_active' => [
                        'required',
                        'boolean',
                    ],
                    'must_change_password' => [
                        'required',
                        'boolean',
                    ],
                ],
                [
                    'group_id.required' =>
                        'Please select a user group.',
                    'group_id.exists' =>
                        'Please select an active user group.',
                    'employee_id.unique' =>
                        'This employee already has a user account.',
                    'username.unique' =>
                        'This username already exists.',
                    'username.regex' =>
                        'Username may contain lowercase letters, numbers, dots, hyphens and underscores.',
                    'email.unique' =>
                        'This email address is already in use.',
                    'password.min' =>
                        'Password must contain at least 12 characters.',
                    'dashboard_ids.required' =>
                        'Select at least one dashboard.',
                    'dashboard_ids.min' =>
                        'Select at least one dashboard.',
                    'dashboard_ids.*.exists' =>
                        'One of the selected dashboards is invalid.',
                    'default_dashboard_id.required' =>
                        'Select the default dashboard.',
                ]
            );

            $validator->after(function ($validator) use ($input) {
                $ids = $input['dashboard_ids'] ?? [];
                $default = $input['default_dashboard_id'] ?? null;

                if (!is_array($ids) || !is_scalar($default)) {
                    return;
                }

                if (!in_array(
                    (string) $default,
                    array_map('strval', $ids),
                    true
                )) {
                    $validator->errors()->add(
                        'default_dashboard_id',
                        'The default dashboard must be one of the selected dashboards.'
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

            $data = $validator->validated();

            $data['dashboard_ids'] = array_map(
                'intval',
                $data['dashboard_ids']
            );

            $data['default_dashboard_id'] =
                (int) $data['default_dashboard_id'];

            $data['employee_id'] =
                empty($data['employee_id'])
                    ? null
                    : (int) $data['employee_id'];

            $data['email'] =
                empty($data['email'])
                    ? null
                    : $data['email'];

            return $data;

        } catch (Throwable $e) {
            Log::error('User validation failed', [
                'actor_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to validate user information.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PREVENT LOSS OF OWN ACCESS
    |--------------------------------------------------------------------------
    */

    private function wouldRemoveOwnAccess(
        Request $request,
        User $target,
        array $data
    ): bool {
        if ((int) $target->id !== (int) $request->user()?->id) {
            return false;
        }

        return (
            !(bool) ($data['is_active'] ?? $target->is_active)
            ||
            (int) ($data['group_id'] ?? $target->group_id)
            !== (int) $target->group_id
            ||
            (int) ($data['employee_id'] ?? 0)
            !== (int) ($target->employee_id ?? 0)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | PRESERVE THE LAST ACTIVE SUPER ADMINISTRATOR
    |--------------------------------------------------------------------------
    */

    private function wouldRemoveLastAdministrator(
        User $target,
        array $data
    ): bool {
        $currentGroup = Group::query()->find($target->group_id);

        if (
            !$currentGroup ||
            $currentGroup->name !== 'Super Administrator' ||
            !$target->is_active
        ) {
            return false;
        }

        $otherAdministrators = User::query()
            ->where('users.id', '<>', $target->id)
            ->where('users.is_active', true)
            ->whereHas('group', function ($query) {
                $query->where('name', 'Super Administrator')
                    ->where('is_active', true);
            })
            ->where(function ($query) {
                $query->whereNull('employee_id')
                    ->orWhereHas('employee', function ($employee) {
                        $employee->where(
                            'employment_status',
                            'active'
                        );
                    });
            })
            ->exists();

        if ($otherAdministrators) {
            return false;
        }

        $newGroup = Group::query()->find(
            $data['group_id'] ?? $target->group_id
        );

        $newStatus = (bool) (
            $data['is_active'] ?? $target->is_active
        );

        $newEmployeeId = array_key_exists('employee_id', $data)
            ? $data['employee_id']
            : $target->employee_id;

        $employeeAllowed = $newEmployeeId === null ||
            Employee::query()
                ->whereKey($newEmployeeId)
                ->where('employment_status', 'active')
                ->exists();

        return (
            !$newStatus ||
            !$newGroup ||
            !$newGroup->is_active ||
            $newGroup->name !== 'Super Administrator' ||
            !$employeeAllowed
        );
    }

    /*
    |--------------------------------------------------------------------------
    | GROUP PERMISSIONS
    |--------------------------------------------------------------------------
    */

    private function allowed(
        Request $request,
        string $permission
    ): bool {
        if (!in_array(
            $permission,
            ['can_view', 'can_create', 'can_edit'],
            true
        )) {
            return false;
        }

        $actor = $request->user();

        if (
            !$actor ||
            !$actor->isActive() ||
            !$actor->group_id
        ) {
            return false;
        }

        try {
            return Permission::query()
                ->where('group_id', $actor->group_id)
                ->where($permission, true)
                ->whereHas('submenu', function ($query) {
                    $query->where(
                        'route_name',
                        'users.index'
                    )->where('is_active', true);
                })
                ->exists();

        } catch (Throwable $e) {
            Log::error('Users permission check failed', [
                'actor_id' => $actor->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' =>
                'You do not have permission to perform this action.',
        ], 403);
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 409);
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE EXCEPTION HANDLING
    |--------------------------------------------------------------------------
    */

    private function failure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $userId = null
    ): JsonResponse {
        Log::error('User management operation failed', [
            'action' => $action,
            'actor_id' => $request->user()?->id,
            'target_user_id' => $userId,
            'exception' => $e,
        ]);

        if ($e instanceof QueryException) {
            $mysqlCode = (int) ($e->errorInfo[1] ?? 0);

            if ($mysqlCode === 1062) {
                return $this->conflict(
                    'A user with this username, email or employee already exists.'
                );
            }

            if (in_array($mysqlCode, [1451, 1452], true)) {
                return $this->conflict(
                    'The selected user information conflicts with related hospital records.'
                );
            }
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to complete the user operation. Please try again or contact the administrator.',
        ], 500);
    }
}
