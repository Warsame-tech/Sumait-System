<?php
namespace App\Services\Clinical;

use App\Models\{Doctor, InpatientAdmission, User};
use App\Services\DashboardAccessService;
use App\Services\Nursing\ServicePanel;
use Illuminate\Database\Eloquent\Builder;

/** A doctor reaches only admissions where they are an assigned (attending, secondary or third) doctor. */
class DoctorInpatientAccess
{
    public function __construct(private DashboardAccessService $dashboards) {}

    public function doctor(User $user): Doctor
    {
        abort_unless($this->dashboards->isActiveUser($user) && $this->dashboards->canAccess($user, 'doctor'), 403, 'You cannot access the Doctor Dashboard.');
        abort_unless($user->employee_id, 403, 'No employee profile is linked to your account.');
        $doctor = Doctor::where('employee_id', $user->employee_id)->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->with('employee')->first();
        abort_unless($doctor, 403, 'Your account is not linked to an active doctor.');
        return $doctor;
    }

    public function admissions(Doctor $doctor): Builder
    {
        return InpatientAdmission::where('status', 'active')->where(fn ($q) => $q->where('attending_doctor_id', $doctor->id)
            ->orWhere('secondary_doctor_id', $doctor->id)->orWhere('intake_details->third_doctor_id', $doctor->id)
            ->orWhere('intake_details->third_doctor_id', (string) $doctor->id));
    }

    public function admission(Doctor $doctor, InpatientAdmission $admission, bool $mutate = false): void
    {
        abort_unless(in_array($doctor->id, ServicePanel::doctorIds($admission), true), 403, 'You are not an assigned doctor for this admission.');
        abort_if($mutate && $admission->status !== 'active', 422, 'This admission is closed.');
    }
}
