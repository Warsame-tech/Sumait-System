<?php
namespace App\Http\Controllers\Nursing;

use App\Http\Controllers\Controller;
use App\Models\{Bed, ClinicalOrder, Department, Doctor, InpatientAdmission, NursingEntry, NursingServiceItem, NursingServiceRequest, Room, User};
use App\Services\Clinical\ClinicalCatalog;
use App\Services\Inpatient\{AdmissionService, AdmissionStaySummary, InpatientDirectory};
use App\Services\Nursing\{NursingAccess, NursingActivitySheet, NursingAssessment, NursingDocuments, NursingWorkspace, ServicePanel};
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class NursingController extends Controller
{
    public function __construct(private NursingAccess $access, private NursingWorkspace $workspace) {}

    public function index(Request $r)
    {
        $this->access->authorize($r->user(), 'dashboard');
        $d = $r->validate(['room_id' => 'nullable|integer', 'room_type' => 'nullable|in:shared,double,vip', 'search' => 'nullable|string|max:100',
            'state' => 'nullable|in:all,available,occupied,discharge_notice,locked', 'view' => 'nullable|in:list,beds', 'per_page' => 'nullable|in:10,25,50,100']);
        $rooms = $this->access->rooms($r->user())->with(['beds.currentAssignment.admission.patient'])->orderBy('room_number')->get();
        if (!empty($d['room_id'])) abort_unless($rooms->contains('id', (int) $d['room_id']), 403, 'This room is not assigned to you.');
        $noticeIds = DB::table('nursing_stays')->where('discharge_notice', true)->pluck('inpatient_admission_id');
        $selected = $rooms->filter(fn ($room) => (empty($d['room_id']) || $room->id == $d['room_id']) && (empty($d['room_type']) || $room->room_type === $d['room_type']));
        $assignable = app(InpatientDirectory::class)->availableRooms()->keyBy('id');
        $bedRows = collect();
        foreach ($rooms as $room) {
            foreach ($room->beds as $bed) {
                $assignment = $bed->currentAssignment;
                $active = $assignment && $assignment->admission?->status === 'active';
                $state = $active ? ($noticeIds->contains($assignment->inpatient_admission_id) ? 'discharge_notice' : 'occupied')
                    : ($bed->status === 'available' && !$assignment && $assignable->has($room->id) ? 'available' : 'locked');
                $bedRows->push(['room' => $room, 'bed' => $bed, 'state' => $state, 'admission' => $active ? $assignment->admission : null]);
            }
        }
        $cards = $rooms->groupBy('room_type')->map(function ($group, $type) use ($bedRows) {
            $beds = $bedRows->filter(fn ($row) => $row['room']->room_type === $type);
            return ['type' => $type, 'rooms' => $group->count(), 'total' => $beds->count(), 'counts' => $beds->countBy('state')];
        });
        $bedRows = $bedRows->filter(fn ($row) => $selected->contains('id', $row['room']->id));
        $counts = $bedRows->countBy('state');
        $admissions = InpatientAdmission::where('status', 'active')->whereHas('currentBedAssignment', fn ($q) => $q->whereIn('room_id', $selected->modelKeys()))
            ->when(($d['state'] ?? '') === 'discharge_notice', fn ($q) => $q->whereIn('id', $noticeIds))
            ->when(($d['state'] ?? '') === 'occupied', fn ($q) => $q->whereNotIn('id', $noticeIds))
            ->when(in_array($d['state'] ?? '', ['available', 'locked']), fn ($q) => $q->whereRaw('1=0'))
            ->when(!empty($d['search']), fn ($q) => $q->where(fn ($s) => $s->where('admission_number', 'like', '%'.$d['search'].'%')->orWhereHas('patient', function ($p) use ($d) {
                foreach (preg_split('/\s+/', trim($d['search'])) as $term) {
                    $p->where(fn ($n) => $n->where('uhid', 'like', '%'.$term.'%')->orWhere('first_name', 'like', '%'.$term.'%')->orWhere('middle_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'));
                }
            })))
            ->with(['patient', 'doctor.employee', 'secondaryDoctor.employee', 'department', 'currentBedAssignment.room', 'currentBedAssignment.bed'])
            ->latest('admission_date')->paginate((int) ($d['per_page'] ?? 25))->withQueryString();
        $visibleBeds = $bedRows->filter(fn ($row) => empty($d['state']) || $d['state'] === 'all' || $row['state'] === $d['state']);
        // Bed view search never exposes patient details outside the same admission scope.
        if (!empty($d['search'])) {
            $needle = mb_strtolower($d['search']);
            $visibleBeds = $visibleBeds->filter(fn ($row) => str_contains(mb_strtolower($row['bed']->bed_number.' '.$row['bed']->bed_code.' '.$row['room']->room_number.' '.
                $row['admission']?->admission_number.' '.$row['admission']?->patient?->uhid.' '.$row['admission']?->patient?->full_name), $needle));
        }
        $can = fn ($page, $ability = 'can_view') => $this->access->can($r->user(), $page, $ability);
        $pageTitle = 'Nursing Dashboard';
        $stores = $can('requests') ? app(ClinicalCatalog::class)->stores($r->user()) : collect();
        $canTransfer = $can('chart', 'can_edit') && app(PermissionService::class)->can($r->user(), 'inpatient.current.index', 'can_edit');
        return view('nursing.dashboard', compact('rooms', 'cards', 'counts', 'admissions', 'noticeIds', 'visibleBeds', 'can', 'pageTitle', 'stores', 'canTransfer'));
    }

    public function chart(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $r->validate(['entry_kind' => 'nullable|in:'.implode(',', array_keys(NursingWorkspace::ENTRIES)), 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $admission->load(['patient', 'doctor.employee', 'secondaryDoctor.employee', 'department', 'bedAssignments.room', 'bedAssignments.bed', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        $entries = NursingEntry::where('inpatient_admission_id', $admission->id)->with('author')
            ->when($r->filled('entry_kind'), fn ($q) => $q->where('kind', $r->entry_kind))
            ->when($r->filled('from'), fn ($q) => $q->where('recorded_at', '>=', $r->from.' 00:00:00'))
            ->when($r->filled('to'), fn ($q) => $q->where('recorded_at', '<=', $r->to.' 23:59:59'))
            ->latest('recorded_at')->latest('id')->paginate(25)->withQueryString();
        $can = fn ($page, $ability = 'can_view') => $this->access->canFor($r->user(), $admission, $page, $ability);
        $requests = $can('requests') ? NursingServiceRequest::where('inpatient_admission_id', $admission->id)->with(['items.order', 'items.reviewer', 'doctor.employee', 'author'])->latest('id')->paginate(15, ['*'], 'requests_page')->withQueryString() : null;
        $orders = $can('requests') ? ClinicalOrder::where('inpatient_admission_id', $admission->id)->where('patient_id', $admission->patient_id)->latest('id')->paginate(25, ['*'], 'orders_page')->withQueryString() : null;
        $notice = DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->first();
        $doctors = Doctor::where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->with('employee')->get();
        $departments = Department::admission()->orderBy('name')->get();
        $assignedDoctors = $doctors->whereIn('id', array_filter([$admission->attending_doctor_id, $admission->secondary_doctor_id, $admission->intake_details['third_doctor_id'] ?? null]));
        $canTransfer = $can('chart', 'can_edit') && app(PermissionService::class)->can($r->user(), 'inpatient.current.index', 'can_edit');
        $availableRooms = $canTransfer ? app(InpatientDirectory::class)->availableRooms($admission->id)->whereIn('id', $this->access->destinationRooms($r->user(), $admission)->pluck('id')) : collect();
        $stores = $can('requests') ? app(ClinicalCatalog::class)->stores($r->user()) : collect();
        $stay = app(AdmissionStaySummary::class)->summarize($admission, \Carbon\CarbonImmutable::now(config('app.timezone')));
        $doctorHistory = DB::table('nursing_doctor_transfers')->where('inpatient_admission_id', $admission->id)->latest('effective_at')->get();
        return view('nursing.chart', compact('admission', 'entries', 'requests', 'orders', 'notice', 'doctors', 'departments', 'assignedDoctors', 'can', 'canTransfer', 'availableRooms', 'stores', 'stay', 'doctorHistory'));
    }

    public function catalog(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'requests', 'can_create');
        $this->access->admission($r->user(), $admission, true);
        $d = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(NursingWorkspace::KINDS)), 'search' => 'nullable|string|max:100', 'store_id' => 'nullable|integer']);
        return response()->json(app(ClinicalCatalog::class)->search($r->user(), $d['kind'], $d['search'] ?? '', $r->filled('store_id') ? (int) $d['store_id'] : null));
    }

    /** Everything the Service Request window shows for one admission: doctors and the requested services by category. */
    public function servicePanel(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'requests');
        $this->access->admission($r->user(), $admission);
        $canApprove = $admission->status === 'active' && $this->access->can($r->user(), 'requests', 'can_approve');
        return response()->json(app(ServicePanel::class)->build($admission, ServicePanel::doctorIds($admission),
            $this->access->can($r->user(), 'requests', 'can_create'),
            fn ($item) => $canApprove ? route('nursing.services.review', [$admission, $item]) : null,
            ['catalog' => route('nursing.catalog', $admission), 'store' => route('nursing.services.store', $admission), 'chart' => route('nursing.chart.show', $admission)],
            ['can_approve' => $canApprove]));
    }

    /** Daily Activity Sheet for one admission and day (JSON for the sheet window). */
    public function activitySheet(Request $r, InpatientAdmission $admission, NursingActivitySheet $sheet)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $date = $sheet->date($admission, $r->query('date'));
        return response()->json($this->sheetPayload($r, $admission, $sheet, $date, $sheet->readings($admission, $date)));
    }

    public function saveActivitySheet(Request $r, InpatientAdmission $admission, NursingActivitySheet $sheet)
    {
        try { $readings = $sheet->save($r->user(), $admission, $r->all()); }
        catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) throw $e;
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $date = $sheet->date($admission->fresh(), $r->input('date'));
        return response()->json(['message' => 'Daily activity sheet saved.'] + $this->sheetPayload($r, $admission, $sheet, $date, $readings));
    }

    private function sheetPayload(Request $r, InpatientAdmission $admission, NursingActivitySheet $sheet, \Carbon\CarbonImmutable $date, array $readings): array
    {
        $admission->loadMissing(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        [$first, $last] = $sheet->range($admission);
        return [
            'admission' => ['id' => $admission->id, 'number' => $admission->admission_number, 'patient' => $admission->patient->full_name, 'uhid' => $admission->patient->uhid,
                'bed' => trim('Room '.($admission->currentBedAssignment?->room?->room_number ?? '—').' · Bed '.($admission->currentBedAssignment?->bed?->bed_number ?? '—'))],
            'date' => $date->toDateString(), 'date_label' => $date->format('D d/m/Y'), 'min_date' => $first->toDateString(), 'max_date' => $last->toDateString(),
            'readings' => $readings, 'version' => $sheet->version($readings),
            'can_save' => $admission->status === 'active' && $this->access->canFor($r->user(), $admission, 'chart', 'can_create'),
            'urls' => ['sheet' => route('nursing.activity.show', $admission), 'save' => route('nursing.activity.store', $admission)],
        ];
    }

    private function mutation(Request $r, callable $work)
    {
        $fail = fn (string $message) => $r->expectsJson() ? response()->json(['message' => $message], 422) : back()->withErrors(['nursing' => $message])->withInput();
        try { $work(); }
        catch (\DomainException $e) { return $fail($e->getMessage()); }
        catch (HttpException $e) {
            if ($e->getStatusCode() !== 422 && $e->getStatusCode() !== 409) throw $e;
            return $fail($e->getMessage());
        }
        return $r->expectsJson() ? response()->json(['message' => 'Saved successfully.']) : back()->with('success', 'Saved successfully.');
    }

    public function entry(Request $r, InpatientAdmission $admission) { return $this->mutation($r, fn () => $this->workspace->entry($r->user(), $admission, $r->all())); }
    public function services(Request $r, InpatientAdmission $admission) { return $this->mutation($r, fn () => $this->workspace->request($r->user(), $admission, $r->all())); }
    public function review(Request $r, InpatientAdmission $admission, NursingServiceItem $item) { return $this->mutation($r, fn () => $this->workspace->review($r->user(), $admission, $item, $r->all())); }
    public function notice(Request $r, InpatientAdmission $admission) { return $this->mutation($r, fn () => $this->workspace->notice($r->user(), $admission, $r->all())); }
    public function doctor(Request $r, InpatientAdmission $admission) { return $this->mutation($r, fn () => $this->workspace->transferDoctor($r->user(), $admission, $r->all())); }

    /** Transfer Patient window: free beds in the nurse's rooms, billing wards with their rates, and the reasons list. */
    public function transferPanel(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'chart', 'can_edit', $admission);
        \App\Services\Inpatient\InpatientAccess::authorize($r->user(), 'current', 'can_edit');
        $this->access->admission($r->user(), $admission, true);
        $admission->load(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        $current = $admission->currentBedAssignment;
        $rooms = app(InpatientDirectory::class)->availableRooms($admission->id)->whereIn('id', $this->access->destinationRooms($r->user(), $admission)->pluck('id'));
        $rate = fn ($room) => 'USD '.$room->base_rate.' / '.str_replace('_', ' ', $room->billing_basis);
        return response()->json([
            'admission' => ['id' => $admission->id, 'number' => $admission->admission_number, 'patient' => $admission->patient->full_name, 'uhid' => $admission->patient->uhid,
                'bed' => 'Room '.($current?->room?->room_number ?? '—').' · Bed '.($current?->bed?->bed_number ?? '—'),
                'billing' => ($current?->accommodation_snapshot['billing_room_code'] ?? $current?->room?->room_code).' · USD '.$current?->room_base_rate],
            'wards' => $rooms->values()->map(fn ($room) => ['id' => $room->id, 'label' => 'Room '.$room->room_number.' · '.$room->room_code.' ('.ucfirst($room->room_type).')',
                'rate' => $rate($room), 'beds' => $room->beds->where('id', '!=', $current?->bed_id)->values()->map(fn ($bed) => ['id' => $bed->id, 'label' => 'Bed '.$bed->bed_number.' · '.$bed->bed_code])])
                ->filter(fn ($ward) => $ward['beds']->isNotEmpty())->values(),
            'billing_wards' => Room::where('status', 'active')->orderBy('room_number')->get()->map(fn ($room) => ['id' => $room->id, 'label' => 'Room '.$room->room_number.' · '.$room->room_code.' · '.$rate($room)]),
            'can_override' => app(PermissionService::class)->can($r->user(), 'inpatient.current.index', 'can_approve'),
            'reasons' => NursingWorkspace::TRANSFER_REASONS,
            'url' => route('nursing.transfer', $admission),
        ]);
    }

    public function transfer(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'chart', 'can_edit', $admission);
        // The Transfer Patient window transfers at the current time.
        if (!$r->filled('assigned_at')) $r->merge(['assigned_at' => now(config('app.timezone'))->format('Y-m-d H:i:s')]);
        return $this->mutation($r, function () use ($r, $admission) {
            DB::transaction(function () use ($r, $admission) {
                \App\Models\Patient::whereKey($admission->patient_id)->lockForUpdate()->firstOrFail();
                $a = InpatientAdmission::whereKey($admission->id)->lockForUpdate()->firstOrFail();
                $this->access->admission($r->user(), $a, true);
                abort_unless($this->access->destinationRooms($r->user(), $a)->whereKey($r->integer('room_id'))->exists(), 403, 'Destination room is not assigned to you.');
                app(AdmissionService::class)->transfer($r->user(), $a, $r->all());
            }, 3);
        });
    }

    private function header(InpatientAdmission $a): array
    {
        $a->loadMissing(['patient', 'department', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        $room = $a->currentBedAssignment?->room;
        return ['id' => $a->id, 'number' => $a->admission_number, 'patient' => $a->patient->full_name, 'uhid' => $a->patient->uhid,
            'age_sex' => trim(($a->patient->age_display ?? '').' / '.ucfirst($a->patient->gender ?? ''), ' /'),
            'ward' => trim(($room ? ucfirst($room->room_type).' · Room '.$room->room_number : 'Room —').' - Bed '.($a->currentBedAssignment?->bed?->bed_number ?? '—')),
            'department' => $a->department?->name, 'admitted' => $a->admission_date->format('d M Y H:i'),
            'diagnosis' => collect($a->intake_details['diagnoses'] ?? [])->map(fn ($d) => trim(($d['code'] ?? '').' '.($d['name'] ?? '')))->filter()->implode(', ') ?: ($a->admission_reason ?: '—')];
    }

    private function staffName(Request $r): string { return $r->user()->employee?->full_name ?: ($r->user()->name ?? $r->user()->username); }

    /** Change Doctor window: active doctors of the admission departments, with the current primary / secondary marked. */
    public function doctorPanel(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'chart', 'can_edit', $admission);
        \App\Services\Inpatient\InpatientAccess::authorize($r->user(), 'current', 'can_edit');
        $this->access->admission($r->user(), $admission, true);
        $departments = Department::admission()->pluck('name', 'id');
        $doctors = Doctor::where('is_active', true)->whereHas('employee', fn ($q) => $q->active()->whereIn('department_id', $departments->keys()))->with('employee')->get()
            ->sortBy(fn ($d) => [$d->id === $admission->attending_doctor_id ? 0 : ($d->id === $admission->secondary_doctor_id ? 1 : 2), $d->employee->full_name])->values();
        return response()->json(['admission' => $this->header($admission), 'url' => route('nursing.doctor.change', $admission),
            'doctors' => $doctors->map(function ($d) use ($admission, $departments) {
                $photo = $d->employee->photo;
                return ['id' => $d->id, 'name' => $d->employee->full_name, 'specialization' => $d->specialization, 'department_id' => $d->employee->department_id,
                    'department' => $departments[$d->employee->department_id] ?? '', 'same_department' => $d->employee->department_id === $admission->department_id,
                    'photo' => $photo && preg_match('#^employees/[a-f0-9-]+\.(jpg|jpeg|png|webp)$#i', $photo) && is_file(public_path($photo)) ? asset($photo) : null,
                    'role' => $d->id === $admission->attending_doctor_id ? 'primary' : ($d->id === $admission->secondary_doctor_id ? 'secondary' : null)];
            })]);
    }

    /** Make one doctor the primary or the secondary doctor; the rest of the assignment follows the department rules. */
    public function changeDoctor(Request $r, InpatientAdmission $admission)
    {
        $d = $r->validate(['request_key' => 'required|uuid', 'doctor_id' => 'required|integer', 'role' => 'required|in:primary,secondary', 'reason' => 'required|string|min:3|max:2000']);
        $doctor = Doctor::with('employee')->find($d['doctor_id']);
        abort_unless($doctor?->employee, 422, 'Select an active doctor.');
        $secondary = $admission->secondary_doctor_id ? Doctor::with('employee')->find($admission->secondary_doctor_id) : null;
        if ($d['role'] === 'primary') {
            // A secondary doctor stays only while they work in the new primary doctor's department.
            $keep = $secondary && $secondary->id !== $doctor->id && $secondary->employee?->department_id === $doctor->employee->department_id;
            $target = ['department_id' => $doctor->employee->department_id, 'attending_doctor_id' => $doctor->id, 'secondary_doctor_id' => $keep ? $secondary->id : null];
        } else {
            abort_if($doctor->id === $admission->attending_doctor_id, 422, 'This doctor is already the primary doctor.');
            $target = ['department_id' => $admission->department_id, 'attending_doctor_id' => $admission->attending_doctor_id, 'secondary_doctor_id' => $doctor->id];
        }
        return $this->mutation($r, fn () => $this->workspace->transferDoctor($r->user(), $admission, $target + ['request_key' => $d['request_key'], 'reason' => $d['reason'],
            'effective_at' => now(config('app.timezone'))->format('Y-m-d H:i:s')]));
    }

    /** Discharge Intimation window. */
    public function dischargePanel(Request $r, InpatientAdmission $admission)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $stay = DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->first();
        $editor = $stay?->updated_by ? User::with('employee')->find($stay->updated_by) : null;
        $tz = config('app.timezone');
        return response()->json(['admission' => $this->header($admission), 'types' => NursingWorkspace::DISCHARGE_TYPES, 'nurse' => $this->staffName($r),
            'now' => now($tz)->format('Y-m-d\TH:i'), 'min' => $admission->admission_date->format('Y-m-d\TH:i'),
            'stay' => ['active' => (bool) ($stay->discharge_notice ?? false), 'version' => (int) ($stay->version ?? 0), 'type' => $stay->discharge_type ?? null,
                'at' => !empty($stay?->expected_discharge_at) ? \Carbon\CarbonImmutable::parse($stay->expected_discharge_at, $tz)->format('Y-m-d\TH:i') : null,
                'reason' => $stay->notice_reason ?? null, 'by' => $editor?->employee?->full_name ?? $editor?->username,
                'updated' => !empty($stay?->updated_at) ? \Carbon\CarbonImmutable::parse($stay->updated_at)->timezone($tz)->format('d M Y H:i') : null],
            'can_save' => $admission->status === 'active' && $this->access->canFor($r->user(), $admission, 'chart', 'can_edit'), 'url' => route('nursing.notice', $admission)]);
    }

    /** Discharge Summary / General Template window. */
    public function documentPanel(Request $r, InpatientAdmission $admission, NursingDocuments $docs)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $kind = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(NursingDocuments::KINDS))])['kind'];
        $theme = app(\App\Services\ThemeService::class);
        return response()->json(['admission' => $this->header($admission), 'kind' => $kind, 'title' => NursingDocuments::KINDS[$kind],
            'templates' => $docs->templates($kind), 'documents' => $docs->documents($admission, $kind)->map(fn ($d) => (array) $d + ['label' => $d->title.' · '.\Carbon\CarbonImmutable::parse($d->updated_at)->timezone(config('app.timezone'))->format('d M Y H:i').' · '.$d->updated_by]),
            'can_save' => $admission->status === 'active' && $this->access->canFor($r->user(), $admission, 'chart', 'can_create'), 'can_template' => $this->access->canFor($r->user(), $admission, 'chart', 'can_approve'),
            'print' => ['logo' => $theme->logoUrl(), 'hospital' => config('app.name')],
            'urls' => ['render' => route('nursing.documents.render', $admission), 'save' => route('nursing.documents.store', $admission), 'template' => route('nursing.templates.store')]]);
    }

    public function renderTemplate(Request $r, InpatientAdmission $admission, NursingDocuments $docs)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $d = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(NursingDocuments::KINDS)), 'template_id' => 'required|integer']);
        return response()->json($docs->render($r->user(), $admission, (int) $d['template_id'], $d['kind']));
    }

    public function saveDocument(Request $r, InpatientAdmission $admission, NursingDocuments $docs)
    {
        $saved = null;
        $response = $this->mutation($r, function () use ($r, $admission, $docs, &$saved) { $saved = $docs->save($r->user(), $admission, $r->all()); });
        return $saved ? response()->json(['message' => 'Document saved.', 'document' => $saved]) : $response;
    }

    public function saveTemplate(Request $r, NursingDocuments $docs)
    {
        $id = null;
        $response = $this->mutation($r, function () use ($r, $docs, &$id) { $id = $docs->saveTemplate($r->user(), $r->all()); });
        return $id ? response()->json(['message' => 'Template saved.', 'id' => $id]) : $response;
    }

    /** Nursing Assessment Form, filled with the latest assessment of this admission. */
    public function assessmentPanel(Request $r, InpatientAdmission $admission, NursingAssessment $form)
    {
        $this->access->authorize($r->user(), 'chart', 'can_view', $admission);
        $this->access->admission($r->user(), $admission);
        $latest = $form->latest($admission);
        return response()->json(['admission' => $this->header($admission), 'staff' => $this->staffName($r), 'now' => now(config('app.timezone'))->format('Y-m-d\TH:i'),
            'min' => $admission->admission_date->format('Y-m-d\TH:i'), 'values' => $latest?->content ?? (object) [],
            'last' => $latest ? $latest->recorded_at->format('d M Y H:i').' · '.($latest->author?->name ?? '') : null,
            'can_save' => $admission->status === 'active' && $this->access->canFor($r->user(), $admission, 'chart', 'can_create'), 'url' => route('nursing.assessment.store', $admission)]);
    }

    public function saveAssessment(Request $r, InpatientAdmission $admission, NursingAssessment $form)
    {
        return $this->mutation($r, fn () => $form->save($r->user(), $admission, $r->all()));
    }

    public function access(Request $r)
    {
        $this->access->authorize($r->user(), 'access');
        $r->validate(['user_id' => 'nullable|integer|exists:users,id']);
        $users = User::active()->with('employee', 'group')->orderBy('username')->get()->filter(fn ($u) => $u->isActive());
        $rooms = Room::orderBy('room_number')->get();
        $selected = DB::table('nursing_room_access')->where('user_id', $r->integer('user_id'))->pluck('room_id')->all();
        return view('nursing.access', compact('users', 'rooms', 'selected'));
    }

    public function saveAccess(Request $r)
    {
        $this->access->authorize($r->user(), 'access', 'can_edit');
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id', 'room_ids' => 'nullable|array|max:1000', 'room_ids.*' => 'integer|distinct|exists:rooms,id']);
        DB::transaction(function () use ($r, $d) {
            $user = User::whereKey($d['user_id'])->lockForUpdate()->firstOrFail();
            abort_unless($user->isActive(), 422, 'Select an active user.');
            $before = DB::table('nursing_room_access')->where('user_id', $user->id)->pluck('room_id')->all();
            $ids = $d['room_ids'] ?? [];
            DB::table('nursing_room_access')->where('user_id', $user->id)->whereNotIn('room_id', $ids)->delete();
            foreach ($ids as $id) DB::table('nursing_room_access')->insertOrIgnore(['user_id' => $user->id, 'room_id' => $id, 'granted_by' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->workspace->audit($r->user(), 'room_access_changed', $user, ['room_ids' => $ids], ['room_ids' => $before]);
        });
        return back()->with('success', 'Room access saved. Menu permissions remain controlled by Group Permissions.');
    }
}
