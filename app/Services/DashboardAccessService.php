<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DashboardAccessService
{
    /**
     * All supported dashboard codes.
     */
    public const DASHBOARDS = [
        'administration',
        'clinical',
        'doctor',
        'nursing',
        'pharmacy',
        'laboratory',
        'radiology',
        'accounting',
        'inventory',
        'human-resources',
    ];

    public function isActiveUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        try {
            return $user->isActive();
        } catch (Throwable $e) {
            Log::error('Dashboard user validation failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    public function normalizeCode(?string $value): string
    {
        if (!$value) {
            return '';
        }

        return Str::slug(
            str_replace('_', '-', trim($value))
        );
    }

    public function dashboardCode(Model $dashboard): ?string
    {
        foreach (['code', 'slug', 'name'] as $column) {
            $value = $dashboard->getAttribute($column);

            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $code = $this->normalizeCode($value);

            if (in_array($code, self::DASHBOARDS, true)) {
                return $code;
            }
        }

        return null;
    }

    public function isActiveDashboard(Model $dashboard): bool
    {
        $attributes = $dashboard->getAttributes();

        if (!array_key_exists('is_active', $attributes)) {
            return true;
        }

        return filter_var(
            $dashboard->getAttribute('is_active'),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public function assignedDashboards(?User $user): Collection
    {
        if (!$this->isActiveUser($user)) {
            return collect();
        }

        try {
            return $user->dashboards()
                ->get()
                ->filter(function ($dashboard) {
                    return $this->isActiveDashboard($dashboard)
                        && $this->dashboardCode($dashboard) !== null;
                })
                ->unique(function ($dashboard) {
                    return $this->dashboardCode($dashboard);
                })
                ->values();

        } catch (Throwable $e) {
            Log::error('Failed to load assigned dashboards', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return collect();
        }
    }

    public function allowedCodes(?User $user): array
    {
        return $this->assignedDashboards($user)
            ->map(fn ($dashboard) => $this->dashboardCode($dashboard))
            ->filter()
            ->values()
            ->all();
    }

    public function canAccess(
        ?User $user,
        string $dashboardCode
    ): bool {
        $code = $this->normalizeCode($dashboardCode);

        if (!in_array($code, self::DASHBOARDS, true)) {
            return false;
        }

        return in_array(
            $code,
            $this->allowedCodes($user),
            true
        );
    }

    public function findAssigned(
        ?User $user,
        string $dashboardCode
    ): ?Model {
        $code = $this->normalizeCode($dashboardCode);

        if (!in_array($code, self::DASHBOARDS, true)) {
            return null;
        }

        return $this->assignedDashboards($user)
            ->first(
                fn ($dashboard) =>
                    $this->dashboardCode($dashboard) === $code
            );
    }

    public function defaultDashboard(?User $user): ?Model
    {
        $dashboards = $this->assignedDashboards($user);

        if ($dashboards->isEmpty()) {
            return null;
        }

        $default = $dashboards->first(
            fn ($dashboard) =>
            (bool) ($dashboard->pivot?->is_default ?? false)
        );

        return $default ?: $dashboards->first();
    }

    public function defaultCode(?User $user): ?string
    {
        $dashboard = $this->defaultDashboard($user);

        return $dashboard
            ? $this->dashboardCode($dashboard)
            : null;
    }

    public function routeName(string $dashboardCode): ?string
    {
        $code = $this->normalizeCode($dashboardCode);

        if (!in_array($code, self::DASHBOARDS, true)) {
            return null;
        }

        return 'dashboards.' . $code;
    }

    public function defaultRoute(?User $user): ?string
    {
        $code = $this->defaultCode($user);

        return $code ? $this->routeName($code) : null;
    }

    public function canSwitch(
        ?User $user,
        string $dashboardCode
    ): bool {
        return $this->canAccess($user, $dashboardCode);
    }

    public function hasDashboard(?User $user): bool
    {
        return $this->assignedDashboards($user)->isNotEmpty();
    }

    public function selectorDashboards(?User $user): Collection
    {
        return $this->assignedDashboards($user)
            ->map(function ($dashboard) {
                $code = $this->dashboardCode($dashboard);

                return [
                    'id' => $dashboard->getKey(),
                    'name' => $dashboard->getAttribute('name')
                        ?: Str::headline($code),
                    'code' => $code,
                    'route_name' => $this->routeName($code),
                    'is_default' => (bool) (
                        $dashboard->pivot?->is_default ?? false
                    ),
                ];
            })
            ->values();
    }
}
