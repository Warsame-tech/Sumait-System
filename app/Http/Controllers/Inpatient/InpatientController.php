<?php

namespace App\Http\Controllers\Inpatient;

use App\Http\Controllers\Controller;
use App\Models\Bed;
use App\Models\ClinicalNote;
use App\Models\ClinicalTerm;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\InpatientAdmission;
use App\Models\Patient;
use App\Models\Room;
use App\Models\RoomChargingPolicy;
use App\Services\Inpatient\AdmissionService;
use App\Services\Inpatient\ChargingPolicyService;
use App\Services\Inpatient\InpatientAccess;
use App\Services\Inpatient\InpatientDirectory;
use App\Services\Inpatient\RoomChargeCalculator;
use App\Services\Inpatient\RoomManagementService;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class InpatientController extends Controller
{
    public function __construct(private InpatientDirectory $directory) {}

    public function index(Request $r)
    {
        $page = $r->route('page');
        InpatientAccess::authorize($r->user(), $page);
        $filters = $this->directory->filter($r, $page);
        $records = match ($page) {
            'rooms' => $this->directory->roomQuery()->when($r->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('room_code', 'like', '%'.$filters['search'].'%')->orWhere('room_number', 'like', '%'.$filters['search'].'%')->orWhere('room_name', 'like', '%'.$filters['search'].'%')))->when($r->filled('status'), fn ($q) => $q->where('status', $filters['status']))->when($r->filled('room_type'), fn ($q) => $q->where('room_type', $filters['room_type']))->orderBy('room_number')->paginate((int) ($filters['per_page'] ?? 25))->withQueryString(),
            'policies' => RoomChargingPolicy::with('rules')->when($r->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('code', 'like', '%'.$filters['search'].'%')->orWhere('name', 'like', '%'.$filters['search'].'%')))->when($r->filled('status'), fn ($q) => $q->where('status', $filters['status']))->orderBy('code')->paginate((int) ($filters['per_page'] ?? 25))->withQueryString(),
            'current' => $this->directory->currentList($filters),
            default => null,
        };
        $permissions = app(PermissionService::class);
        $can = fn ($route, $ability = 'can_view') => $permissions->can($r->user(), 'inpatient.'.$route.'.index', $ability);

        return view('inpatient.index', ['page' => $page, 'records' => $records, 'can' => $can, 'metrics' => in_array($page, ['dashboard', 'rooms']) ? $this->directory->metrics() : [],
            'departments' => Department::admission()->orderBy('name')->get(), 'departmentNames' => Department::orderBy('name')->get()->keyBy('id'),
            'doctors' => Doctor::with('employee')->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->get(),
            'rooms' => Room::orderBy('room_number')->get(), 'policies' => RoomChargingPolicy::orderBy('name')->get(),
            'occupancy' => $page === 'dashboard' ? $this->directory->roomQuery()->orderBy('room_number')->get() : collect(),
            'recent' => $page === 'dashboard' && $can('current') ? InpatientAdmission::with(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed'])->where('status', 'active')->latest('id')->limit(8)->get() : collect(),
        ]);
    }

    private function mutation(callable $work)
    {
        try {
            $record = $work();

            return response()->json(['message' => 'Saved successfully.', 'id' => $record->id]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (QueryException $e) {
            if (! in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw $e;
            }

            return response()->json(['message' => 'This operation conflicts with an existing record or an allocation made by another user. Refresh and try again.'], 409);
        }
    }

    public function saveRoom(Request $r, ?Room $room = null)
    {
        return $this->mutation(fn () => app(RoomManagementService::class)->saveRoom($r->user(), $r->all(), $room));
    }

    public function saveBed(Request $r, Room $room, ?Bed $bed = null)
    {
        return $this->mutation(fn () => app(RoomManagementService::class)->saveBed($r->user(), $room, $r->all(), $bed));
    }

    public function savePolicy(Request $r, ?RoomChargingPolicy $policy = null)
    {
        return $this->mutation(fn () => app(ChargingPolicyService::class)->save($r->user(), $r->all(), $policy));
    }

    public function room(Request $r, Room $room)
    {
        InpatientAccess::authorize($r->user(), 'rooms');
        $room->load(['policy.rules', 'beds']);
        $canSeePatients = app(PermissionService::class)->can($r->user(), 'inpatient.current.index');
        $patients = $canSeePatients ? $room->assignments()->whereNull('released_at')->with('admission.patient')->get()->keyBy('bed_id')->map(fn ($a) => $a->admission->patient->uhid.' — '.$a->admission->patient->full_name) : collect();

        return response()->json(['room' => $room, 'patients' => $patients, 'can_create' => app(PermissionService::class)->can($r->user(), 'inpatient.rooms.index', 'can_create'), 'can_edit' => app(PermissionService::class)->can($r->user(), 'inpatient.rooms.index', 'can_edit')]);
    }

    public function policy(Request $r, RoomChargingPolicy $policy)
    {
        InpatientAccess::authorize($r->user(), 'policies');
        $data = $policy->load('rules')->toArray();
        $data['effective_from'] = $policy->effective_from?->toDateString();
        $data['effective_to'] = $policy->effective_to?->toDateString();

        return response()->json($data);
    }

    public function availability(Request $r)
    {
        $p = app(PermissionService::class);
        abort_unless($p->can($r->user(), 'inpatient.current.index', 'can_create') || $p->can($r->user(), 'inpatient.current.index', 'can_edit'), 403);
        $d = $r->validate(['admission_id' => 'nullable|integer|exists:inpatient_admissions,id', 'assignment_date' => 'nullable|date|before_or_equal:now']);
        if (! empty($d['admission_id'])) {
            abort_unless($p->can($r->user(), 'inpatient.current.index', 'can_edit'), 403);
            abort_unless(InpatientAdmission::whereKey($d['admission_id'])->where('status', 'active')->exists(), 422, 'Only active admissions can select a transfer bed.');
        }

        $at = isset($d['assignment_date']) ? CarbonImmutable::parse($d['assignment_date'], config('app.timezone')) : null;

        return response()->json($this->directory->availableRooms(isset($d['admission_id']) ? (int) $d['admission_id'] : null, $at)->map(fn ($room) => [
            'id' => $room->id, 'label' => $room->room_number.' — '.ucfirst($room->room_type).' — '.$room->physically_available_count.'/'.$room->beds_count.' beds available — USD '.$room->base_rate.' / '.str_replace('_', ' ', $room->billing_basis),
            'number' => $room->room_number, 'name' => $room->room_name, 'code' => $room->room_code,
            'type' => $room->room_type, 'exclusive' => (bool) $room->exclusive_occupancy,
            'base_rate' => $room->base_rate, 'billing_basis' => $room->billing_basis,
            'beds' => $room->beds->map(fn ($bed) => ['id' => $bed->id, 'label' => $bed->bed_number.' · '.$bed->bed_code]),
        ]));
    }

    public function admissionPage(Request $r, Patient $patient)
    {
        // Reuse the same permission, active-admission and referral checks as the context API.
        try {
            $this->patientAdmission($r, $patient);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 422) {
                throw $e;
            }

            return response()->view('patients.admission-unavailable', ['message' => $e->getMessage()], 422);
        }

        return view('patients.admission', compact('patient'));
    }

    public function patientAdmission(Request $r, Patient $patient)
    {
        InpatientAccess::authorize($r->user(), 'current', 'can_create');
        $r->validate(['referral_id' => 'nullable|integer|min:1']);
        $active = InpatientAdmission::where('patient_id', $patient->id)->where('status', 'active')->first();
        abort_if($active, 422, 'This patient already has an active inpatient admission: '.($active?->admission_number ?? '').'.');
        abort_unless($patient->is_active, 422, 'Activate this patient before admission.');
        $referrals = $this->directory->referrals()->whereHas('consultation', fn ($q) => $q->where('patient_id', $patient->id))
            ->whereDoesntHave('inpatientAdmission')->orderByDesc('finalized_at')->get()
            ->filter(fn ($note) => trim($note->document['admission_reason'] ?? '') !== '' && in_array($note->document['priority'] ?? 'routine', ['routine', 'urgent', 'emergency'], true))->values();
        $selected = $referrals->firstWhere('id', $r->integer('referral_id'));
        $permissions = app(PermissionService::class);

        return response()->json([
            'patient' => ['uhid' => $patient->uhid, 'name' => $patient->full_name,
                'age_gender' => ($patient->age_display ?? '—').' / '.($patient->gender ? ucfirst($patient->gender) : '—'), 'address' => $patient->address ?: '—'],
            'request_key' => (string) Str::uuid(), 'now_local' => now()->format('Y-m-d\TH:i:s'),
            'selected_referral_id' => $selected?->id ?? ($referrals->count() === 1 ? $referrals->first()->id : null),
            'referrals' => $referrals->map(fn ($note) => [
                'id' => $note->id, 'label' => $note->consultation->consultation_no.' · '.$note->finalized_at->format('d M Y H:i').' · '.$note->consultation->doctor?->employee?->full_name,
                'reason' => $note->document['admission_reason'], 'referring_doctor' => $note->consultation->doctor?->employee?->full_name,
                'department_id' => $note->document['department_id'] ?? null, 'priority' => $note->document['priority'] ?? 'routine',
                'attending_doctor_id' => $note->document['referral_doctor_id'] ?? $note->consultation->doctor_id,
                'created_at_local' => $note->created_at->format('Y-m-d\TH:i:s'),
            ]),
            'departments' => Department::admission()->orderBy('name')->get(['id', 'name'])->map(fn ($d) => ['id' => $d->id, 'label' => $d->name]),
            'doctors' => Doctor::with('employee')->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->get()->map(fn ($d) => ['id' => $d->id, 'label' => $d->employee->full_name, 'department_id' => $d->employee->department_id]),
            'staff' => Employee::active()->orderBy('first_name')->get()->map(fn ($e) => ['id' => $e->id, 'label' => $e->full_name.' · '.$e->employee_no]),
            'diagnoses' => ClinicalTerm::where('kind', 'diagnosis')->where('is_active', true)->orderBy('name')->get()->map(fn ($d) => ['id' => $d->id, 'label' => $d->name.($d->code ? ' · '.$d->code : '')]),
            'billing_rooms' => Room::where('status', 'active')->orderBy('room_number')->get()->map(fn ($room) => ['id' => $room->id, 'label' => $room->room_number.' · '.$room->room_code.' · USD '.$room->base_rate.' / '.str_replace('_', ' ', $room->billing_basis)]),
            'can_override_billing' => $permissions->can($r->user(), 'inpatient.current.index', 'can_approve'),
            'authorized_by' => $r->user()->username,
            'payment' => app(\App\Services\Inpatient\AdmissionDeposit::class)->context($r->user()),
            'redirect_url' => $permissions->can($r->user(), 'inpatient.current.index') ? route('inpatient.current.index') : route('patients.history', $patient),
        ]);
    }

    public function admitPatient(Request $r, Patient $patient)
    {
        InpatientAccess::authorize($r->user(), 'current', 'can_create');
        $d = $r->validate(['clinical_note_id' => 'nullable|integer|exists:clinical_notes,id']);

        $note = ! empty($d['clinical_note_id']) ? ClinicalNote::findOrFail($d['clinical_note_id']) : null;

        return $this->mutation(fn () => app(AdmissionService::class)->admit($r->user(), $note, $r->all(), $patient->id));
    }

    public function depositReceipt(Request $r, Patient $patient, InpatientAdmission $admission)
    {
        InpatientAccess::authorize($r->user(), 'current');
        abort_unless($admission->patient_id === $patient->id && $admission->deposit_journal_id, 404);
        $admission->load('depositJournal');
        abort_unless($admission->depositJournal?->status === \App\Models\JournalEntry::POSTED, 422, 'This admission has no posted deposit receipt.');

        return view('inpatient.deposit-receipt', compact('patient', 'admission'));
    }

    public function currentPatient(Request $r, InpatientAdmission $admission)
    {
        $p = app(PermissionService::class);
        abort_unless($admission->status === 'active' && $p->can($r->user(), 'inpatient.current.index'), 403);
        $admission->load(['patient', 'doctor.employee', 'secondaryDoctor.employee', 'referringDoctor.employee', 'department', 'bedAssignments.room', 'bedAssignments.bed', 'currentBedAssignment.room', 'currentBedAssignment.bed', 'depositJournal']);
        $estimates = $admission->bedAssignments->mapWithKeys(fn ($a) => [$a->id => app(RoomChargeCalculator::class)->calculate($a)]);
        $data = ['admission' => $admission, 'estimates' => $estimates];
        if ($r->boolean('print')) {
            return view('inpatient.current-print', $data);
        }

        return response()->json(['html' => view('inpatient._current-patient-detail', $data)->render(), 'request_key' => (string) Str::uuid(), 'now_local' => now()->format('Y-m-d\TH:i:s'),
            'admission' => ['id' => $admission->id, 'admission_number' => $admission->admission_number, 'patient' => $admission->patient->full_name,
                'room' => $admission->currentBedAssignment?->room?->room_number, 'bed' => $admission->currentBedAssignment?->bed?->bed_number,
                'room_type' => $admission->currentBedAssignment?->room?->room_type, 'assigned_at' => $admission->currentBedAssignment?->assigned_at?->format('d M Y H:i')]]);
    }

    public function transfer(Request $r, InpatientAdmission $admission)
    {
        return $this->mutation(fn () => app(AdmissionService::class)->transfer($r->user(), $admission, $r->all()));
    }
}
