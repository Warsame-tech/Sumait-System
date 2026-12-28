<?php
namespace App\Services\Nursing;

use App\Models\{InpatientAdmission, Room, User};
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;

class NursingAccess
{
    /**
     * Patient charts, Service Requests and the Daily Activity Sheet are all managed from the Nursing
     * Dashboard, so the Nursing Dashboard permission row grants them (View / Create / Edit / Approve).
     */
    public const DASHBOARD_PAGES = ['dashboard', 'chart', 'requests'];

    public function can(User $user, string $page, string $ability = 'can_view'): bool
    {
        $page = in_array($page, self::DASHBOARD_PAGES, true) ? 'dashboard' : $page;
        return app(PermissionService::class)->can($user, 'nursing.'.$page.'.index', $ability);
    }

    public function authorize(User $user, string $page, string $ability = 'can_view'): void
    {
        abort_unless($this->can($user, $page, $ability), 403, 'Nursing permission is required for this action.');
    }

    public function rooms(User $user)
    {
        $q = Room::query();
        if (!$this->can($user, 'access', 'can_edit')) {
            $q->whereIn('id', DB::table('nursing_room_access')->where('user_id', $user->id)->select('room_id'));
        }
        return $q;
    }

    public function admission(User $user, InpatientAdmission $admission, bool $active = false): void
    {
        if ($active) abort_unless($admission->status === 'active', 422, 'This admission is no longer active. Its chart remains read only.');
        $assignment = $admission->currentBedAssignment()->first() ?? $admission->lastBedAssignment()->first();
        abort_unless($assignment && $this->rooms($user)->whereKey($assignment->room_id)->exists(), 403, 'You do not have nursing access to this room.');
    }
}
