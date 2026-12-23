<?php

namespace App\Http\Controllers;

use App\Services\DashboardAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DashboardSwitchController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | DASHBOARD ACCESS SERVICE
    |--------------------------------------------------------------------------
    */

    public function __construct(
        private readonly DashboardAccessService $dashboardAccess
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | SWITCH ACTIVE DASHBOARD
    |--------------------------------------------------------------------------
    |
    | Route: dashboards.switch
    | Method: POST
    |
    | Dashboard assignments are managed in Users Management.
    |
    | This controller does not modify dashboard assignments.
    |
    */

    public function switch(Request $request): RedirectResponse
    {
        /*
        |--------------------------------------------------------------------------
        | 1. VERIFY AUTHENTICATED USER
        |--------------------------------------------------------------------------
        */

        $user = $request->user();

        if (!$this->dashboardAccess->isActiveUser($user)) {
            abort(403, 'Your account is not available.');
        }

        /*
        |--------------------------------------------------------------------------
        | 2. VALIDATE REQUEST
        |--------------------------------------------------------------------------
        */

        $validator = Validator::make(
            $request->all(),
            [
                'dashboard_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]
        );

        if ($validator->fails()) {
            return back()->with(
                'error',
                'Please select a valid dashboard.'
            );
        }

        try {
            /*
            |--------------------------------------------------------------------------
            | 3. LOAD ONLY ASSIGNED ACTIVE DASHBOARDS
            |--------------------------------------------------------------------------
            |
            | DashboardAccessService verifies:
            |
            | - Active user
            | - Assigned dashboard
            | - Active dashboard
            | - Supported dashboard code
            |
            */

            $dashboardId = (int) $validator
                ->validated()['dashboard_id'];

            $dashboard = $this->dashboardAccess
                ->assignedDashboards($user)
                ->first(function ($item) use ($dashboardId) {
                    return (int) $item->getKey() === $dashboardId;
                });

            /*
            |--------------------------------------------------------------------------
            | 4. REJECT UNASSIGNED DASHBOARDS
            |--------------------------------------------------------------------------
            */

            if (!$dashboard) {

                Log::warning(
                    'Rejected unauthorized dashboard switch',
                    [
                        'user_id' => $user->id,
                        'dashboard_id' => $dashboardId,
                    ]
                );

                return back()->with(
                    'error',
                    'This dashboard is not available for your account.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 5. VALIDATE DASHBOARD CODE
            |--------------------------------------------------------------------------
            */

            $code = $this->dashboardAccess
                ->dashboardCode($dashboard);

            if (
                !$code ||
                !$this->dashboardAccess->canSwitch(
                    $user,
                    $code
                )
            ) {
                return back()->with(
                    'error',
                    'The selected dashboard is not available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 6. VERIFY DASHBOARD ROUTE
            |--------------------------------------------------------------------------
            |
            | Prevent redirecting to another application route.
            |
            */

            $expectedRoute = $this->dashboardAccess
                ->routeName($code);

            if (
                !$expectedRoute ||
                $dashboard->route_name !== $expectedRoute ||
                !Route::has($expectedRoute)
            ) {

                Log::warning(
                    'Dashboard switch route configuration mismatch',
                    [
                        'user_id' => $user->id,
                        'dashboard_id' => $dashboard->id,
                        'dashboard_code' => $code,
                        'configured_route' => $dashboard->route_name,
                        'expected_route' => $expectedRoute,
                    ]
                );

                return back()->with(
                    'error',
                    'The selected dashboard is not configured correctly.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | 7. REMEMBER SELECTED DASHBOARD
            |--------------------------------------------------------------------------
            |
            | Store only the selected dashboard ID.
            |
            | DashboardController verifies the assignment
            | again when the dashboard is opened.
            |
            */

            $request->session()->put(
                'active_dashboard_id',
                $dashboard->id
            );

            /*
            |--------------------------------------------------------------------------
            | 8. REDIRECT TO SELECTED DASHBOARD
            |--------------------------------------------------------------------------
            */

            return redirect()
                ->route($expectedRoute)
                ->with(
                    'success',
                    'Dashboard switched successfully.'
                );

        } catch (HttpExceptionInterface $e) {

            /*
             * Preserve authorization-related HTTP errors.
             */
            throw $e;

        } catch (Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | 9. FRIENDLY ERROR HANDLING
            |--------------------------------------------------------------------------
            |
            | Log technical details privately.
            | Never display exception details to the user.
            |
            */

            Log::error(
                'Hospital ERP dashboard switching failed',
                [
                    'user_id' => $user->id,
                    'exception' => $e,
                ]
            );

            return back()->with(
                'error',
                'Unable to switch dashboard. Please try again.'
            );
        }
    }
}
