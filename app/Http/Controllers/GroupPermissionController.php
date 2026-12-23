<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Permission;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class GroupPermissionController extends Controller
{
    private const FIELDS = PermissionService::FIELDS;

    private const ROUTE_NAME = 'group-permissions.index';
    private const PROTECTED_GROUP = 'Super Administrator';

    /*
    |--------------------------------------------------------------------------
    | PAGE
    |--------------------------------------------------------------------------
    */
    public function index(Request $request): View
    {
        $this->authorizeAction($request, 'can_view');

        try {
            $groups = Group::query()
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']);

            return view('management.permissions.index', [
                'groups' => $groups,
                'permissionFields' => self::FIELDS,
                'canEdit' => $this->allowed($request, 'can_edit'),
                'lookupError' => false,
            ]);

        } catch (Throwable $e) {
            Log::error('Group permissions page failed', [
                'actor_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return view('management.permissions.index', [
                'groups' => collect(),
                'permissionFields' => self::FIELDS,
                'canEdit' => false,
                'lookupError' => true,
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD ALL MENUS, SUBMENUS AND SELECTED GROUP PERMISSIONS
    |--------------------------------------------------------------------------
    */
    public function show(
        Request $request,
        Group $group
    ): JsonResponse {
        if (!$this->allowed($request, 'can_view')) {
            return $this->denied();
        }

        try {
            $menus = DB::table('menus')
                ->where('is_active', 1)
                ->orderBy('id')
                ->get([
                    'id',
                    'name',
                    'icon',
                ]);

            $submenus = DB::table('submenus')
                ->where('is_active', 1)
                ->whereIn('menu_id', $menus->pluck('id')->all())
                ->orderBy('id')
                ->get([
                    'id',
                    'menu_id',
                    'name',
                    'route_name',
                    'icon',
                ]);

            $permissions = Permission::query()
                ->where('group_id', $group->id)
                ->whereIn('submenu_id', $submenus->pluck('id')->all())
                ->get()
                ->keyBy('submenu_id');

            $itemsByMenu = $submenus->groupBy('menu_id');

            $result = $menus->map(function ($menu) use (
                $itemsByMenu,
                $permissions
            ) {
                $items = $itemsByMenu->get($menu->id, collect());

                return [
                    'id' => (int) $menu->id,
                    'name' => $menu->name,
                    'icon' => $menu->icon,
                    'submenus' => $items->map(function ($submenu) use (
                        $permissions
                    ) {
                        $record = $permissions->get($submenu->id);
                        $flags = [];

                        foreach (self::FIELDS as $field) {
                            $flags[$field] = $record
                                ? (bool) $record->{$field}
                                : false;
                        }

                        return [
                            'id' => (int) $submenu->id,
                            'name' => $submenu->name,
                            'route_name' => $submenu->route_name,
                            'icon' => $submenu->icon,
                            'permissions' => $flags,
                        ];
                    })->values()->all(),
                ];
            })->values();

            return response()->json([
                'success' => true,
                'group' => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'is_active' => (bool) $group->is_active,
                    'is_protected' =>
                        $group->name === self::PROTECTED_GROUP,
                ],
                'editable' =>
                    $this->allowed($request, 'can_edit')
                    && $group->name !== self::PROTECTED_GROUP,
                'fields' => self::FIELDS,
                'menus' => $result,
            ]);

        } catch (Throwable $e) {
            Log::error('Group permissions loading failed', [
                'actor_id' => $request->user()?->id,
                'group_id' => $group->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load group permissions.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE PERMISSIONS
    |--------------------------------------------------------------------------
    */
    public function update(
        Request $request,
        Group $group
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        /*
         * Never modify the protected group's permissions
         * through this management screen.
         */
        if ($group->name === self::PROTECTED_GROUP) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Super Administrator permissions are protected.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'permissions' => ['required', 'array'],
            'permissions.*.submenu_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('submenus', 'id')
                    ->where('is_active', 1),
            ],
            ...$this->permissionRules(),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the permission selections.',
                'errors' => $validator->errors()->toArray(),
            ], 422);
        }

        $rows = $validator->validated()['permissions'];

        try {
            return DB::transaction(function () use ($group, $rows) {
                /*
                 * Serialize concurrent saves for this group.
                 */
                $lockedGroup = Group::query()
                    ->whereKey($group->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedGroup->name === self::PROTECTED_GROUP) {
                    return response()->json([
                        'success' => false,
                        'message' =>
                            'Super Administrator permissions are protected.',
                    ], 403);
                }

                /*
                 * Obtain the complete current active submenu set.
                 * The client must submit every active submenu.
                 * This avoids unintentionally clearing permissions
                 * if only part of the interface was loaded.
                 */
                $activeIds = DB::table('submenus')
                    ->join(
                        'menus',
                        'menus.id',
                        '=',
                        'submenus.menu_id'
                    )
                    ->where('submenus.is_active', 1)
                    ->where('menus.is_active', 1)
                    ->pluck('submenus.id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $submittedIds = collect($rows)
                    ->pluck('submenu_id')
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                if ($activeIds !== $submittedIds) {
                    return response()->json([
                        'success' => false,
                        'message' =>
                            'The menu structure has changed. Reload the group permissions before saving.',
                    ], 409);
                }

                foreach ($rows as $row) {
                    $flags = [];

                    foreach (self::FIELDS as $field) {
                        $flags[$field] = (bool) $row[$field];
                    }

                    /*
                     * A user cannot Create/Edit/Delete/Approve/
                     * Verify/Post/Reverse without View access.
                     */
                    $hasAction = collect(self::FIELDS)
                        ->except(0)
                        ->contains(fn ($field) => $flags[$field]);

                    if ($hasAction && !$flags['can_view']) {
                        return response()->json([
                            'success' => false,
                            'message' =>
                                'View permission is required when any other action is enabled.',
                        ], 422);
                    }

                    Permission::query()->updateOrCreate(
                        [
                            'group_id' => $lockedGroup->id,
                            'submenu_id' => (int) $row['submenu_id'],
                        ],
                        $flags
                    );
                }

                return response()->json([
                    'success' => true,
                    'message' =>
                        'Group permissions saved successfully.',
                ]);
            });

        } catch (Throwable $e) {
            Log::error('Group permissions save failed', [
                'actor_id' => $request->user()?->id,
                'group_id' => $group->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to save permissions. Please contact the administrator.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATION RULES
    |--------------------------------------------------------------------------
    */
    private function permissionRules(): array
    {
        $rules = [];

        foreach (self::FIELDS as $field) {
            $rules['permissions.*.' . $field] = [
                'required',
                'boolean',
            ];
        }

        return $rules;
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESS CONTROL
    |--------------------------------------------------------------------------
    */
    private function authorizeAction(
        Request $request,
        string $permission
    ): void {
        if (!$this->allowed($request, $permission)) {
            abort(403, 'Access denied.');
        }
    }

    private function allowed(
        Request $request,
        string $permission
    ): bool {
        if (!in_array($permission, self::FIELDS, true)) {
            return false;
        }

        $user = $request->user();

        if (
            !$user ||
            !$user->isActive() ||
            !$user->group_id
        ) {
            return false;
        }

        try {
            return Permission::query()
                ->where('group_id', $user->group_id)
                ->where($permission, true)
                ->whereHas('submenu', function ($query) {
                    $query->where(
                        'route_name',
                        self::ROUTE_NAME
                    )->where('is_active', true);
                })
                ->exists();

        } catch (Throwable $e) {
            Log::error('Group permission authorization failed', [
                'actor_id' => $user->id,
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
}
