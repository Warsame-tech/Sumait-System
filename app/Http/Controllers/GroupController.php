<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Permission;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class GroupController extends Controller
{
    private const PROTECTED_GROUP = 'Super Administrator';

    /*
    |--------------------------------------------------------------------------
    | LIST GROUPS / LOAD PAGE
    |--------------------------------------------------------------------------
    */
    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->isActive()) {
            abort(403, 'Access denied.');
        }

        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$request->ajax()) {
            return view('management.groups.index', [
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
                0 => 'groups.id',
                1 => 'groups.name',
                2 => 'groups.description',
                3 => 'groups.is_active',
            ];

            $orderIndex = (int) $request->input('order.0.column', 1);
            $sortColumn = $sortColumns[$orderIndex] ?? 'groups.name';

            $sortDirection = strtolower(
                (string) $request->input('order.0.dir', 'asc')
            ) === 'desc' ? 'desc' : 'asc';

            $total = Group::query()->count();

            $query = Group::query()->withCount('users');

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%");
                });
            }

            $groups = $query
                ->orderBy($sortColumn, $sortDirection)
                ->orderBy('groups.id')
                ->paginate(
                    $length,
                    ['groups.*'],
                    'page',
                    $page
                );

            $rows = $groups->getCollection()
                ->map(function (Group $group) {
                    return [
                        'id' => $group->id,
                        'name' => $group->name,
                        'description' => $group->description,
                        'is_active' => (bool) $group->is_active,
                        'users_count' => (int) $group->users_count,
                        'is_protected' => $this->isProtected($group),
                        'created_at' => $group->created_at
                            ?->format('Y-m-d H:i'),
                    ];
                })
                ->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $groups->total(),
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('Groups listing failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load groups.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE GROUP
    |--------------------------------------------------------------------------
    */
    public function store(Request $request): JsonResponse
    {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateGroup($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $group = Group::query()->create($data);

            return response()->json([
                'success' => true,
                'message' => 'Group created successfully.',
                'group_id' => $group->id,
            ], 201);

        } catch (Throwable $e) {
            return $this->operationFailure($request, $e, 'create');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE GROUP
    |--------------------------------------------------------------------------
    */
    public function update(
        Request $request,
        Group $group
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateGroup($request, $group);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        if ($this->isProtected($group)) {
            if ($data['name'] !== $group->name ||
                !$data['is_active']) {
                return $this->conflict(
                    'The Super Administrator group cannot be renamed or deactivated.'
                );
            }
        }

        try {
            return \Illuminate\Support\Facades\DB::transaction(
                function () use ($group, $data) {
                    $locked = Group::query()
                        ->whereKey($group->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($this->isProtected($locked) &&
                        ($data['name'] !== $locked->name ||
                            !$data['is_active'])) {
                        return $this->conflict(
                            'The Super Administrator group cannot be renamed or deactivated.'
                        );
                    }

                    if (!$data['is_active'] &&
                        $locked->users()->exists()) {
                        return $this->conflict(
                            'This group has assigned users. Reassign those users before deactivating the group.'
                        );
                    }

                    $locked->update($data);

                    return response()->json([
                        'success' => true,
                        'message' => 'Group updated successfully.',
                    ]);
                }
            );

        } catch (Throwable $e) {
            return $this->operationFailure(
                $request,
                $e,
                'update',
                $group->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE GROUP STATUS
    |--------------------------------------------------------------------------
    */
    public function changeStatus(
        Request $request,
        Group $group
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $validator = Validator::make($request->all(), [
            'is_active' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please select a valid group status.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $active = $validator->validated()['is_active'];

        try {
            return \Illuminate\Support\Facades\DB::transaction(
                function () use ($group, $active) {
                    $locked = Group::query()
                        ->whereKey($group->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if (!$active && $this->isProtected($locked)) {
                        return $this->conflict(
                            'The Super Administrator group cannot be deactivated.'
                        );
                    }

                    if (!$active && $locked->users()->exists()) {
                        return $this->conflict(
                            'This group has assigned users. Reassign those users before deactivating the group.'
                        );
                    }

                    $locked->is_active = (bool) $active;
                    $locked->save();

                    return response()->json([
                        'success' => true,
                        'message' => 'Group status updated successfully.',
                    ]);
                }
            );

        } catch (Throwable $e) {
            return $this->operationFailure(
                $request,
                $e,
                'change status',
                $group->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */
    private function validateGroup(
        Request $request,
        ?Group $group = null
    ): array|JsonResponse {
        try {
            $input = $request->all();

            if (is_string($input['name'] ?? null)) {
                $input['name'] = trim($input['name']);
            }

            $validator = Validator::make(
                $input,
                [
                    'name' => [
                        'required',
                        'string',
                        'max:150',
                        Rule::unique('groups', 'name')
                            ->ignore($group?->id),
                    ],
                    'description' => [
                        'nullable',
                        'string',
                        'max:2000',
                    ],
                    'is_active' => [
                        'required',
                        'boolean',
                    ],
                ],
                [
                    'name.required' => 'Group name is required.',
                    'name.unique' => 'This group name already exists.',
                    'is_active.required' => 'Please select a group status.',
                ]
            );

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please correct the highlighted fields.',
                    'errors' => $validator->errors()->toArray(),
                ], 422);
            }

            return $validator->validated();

        } catch (Throwable $e) {
            Log::error('Group validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to validate group information.',
            ], 500);
        }
    }

    private function isProtected(Group $group): bool
    {
        return strcasecmp(
                trim((string) $group->name),
                self::PROTECTED_GROUP
            ) === 0;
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

        $user = $request->user();

        if (!$user || !$user->isActive() || !$user->group_id) {
            return false;
        }

        try {
            return Permission::query()
                ->where('group_id', $user->group_id)
                ->where($permission, true)
                ->whereHas('submenu', function ($query) {
                    $query->where('route_name', 'groups.index')
                        ->where('is_active', true);
                })
                ->exists();

        } catch (Throwable $e) {
            Log::error('Groups permission check failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    private function conflict(string $message): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 409);
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'You do not have permission to perform this action.',
        ], 403);
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE ERROR RESPONSE
    |--------------------------------------------------------------------------
    */
    private function operationFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $groupId = null
    ): JsonResponse {
        Log::error('Group operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'group_id' => $groupId,
            'exception' => $e,
        ]);

        if ($e instanceof QueryException) {
            $code = (int) ($e->errorInfo[1] ?? 0);

            if ($code === 1062) {
                return $this->conflict(
                    'This group name already exists.'
                );
            }

            if (in_array($code, [1451, 1452], true)) {
                return $this->conflict(
                    'This group has related hospital records that prevent the operation.'
                );
            }
        }

        return response()->json([
            'success' => false,
            'message' => 'Unable to complete the group operation. Please contact the administrator if the problem continues.',
        ], 500);
    }
}
