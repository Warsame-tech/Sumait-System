<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function __construct(
        private readonly PermissionService $permissions
    ) {
    }

    /**
     * Verify that the authenticated user has the
     * required permission for the specified submenu.
     *
     * Example:
     *
     * ->middleware('permission:users.index,can_view')
     *
     * ->middleware('permission:users.index,can_create')
     *
     * ->middleware('permission:users.index,can_edit')
     */
    public function handle(
        Request $request,
        Closure $next,
        string $submenuRoute,
        string $permission = PermissionService::VIEW
    ): Response {

        /*
        |--------------------------------------------------------------------------
        | 1. CHECK AUTHENTICATION
        |--------------------------------------------------------------------------
        */

        $user = $request->user();

        if (!$user) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your session has expired. Please sign in again.',
                ], 401);
            }

            return redirect()->guest(route('login'));
        }

        /*
        |--------------------------------------------------------------------------
        | 2. VERIFY USER MODEL
        |--------------------------------------------------------------------------
        */

        if (!$user instanceof User) {
            return $this->deny($request);
        }

        /*
        |--------------------------------------------------------------------------
        | 3. VALIDATE PERMISSION NAME
        |--------------------------------------------------------------------------
        */

        if (!in_array(
            $permission,
            PermissionService::FIELDS,
            true
        )) {
            return $this->deny($request);
        }

        /*
        |--------------------------------------------------------------------------
        | 4. CHECK GROUP PERMISSION
        |--------------------------------------------------------------------------
        |
        | PermissionService verifies:
        |
        | - Active user
        | - Active group
        | - Active employee when linked
        | - Active parent menu
        | - Active submenu
        | - Required permission
        |
        */

        if (!$this->permissions->can(
            $user,
            $submenuRoute,
            $permission
        )) {
            return $this->deny($request);
        }

        /*
        |--------------------------------------------------------------------------
        | 5. ALLOW REQUEST
        |--------------------------------------------------------------------------
        */

        return $next($request);
    }

    /**
     * Return a safe access-denied response.
     */
    private function deny(Request $request): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'message' =>
                    'You do not have permission to perform this action.',
            ], 403);
        }

        abort(403, 'You do not have permission to access this page.');
    }
}
