<?php
namespace App\Services\Clinical;

use App\Models\{Consultation, Doctor, User};
use App\Services\{DashboardAccessService, PermissionService};

class ClinicalAccess
{
    public function can(User $user, string $field = 'can_view'): bool
    {
        $permissions = app(PermissionService::class);
        foreach (['total', 'pending', 'finalized', 'in_progress'] as $category) {
            if ($permissions->can($user, 'doctor.visits.'.$category, $field)) {
                return true;
            }
        }
        return false;
    }
    public function authorize(User $user, Consultation $visit, string $field = 'can_view'): void
    {
        $action = str_replace('can_', '', $field);
        abort_unless($this->allows($user, $visit, $field), 403, "You do not have permission to {$action} this consultation.");
    }

    public function allows(User $user, Consultation $visit, string $field = 'can_view'): bool
    {
        $own = Doctor::selectable()->where('employee_id', $user->employee_id)->whereKey($visit->doctor_id)->exists()
            && app(DashboardAccessService::class)->canAccess($user, 'doctor');
        return $this->can($user, $field) && ($own || $this->can($user, 'can_verify'));
    }
}
