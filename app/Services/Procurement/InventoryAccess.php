<?php

namespace App\Services\Procurement;

use App\Models\Store;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Auth\Access\AuthorizationException;

class InventoryAccess
{
    public function stores(User $user)
    {
        if (! app(PermissionService::class)->can($user, 'procurement.stock-movements.index', 'can_view')
            && ! app(PermissionService::class)->can($user, 'procurement.inventory.index', 'can_view')) {
            throw new AuthorizationException('Inventory view permission is required.');
        }
        $q = Store::query();
        if ($user->group?->name === 'Super Administrator') {
            return $q;
        }
        $employee = $user->employee;
        if (! $employee || $employee->employment_status !== 'active') {
            return $q->whereRaw('1=0');
        }

        return $q->where(fn ($q) => $q->where('responsible_employee_id', $employee->id)->when($employee->department_id, fn ($q) => $q->orWhere('department_id', $employee->department_id)));
    }
}
