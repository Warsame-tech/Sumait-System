<?php
namespace App\Services\Nursing;

use App\Models\{Doctor, InpatientAdmission, Room, User};
use App\Services\{DashboardAccessService, PermissionService};
use Illuminate\Support\Facades\DB;

class NursingAccess
{
    /**
     * Patient charts, Service Requests and the Daily Activity Sheet are all managed from the Nursing
     * Dashboard, so the Nursing Dashboard permission row grants them (View / Create / Edit / Approve).
     */
    public const DASHBOARD_PAGES = ['dashboard', 'chart', 'requests'];
    /** What an assigned doctor may do in a patient's chart windows from the Doctor Dashboard (never approve). */
    public const DOCTOR_ABILITIES = ['can_view', 'can_create', 'can_edit'];

    /** @var array<int, int|null> doctor id per user, for one request */
    private array $doctorIds = [];

    public function can(User $user, string $page, string $ability = 'can_view'): bool
    {
        $page = in_array($page, self::DASHBOARD_PAGES, true) ? 'dashboard' : $page;
        return app(PermissionService::class)->can($user, 'nursing.'.$page.'.index', $ability);
    }

    /** Like can(), and an assigned doctor also reaches the chart windows of this admission. */
    public function canFor(User $user, InpatientAdmission $admission, string $page, string $ability = 'can_view'): bool
    {
        return $this->can($user, $page, $ability)
            || ($page === 'chart' && in_array($ability, self::DOCTOR_ABILITIES, true) && $this->assignedDoctor($user, $admission));
    }

    public function authorize(User $user, string $page, string $ability = 'can_view', ?InpatientAdmission $admission = null): void
    {
        abort_unless($admission ? $this->canFor($user, $admission, $page, $ability) : $this->can($user, $page, $ability), 403, 'Nursing permission is required for this action.');
    }

    /** True when the user is an active doctor with Doctor Dashboard access who is assigned (attending, secondary or third) to the admission. */
    public function assignedDoctor(User $user, InpatientAdmission $admission): bool
    {
        if (!array_key_exists($user->id, $this->doctorIds)) {
            $dashboards = app(DashboardAccessService::class);
            $this->doctorIds[$user->id] = $user->employee_id && $dashboards->isActiveUser($user) && $dashboards->canAccess($user, 'doctor')
                ? Doctor::where('employee_id', $user->employee_id)->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->value('id') : null;
        }
        $id = $this->doctorIds[$user->id];
        return $id !== null && in_array((int) $id, ServicePanel::doctorIds($admission), true);
    }

    public function rooms(User $user)
    {
        $q = Room::query();
        if (!$this->can($user, 'access', 'can_edit')) {
            $q->whereIn('id', DB::table('nursing_room_access')->where('user_id', $user->id)->select('room_id'));
        }
        return $q;
    }

    /** Rooms a patient may be moved to: the nurse's rooms; an assigned doctor may choose any room, as on Inpatient → Current Inpatients. */
    public function destinationRooms(User $user, InpatientAdmission $admission)
    {
        return $this->assignedDoctor($user, $admission) ? Room::query() : $this->rooms($user);
    }

    public function admission(User $user, InpatientAdmission $admission, bool $active = false): void
    {
        if ($active) abort_unless($admission->status === 'active', 422, 'This admission is no longer active. Its chart remains read only.');
        if ($this->assignedDoctor($user, $admission)) return;
        $assignment = $admission->currentBedAssignment()->first() ?? $admission->lastBedAssignment()->first();
        abort_unless($assignment && $this->rooms($user)->whereKey($assignment->room_id)->exists(), 403, 'You do not have nursing access to this room.');
    }
}
