<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

class PermissionService
{
    /*
    |--------------------------------------------------------------------------
    | SUPPORTED PERMISSIONS
    |--------------------------------------------------------------------------
    |
    | These fields match the existing permissions table
    | and App\Models\Permission exactly.
    |
    */

    public const VIEW = 'can_view';
    public const CREATE = 'can_create';
    public const EDIT = 'can_edit';
    public const DELETE = 'can_delete';
    public const APPROVE = 'can_approve';
    public const VERIFY = 'can_verify';
    public const POST = 'can_post';
    public const REVERSE = 'can_reverse';

    public const FIELDS = [
        self::VIEW,
        self::CREATE,
        self::EDIT,
        self::DELETE,
        self::APPROVE,
        self::VERIFY,
        self::POST,
        self::REVERSE,
    ];

    /*
    |--------------------------------------------------------------------------
    | CHECK ONE PERMISSION
    |--------------------------------------------------------------------------
    |
    | Example:
    |
    | $service->can(
    |     auth()->user(),
    |     'users.index',
    |     'can_view'
    | );
    |
    */

    public function can(
        ?User $user,
        string $submenuRoute,
        string $permission = self::VIEW
    ): bool {
        if (!$this->validUser($user)) {
            return false;
        }

        if (!$this->validPermission($permission)) {
            return false;
        }

        $submenuRoute = trim($submenuRoute);

        if ($submenuRoute === '') {
            return false;
        }

        try {
            $query = Permission::query()
                ->where('group_id', $user->group_id)
                ->where($permission, true)
                ->whereHas('submenu', function ($query) use (
                    $submenuRoute
                ) {
                    $query
                        ->where('route_name', $submenuRoute)
                        ->where('is_active', true)
                        ->whereHas('menu', function ($menu) {
                            $menu->where('is_active', true);
                        });
                });

            /*
             * An action is permitted only if View is also
             * granted for the same submenu.
             *
             * This prevents inconsistent permission records
             * from granting actions without page access.
             */

            if ($permission !== self::VIEW) {
                $query->where('can_view', true);
            }

            return $query->exists();

        } catch (Throwable $e) {
            Log::error('Permission check failed', [
                'user_id' => $user->id,
                'group_id' => $user->group_id,
                'submenu_route' => $submenuRoute,
                'permission' => $permission,
                'exception' => $e,
            ]);

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ALL REQUIRED PERMISSIONS
    |--------------------------------------------------------------------------
    |
    | Every specified permission must be granted.
    |
    */

    public function canAll(
        ?User $user,
        string $submenuRoute,
        array $permissions
    ): bool {
        if (empty($permissions)) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (
                !is_string($permission) ||
                !$this->can($user, $submenuRoute, $permission)
            ) {
                return false;
            }
        }

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ANY PERMISSION
    |--------------------------------------------------------------------------
    |
    | At least one specified permission must be granted.
    |
    */

    public function canAny(
        ?User $user,
        string $submenuRoute,
        array $permissions
    ): bool {
        if (empty($permissions)) {
            return false;
        }

        foreach ($permissions as $permission) {
            if (
                is_string($permission) &&
                $this->can($user, $submenuRoute, $permission)
            ) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK VIEW ACCESS
    |--------------------------------------------------------------------------
    */

    public function canView(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::VIEW
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK CREATE ACCESS
    |--------------------------------------------------------------------------
    */

    public function canCreate(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::CREATE
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK EDIT ACCESS
    |--------------------------------------------------------------------------
    */

    public function canEdit(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::EDIT
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK DELETE ACCESS
    |--------------------------------------------------------------------------
    */

    public function canDelete(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::DELETE
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK APPROVAL ACCESS
    |--------------------------------------------------------------------------
    */

    public function canApprove(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::APPROVE
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK VERIFICATION ACCESS
    |--------------------------------------------------------------------------
    */

    public function canVerify(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::VERIFY
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ACCOUNTING POSTING ACCESS
    |--------------------------------------------------------------------------
    */

    public function canPost(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::POST
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ACCOUNTING REVERSAL ACCESS
    |--------------------------------------------------------------------------
    */

    public function canReverse(
        ?User $user,
        string $submenuRoute
    ): bool {
        return $this->can(
            $user,
            $submenuRoute,
            self::REVERSE
        );
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE THE USER
    |--------------------------------------------------------------------------
    |
    | Reuse the existing User::isActive() method.
    |
    | That method verifies:
    | - User is active
    | - User group is active
    | - Linked employee is active when present
    |
    */

    private function validUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        if (!$user->group_id) {
            return false;
        }

        try {
            return $user->isActive();

        } catch (Throwable $e) {
            Log::error('User access validation failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE PERMISSION NAME
    |--------------------------------------------------------------------------
    */

    private function validPermission(string $permission): bool
    {
        return in_array(
            $permission,
            self::FIELDS,
            true
        );
    }
}
