<?php

namespace App\Services\Inpatient;

use App\Models\ClinicalNote;
use App\Models\InpatientAdmission;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InpatientDirectory
{
    public function referrals(): Builder
    {
        return ClinicalNote::where('document->refer_admission', true)->whereNotNull('finalized_at')
            ->whereHas('consultation', fn ($q) => $q->where('status', '!=', 'cancelled')->whereHas('patient', fn ($p) => $p->where('is_active', true)))
            ->with(['consultation.patient', 'consultation.doctor.employee', 'inpatientAdmission']);
    }

    public function roomQuery(): Builder
    {
        return Room::with('policy')->withCount(['beds', 'beds as physically_available_count' => fn ($q) => $q->where('status', 'available')->whereDoesntHave('currentAssignment'),
            'assignments as occupied_count' => fn ($q) => $q->whereNull('released_at'),
            'beds as unavailable_count' => fn ($q) => $q->whereIn('status', ['maintenance', 'blocked', 'inactive'])]);
    }

    public function metrics(): array
    {
        $rooms = $this->roomQuery()->get();
        $available = $operational = $occupied = $unavailable = 0;
        foreach ($rooms as $room) {
            $occupied += $room->occupied_count;
            $unavailable += $room->status === 'active' ? $room->unavailable_count : $room->beds_count;
            if ($room->status === 'active') {
                // Physical operational beds are distinct from beds assignable to a different patient.
                $operational += $room->physically_available_count + $room->occupied_count;
                $available += $room->exclusive_occupancy && $room->occupied_count > 0 ? 0 : $room->physically_available_count;
            }
        }

        return ['Current Inpatients' => InpatientAdmission::where('status', 'active')->count(), 'Total Rooms' => $rooms->count(),
            'Maximum Bed Capacity' => $rooms->sum('maximum_beds'), 'Configured Beds' => $rooms->sum('beds_count'), 'Operational Beds' => $operational,
            'Available Beds' => $available, 'Occupied Beds' => $occupied, 'Maintenance / Blocked / Inactive' => $unavailable,
            'Pending Admission Requests' => $this->referrals()->whereDoesntHave('inpatientAdmission')->count(),
            'Occupancy' => $operational ? round($occupied / $operational * 100, 1).'%' : '0%'];
    }

    public function availableRooms(?int $admissionId = null, ?CarbonImmutable $at = null)
    {
        $date = ($at ?? CarbonImmutable::now(config('app.timezone')))->toDateString();

        return $this->roomQuery()->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('charging_policy_id')->orWhereHas('policy', fn ($p) => $p->where('status', 'active')->has('rules')
                ->where(fn ($d) => $d->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date))
                ->where(fn ($d) => $d->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date))))
            ->where(fn ($q) => $q->where('exclusive_occupancy', false)->orWhereDoesntHave('assignments', fn ($a) => $a->whereNull('released_at')->when($admissionId, fn ($x) => $x->where('inpatient_admission_id', '!=', $admissionId))))
            ->whereHas('beds', fn ($b) => $b->where('status', 'available')->whereDoesntHave('currentAssignment'))
            ->with(['beds' => fn ($q) => $q->where('status', 'available')->whereDoesntHave('currentAssignment')->orderBy('bed_number')])->orderBy('room_number')->get()
            ->filter(fn ($room) => $room->maximum_beds > 0 && $room->beds_count <= $room->maximum_beds)->values();
    }

    public function filter(Request $r, string $page): array
    {
        $data = $r->validate(['search' => 'nullable|string|max:100', 'uhid' => 'nullable|string|max:60', 'patient' => 'nullable|string|max:100', 'admission_number' => 'nullable|string|max:40',
            'doctor_id' => 'nullable|integer|exists:doctors,id', 'department_id' => 'nullable|integer|exists:departments,id', 'room_id' => 'nullable|integer|exists:rooms,id',
            'status' => ['nullable', Rule::in(match ($page) {
                'rooms' => ['active', 'maintenance', 'blocked', 'inactive'], 'policies' => ['active', 'inactive'], default => ['active', 'discharged', 'cancelled', 'all']
            })],
            'priority' => 'nullable|in:routine,urgent,emergency', 'room_type' => 'nullable|in:shared,double,vip',
            'date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d', 'per_page' => 'nullable|in:10,25,50,100']);
        if (! empty($data['date_from']) && ! empty($data['date_to']) && $data['date_to'] < $data['date_from']) {
            throw ValidationException::withMessages(['date_to' => 'The end date must be on or after the start date.']);
        }

        return $data;
    }

    public function currentList(array $d)
    {
        $q = InpatientAdmission::with(['patient', 'doctor.employee', 'secondaryDoctor.employee', 'department', 'currentBedAssignment.room', 'currentBedAssignment.bed', 'lastBedAssignment.room', 'lastBedAssignment.bed']);
        $q->where('status', 'active');
        foreach (['department_id', 'priority'] as $key) {
            if (! empty($d[$key])) {
                $q->where($key, $d[$key]);
            }
        }
        if (! empty($d['doctor_id'])) {
            $q->where('attending_doctor_id', $d['doctor_id']);
        }
        if (! empty($d['room_id'])) {
            $q->whereHas('currentBedAssignment', fn ($a) => $a->where('room_id', $d['room_id']));
        }
        if (! empty($d['admission_number'])) {
            $q->where('admission_number', 'like', '%'.$d['admission_number'].'%');
        }
        $this->dateRange($q, $d, 'admission_date');
        $this->patientFilters($q, $d, 'patient', true);

        return $q->orderByDesc('admission_date')->orderByDesc('id')->paginate((int) ($d['per_page'] ?? 25))->withQueryString();
    }

    private function dateRange(Builder $q, array $d, string $column): void
    {
        if (! empty($d['date_from'])) {
            $q->where($column, '>=', CarbonImmutable::parse($d['date_from'], config('app.timezone'))->startOfDay());
        }
        if (! empty($d['date_to'])) {
            $q->where($column, '<=', CarbonImmutable::parse($d['date_to'], config('app.timezone'))->endOfDay());
        }
    }

    private function patientFilters(Builder $q, array $d, string $relation, bool $admission = false): void
    {
        if (! empty($d['uhid'])) {
            $q->whereHas($relation, fn ($p) => $p->where('uhid', 'like', '%'.$d['uhid'].'%'));
        }
        if (! empty($d['patient'])) {
            $q->whereHas($relation, fn ($p) => $this->nameSearch($p, $d['patient']));
        }
        if (! empty($d['search'])) {
            $q->where(function ($s) use ($d, $relation, $admission) {
                if ($admission) {
                    $s->where('admission_number', 'like', '%'.$d['search'].'%')->orWhereHas($relation, fn ($p) => $this->nameSearch($p, $d['search']));
                } else {
                    $s->whereHas($relation, fn ($p) => $this->nameSearch($p, $d['search']));
                }
            });
        }
    }

    private function nameSearch(Builder $q, string $text): void
    {
        foreach (preg_split('/\s+/', trim($text)) as $term) {
            $q->where(fn ($p) => $p->where('uhid', 'like', '%'.$term.'%')->orWhere('first_name', 'like', '%'.$term.'%')->orWhere('middle_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'));
        }
    }
}
