<?php

namespace App\Providers;

use App\Models\Menu;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\ThemeService::class);
    }

    /**
     * Bootstrap application services.
     */
    public function boot(): void
    {
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP - SHARED LAYOUT
        |--------------------------------------------------------------------------
        |
        | Dashboards:
        | - Assigned directly to users.
        | - Selected from the header.
        | - Each dashboard has its own route and Blade view.
        |
        | Navigation:
        | - Controlled exclusively by groups and permissions.
        | - Does not depend on the selected dashboard.
        |
        | Security:
        | - Show only permitted navigation entries.
        | - Log unexpected exceptions privately.
        | - Never expose technical errors to users.
        |
        */

        View::composer('layouts.app', function ($view) {

            $availableDashboards = collect();
            $activeDashboard = null;
            $sidebarMenus = collect();
            $activeMenuId = null;
            $layoutError = false;

            try {

                /*
                |--------------------------------------------------------------------------
                | 1. AUTHENTICATED USER
                |--------------------------------------------------------------------------
                */

                $user = auth()->user();

                if (!$user || !$user->isActive()) {

                    $view->with([
                        'availableDashboards' => $availableDashboards,
                        'activeDashboard' => $activeDashboard,
                        'sidebarMenus' => $sidebarMenus,
                        'activeMenuId' => $activeMenuId,
                        'layoutError' => $layoutError,
                    ]);

                    return;
                }

                /*
                |--------------------------------------------------------------------------
                | 2. LOAD ASSIGNED ACTIVE DASHBOARDS
                |--------------------------------------------------------------------------
                */

                $availableDashboards = $user->dashboards()
                    ->where('dashboards.is_active', true)
                    ->orderBy('dashboards.sort_order')
                    ->orderBy('dashboards.name')
                    ->get()
                    ->filter(function ($dashboard) {

                        return filled($dashboard->route_name)
                            && Route::has($dashboard->route_name);

                    })
                    ->values();

                /*
                |--------------------------------------------------------------------------
                | 3. RESOLVE DASHBOARD FROM CURRENT ROUTE
                |--------------------------------------------------------------------------
                |
                | Individual dashboard pages take precedence
                | over the previous session selection.
                |
                */

                $currentRouteName = request()->route()?->getName();

                $isDashboardRoute = is_string($currentRouteName)
                    && str_starts_with(
                        $currentRouteName,
                        'dashboards.'
                    )
                    && $currentRouteName !== 'dashboards.switch';

                if ($isDashboardRoute) {

                    $activeDashboard = $availableDashboards
                        ->first(function ($dashboard) use (
                            $currentRouteName
                        ) {

                            return $dashboard->route_name
                                === $currentRouteName;

                        });
                }

                /*
                |--------------------------------------------------------------------------
                | 4. RESTORE DASHBOARD FROM SESSION
                |--------------------------------------------------------------------------
                */

                if (!$isDashboardRoute && !$activeDashboard) {

                    $sessionDashboardId = request()
                        ->session()
                        ->get('active_dashboard_id');

                    if ($sessionDashboardId !== null) {

                        $activeDashboard = $availableDashboards
                            ->firstWhere(
                                'id',
                                (int) $sessionDashboardId
                            );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | 5. SELECT DEFAULT DASHBOARD
                |--------------------------------------------------------------------------
                */

                if (!$isDashboardRoute && !$activeDashboard) {

                    $activeDashboard = $availableDashboards
                        ->first(function ($dashboard) {

                            return (bool) (
                                $dashboard->pivot?->is_default
                                ?? false
                            );

                        });
                }

                /*
                |--------------------------------------------------------------------------
                | 6. FALLBACK TO FIRST AVAILABLE DASHBOARD
                |--------------------------------------------------------------------------
                */

                if (!$isDashboardRoute && !$activeDashboard) {

                    $activeDashboard = $availableDashboards->first();
                }

                /*
                |--------------------------------------------------------------------------
                | 7. STORE VALID DASHBOARD SELECTION
                |--------------------------------------------------------------------------
                */

                if ($activeDashboard) {

                    request()->session()->put(
                        'active_dashboard_id',
                        $activeDashboard->id
                    );

                } elseif (!$isDashboardRoute) {

                    request()->session()->forget(
                        'active_dashboard_id'
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | 8. LOAD GROUP-AUTHORIZED SIDEBAR MENUS
                |--------------------------------------------------------------------------
                |
                | IMPORTANT:
                |
                | No dashboard_menu join.
                | No dashboard-specific menu filtering.
                |
                | Group permissions determine navigation.
                |
                */

                $sidebarMenus = Menu::query()
                    ->active()
                    ->ordered()
                    ->with([
                        'submenus' => function ($query) use ($user) {

                            $query
                                ->active()
                                ->whereHas(
                                    'permissions',
                                    function ($permissionQuery) use ($user) {

                                        $permissionQuery
                                            ->where(
                                                'group_id',
                                                $user->group_id
                                            )
                                            ->where(
                                                'can_view',
                                                true
                                            );
                                    }
                                )
                                ->orderBy('sort_order')
                                ->orderBy('name');
                        },
                    ])
                    ->get();

                /*
                |--------------------------------------------------------------------------
                | 9. REMOVE SUBMENUS WITHOUT REGISTERED ROUTES
                |--------------------------------------------------------------------------
                */

                $sidebarMenus = $sidebarMenus
                    ->filter(function ($menu) {

                        $validSubmenus = $menu->submenus
                            ->filter(function ($submenu) {

                                  // Consultations open from the doctor queue; keep its permission record,
                                  // but do not add a second menu pointing back to the same dashboard.
                                  return $submenu->route_name !== 'clinical.doctor-consultations.index'
                                      && filled($submenu->route_name)
                                    && Route::has(
                                        $submenu->route_name
                                    );
                            })
                            ->values();

                        $menu->setRelation(
                            'submenus',
                            $validSubmenus
                        );

                        return $validSubmenus->isNotEmpty();
                    })
                    ->values();

                /*
                |--------------------------------------------------------------------------
                | 10. DETERMINE ACTIVE SIDEBAR MENU
                |--------------------------------------------------------------------------
                */

                $activeMenu = $sidebarMenus
                    ->first(function ($menu) {

                        return $menu->submenus
                            ->contains(function ($submenu) {

                                return request()->routeIs(
                                    $submenu->route_name
                                );
                            });
                    });

                $activeMenuId = $activeMenu?->id;

            } catch (Throwable $e) {

                /*
                |--------------------------------------------------------------------------
                | 11. SECURE ERROR HANDLING
                |--------------------------------------------------------------------------
                |
                | Record technical errors in protected server logs.
                | Never show SQL, exceptions or stack traces.
                |
                */

                Log::error(
                    'Hospital ERP layout initialization failed',
                    [
                        'user_id' => auth()->id(),
                        'route_name' => request()->route()?->getName(),
                        'exception' => $e,
                    ]
                );

                // Fail closed if layout initialization fails.
                $layoutError = true;

                $availableDashboards = collect();
                $activeDashboard = null;
                $sidebarMenus = collect();
                $activeMenuId = null;
            }

            /*
            |--------------------------------------------------------------------------
            | 12. SHARE DATA WITH THE LAYOUT
            |--------------------------------------------------------------------------
            */

            $view->with([
                'availableDashboards' => $availableDashboards,
                'activeDashboard' => $activeDashboard,
                'sidebarMenus' => $sidebarMenus,
                'activeMenuId' => $activeMenuId,
                'layoutError' => $layoutError,
            ]);
        });
    }
}
