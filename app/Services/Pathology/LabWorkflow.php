<?php
namespace App\Services\Pathology;

use App\Models\{AccountingAuditLog, ClinicalOrder, InpatientAdmission, IpdBill, LabContainer, LabDischargeClearance, LabInjection, LabOrderTrack, LabParameter, LabReferenceRange, LabSample, PathologyGroup, PathologyGroupSeries, PathologyTest, User};
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Validator};

/**
 * Pathology workflow for laboratory orders (OPD and IPD):
 * Sample Collection → Accept / Reject Sample → Result Entry → Approve Result → Print Lab Report.
 * A rejected sample goes back to Sample Collection. Approving completes the order (its result shows to doctors).
 * Charges: OPD tests are billed by OPD Billing; IPD tests by IPD Billing (cancelled tests are not charged).
 */
class LabWorkflow
{
    public const PAGES = ['collection' => 'Sample Collection', 'accept' => 'Accept Sample', 'results' => 'Result Entry', 'approve' => 'Approve Result',
        'reports' => 'Print Lab Report', 'cancel' => 'Cancel Lab Request', 'discharge' => 'Discharge Approval From Lab'];
    /** Sample number prefix by Pathology Group code when the group has no active series. */
    private const PREFIXES = ['HAEM' => 'HM', 'BIOC' => 'CH', 'MICRO' => 'MB', 'SERO' => 'SE', 'PARA' => 'PA'];

    public static function can(User $user, string $page, string $ability = 'can_view'): bool
    {
        return app(PermissionService::class)->can($user, 'pathology.'.$page, $ability);
    }

    public static function authorize(User $user, string $page, string $ability = 'can_view'): void
    {
        abort_unless(self::can($user, $page, $ability), 403, 'Pathology permission is required for this page.');
    }

    /** Laboratory orders for a page, with filters; grouped into the rows the page shows. */
    public function rows(string $page, array $f): Collection
    {
        $q = ClinicalOrder::with(['patient', 'labTrack.technician', 'labTrack.sampleType', 'inpatientAdmission.currentBedAssignment.room', 'inpatientAdmission.currentBedAssignment.bed', 'doctor.employee'])
            ->where('kind', 'laboratory');
        $stage = fn (array $stages, bool $orNone = false) => $q->where(fn ($w) => $w->whereHas('labTrack', fn ($t) => $t->whereIn('stage', $stages))
            ->when($orNone, fn ($x) => $x->orDoesntHave('labTrack')));
        match ($page) {
            'collection' => $stage(['pending', 'rejected'], true)->whereNotIn('status', ['cancelled', 'completed']),
            'accept' => $stage(['collected']),
            'results' => $stage(['accepted', 'resulted']),
            'approve' => $stage(['resulted', 'approved']),
            'reports' => $q->where('status', '!=', 'cancelled'),
            'cancel' => $stage(['pending', 'collected', 'accepted', 'rejected', 'resulted'], true)->whereNotIn('status', ['cancelled', 'completed']),
        };
        $from = $f['from'] ?? null; $to = $f['to'] ?? null;
        $q->when($from, fn ($x) => $x->where('created_at', '>=', CarbonImmutable::parse($from, config('app.timezone'))->startOfDay()->utc()))
            ->when($to, fn ($x) => $x->where('created_at', '<=', CarbonImmutable::parse($to, config('app.timezone'))->endOfDay()->utc()))
            ->when(!empty($f['uhid']), fn ($x) => $x->whereHas('patient', fn ($p) => $p->where('uhid', 'like', '%'.$f['uhid'].'%')))
            ->when(!empty($f['name']), fn ($x) => $x->whereHas('patient', fn ($p) => $p->where(fn ($n) => $n->where('first_name', 'like', '%'.$f['name'].'%')
                ->orWhere('middle_name', 'like', '%'.$f['name'].'%')->orWhere('last_name', 'like', '%'.$f['name'].'%'))))
            ->when(!empty($f['test_id']), fn ($x) => $x->where('details->id', (int) $f['test_id']))
            ->when(!empty($f['group_id']), fn ($x) => $x->whereIn('details->id', PathologyTest::where('pathology_group_id', $f['group_id'])->pluck('id')->all()))
            ->when(($f['type'] ?? '') === 'opd', fn ($x) => $x->whereNull('inpatient_admission_id'))
            ->when(($f['type'] ?? '') === 'ipd', fn ($x) => $x->whereNotNull('inpatient_admission_id'))
            ->when(!empty($f['sample_no']), fn ($x) => $x->whereHas('labTrack', fn ($t) => $t->where('sample_no', 'like', '%'.$f['sample_no'].'%')));
        $orders = $q->orderByDesc('id')->limit(500)->get();
        // Collection: one row per request (same patient, visit and day). Later pages: one row per sample.
        $key = fn (ClinicalOrder $o) => match ($page) {
            'collection' => $this->requestKey($o),
            'cancel' => 'order:'.$o->id,
            default => $o->labTrack?->sample_no ? 'sample:'.$o->labTrack->sample_no : 'order:'.$o->id,
        };
        return $orders->groupBy($key)->map(fn (Collection $group) => $this->row($group))->values();
    }

    private function requestKey(ClinicalOrder $o): string
    {
        return $o->patient_id.':'.($o->inpatient_admission_id ? 'a'.$o->inpatient_admission_id : 'c'.$o->consultation_id).':'.$o->created_at->timezone(config('app.timezone'))->toDateString();
    }

    private function row(Collection $orders): array
    {
        $first = $orders->sortBy('id')->first();
        $track = $first->labTrack;
        $admission = $first->inpatientAdmission;
        $bed = $admission?->currentBedAssignment;
        return ['request_no' => $first->id, 'order' => $first, 'orders' => $orders->sortBy('id')->values(), 'patient' => $first->patient, 'track' => $track,
            'stage' => $track?->stage ?? 'pending', 'sample_no' => $track?->sample_no, 'type' => $admission ? 'IPD' : 'OPD',
            'location' => $admission ? trim(ucfirst($bed?->room?->room_type ?? '').' Room '.($bed?->room?->room_number ?? '')) : 'OPD',
            'date' => $first->created_at->timezone(config('app.timezone')),
            'rejections' => $orders->map(fn ($o) => $o->labTrack?->rejection_reason)->filter()->unique()->values()];
    }

    /** Orders of one request still waiting for collection (the order given and its siblings). */
    public function collectable(ClinicalOrder $order): Collection
    {
        abort_unless($order->kind === 'laboratory', 404);
        return ClinicalOrder::with('labTrack', 'patient', 'doctor.employee')->where('kind', 'laboratory')->where('patient_id', $order->patient_id)
            ->when($order->inpatient_admission_id, fn ($q) => $q->where('inpatient_admission_id', $order->inpatient_admission_id), fn ($q) => $q->whereNull('inpatient_admission_id')->where('consultation_id', $order->consultation_id))
            ->whereNotIn('status', ['cancelled', 'completed'])->where(fn ($w) => $w->doesntHave('labTrack')->orWhereHas('labTrack', fn ($t) => $t->whereIn('stage', ['pending', 'rejected'])))
            ->get()->filter(fn ($o) => $this->requestKey($o) === $this->requestKey($order))->sortBy('id')->values();
    }

    public function test(ClinicalOrder $order): ?PathologyTest
    {
        return PathologyTest::with('pathologyGroup', 'labSample')->find($order->details['id'] ?? 0);
    }

    /** Sample Collection → Done: the ticked tests get a sample number (one per Pathology Group) and go to Accept Sample. */
    public function collect(User $user, ClinicalOrder $hint, array $input): int
    {
        self::authorize($user, 'collection', 'can_create');
        $d = Validator::make($input, ['orders' => 'required|array|min:1', 'orders.*.selected' => 'nullable|boolean', 'orders.*.lab_sample_id' => 'nullable|integer',
            'orders.*.sample_size' => 'nullable|string|max:50', 'orders.*.lab_injection_id' => 'nullable|integer', 'orders.*.lab_container_id' => 'nullable|integer'],
            ['orders.required' => 'Tick at least one test.'])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $allowed = $this->collectable($hint)->keyBy('id');
            $picked = collect($d['orders'])->filter(fn ($row) => !empty($row['selected']));
            abort_if($picked->isEmpty(), 422, 'Tick at least one test to collect.');
            $numbers = [];
            foreach ($picked as $orderId => $row) {
                $order = ClinicalOrder::whereKey($orderId)->lockForUpdate()->first();
                abort_unless($order && $allowed->has($order->id), 422, 'A test was changed by someone else. Reload the page.');
                $sample = LabSample::where('is_active', true)->find($row['lab_sample_id'] ?? 0);
                abort_unless($sample, 422, 'Choose the sample type for '.($order->details['text'] ?? 'each test').'.');
                $injection = empty($row['lab_injection_id']) ? null : LabInjection::where('is_active', true)->findOrFail($row['lab_injection_id']);
                $container = empty($row['lab_container_id']) ? null : LabContainer::where('is_active', true)->findOrFail($row['lab_container_id']);
                $group = $this->test($order)?->pathologyGroup;
                $numbers[$group?->id ?? 0] ??= $this->nextSampleNo($group);
                $track = LabOrderTrack::where('clinical_order_id', $order->id)->lockForUpdate()->first() ?? new LabOrderTrack(['clinical_order_id' => $order->id]);
                $track->fill(['stage' => 'collected', 'sample_no' => $numbers[$group?->id ?? 0], 'lab_sample_id' => $sample->id, 'sample_size' => $row['sample_size'] ?? null,
                    'lab_injection_id' => $injection?->id, 'lab_container_id' => $container?->id, 'collected_by' => $user->id, 'collected_at' => now(),
                    'accepted_by' => null, 'accepted_at' => null, 'version' => ($track->version ?? 0) + 1])->save();
                if ($order->status === 'pending') $order->update(['status' => 'processing', 'version' => $order->version + 1]);
                $this->audit($user, 'lab_sample_collected', $track, ['sample_no' => $track->sample_no]);
            }
            return count($picked);
        }, 3);
    }

    private function nextSampleNo(?PathologyGroup $group): string
    {
        $series = $group ? PathologyGroupSeries::where('pathology_group_id', $group->id)->where('is_active', true)->where('prefix_suffix', 'prefix')->latest('effective_from')->first() : null;
        $prefix = strtoupper($series?->series_value ?? (self::PREFIXES[$group?->group_code ?? ''] ?? substr($group?->group_code ?? 'LB', 0, 2))).now(config('app.timezone'))->format('y');
        $last = LabOrderTrack::where('sample_no', 'like', $prefix.'%')->lockForUpdate()->pluck('sample_no')
            ->map(fn ($no) => (int) substr($no, strlen($prefix)))->max() ?? 0;
        return $prefix.str_pad((string) max($last + 1, (int) ($series?->initial_number ?? 1)), 5, '0', STR_PAD_LEFT);
    }

    /** Accept or reject every test of one sample. A rejected sample goes back to Sample Collection with the reason. */
    public function accept(User $user, string $sampleNo, bool $accept, ?string $reason): void
    {
        self::authorize($user, 'accept', 'can_edit');
        abort_if(!$accept && mb_strlen(trim((string) $reason)) < 3, 422, 'Write the reason for rejecting the sample.');
        DB::transaction(function () use ($user, $sampleNo, $accept, $reason) {
            $tracks = LabOrderTrack::where('sample_no', $sampleNo)->where('stage', 'collected')->lockForUpdate()->get();
            abort_if($tracks->isEmpty(), 422, 'This sample is no longer waiting. Reload the page.');
            foreach ($tracks as $track) {
                $track->update($accept ? ['stage' => 'accepted', 'accepted_by' => $user->id, 'accepted_at' => now(), 'version' => $track->version + 1]
                    : ['stage' => 'rejected', 'rejection_reason' => 'Sample '.$sampleNo.': '.trim($reason), 'rejected_by' => $user->id, 'rejected_at' => now(), 'version' => $track->version + 1]);
                $this->audit($user, $accept ? 'lab_sample_accepted' : 'lab_sample_rejected', $track, ['sample_no' => $sampleNo, 'reason' => $reason]);
            }
        }, 3);
    }

    /** Tests of one sample for Result Entry, with each parameter's unit and normal range. */
    public function resultSheet(string $sampleNo): Collection
    {
        $tracks = LabOrderTrack::with('order.patient', 'order.doctor.employee')->where('sample_no', $sampleNo)->whereIn('stage', ['accepted', 'resulted', 'approved'])->get();
        abort_if($tracks->isEmpty(), 404);
        return $tracks->sortBy('clinical_order_id')->map(function (LabOrderTrack $track) {
            $order = $track->order;
            $test = $this->test($order);
            $saved = collect($track->results ?? [])->keyBy('key');
            $params = $test ? $test->testParameters()->where('is_active', true)->orderBy('sort_order')->get() : collect();
            $rows = $params->map(function ($tp) use ($order, $test, $track, $saved) {
                $p = LabParameter::find($tp->lab_parameter_id);
                $range = $this->range($p, $test, $track, $order);
                $key = 'p'.$tp->lab_parameter_id;
                return ['key' => $key, 'name' => $p?->parameter_name ?? 'Result', 'unit' => $range['unit'] ?? $p?->unit, 'range' => $range['text'], 'low' => $range['low'], 'high' => $range['high'],
                    'required' => (bool) $tp->is_required, 'value' => $saved[$key]['value'] ?? null];
            })->values();
            if ($rows->isEmpty()) $rows = collect([['key' => 'result', 'name' => $order->details['text'] ?? 'Result', 'unit' => null, 'range' => null, 'low' => null, 'high' => null, 'required' => true, 'value' => $saved['result']['value'] ?? null]]);
            return ['track' => $track, 'order' => $order, 'test' => $test, 'rows' => $rows];
        })->values();
    }

    private function range(?LabParameter $p, ?PathologyTest $test, LabOrderTrack $track, ClinicalOrder $order): array
    {
        if (!$p) return ['text' => null, 'low' => null, 'high' => null, 'unit' => null];
        $patient = $order->patient;
        $days = $patient?->date_of_birth ? (int) CarbonImmutable::parse($patient->date_of_birth)->diffInDays(now()) : null;
        $sex = strtolower((string) $patient?->gender);
        $range = LabReferenceRange::where('lab_parameter_id', $p->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('pathology_test_id')->orWhere('pathology_test_id', $test?->id))
            ->where(fn ($q) => $q->whereNull('lab_sample_id')->orWhere('lab_sample_id', $track->lab_sample_id))
            ->whereIn('sex', ['all', $sex])->whereDate('effective_from', '<=', now())->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', now()))
            ->when($days !== null, fn ($q) => $q->where(fn ($a) => $a->whereNull('age_min_days')->orWhere('age_min_days', '<=', $days))->where(fn ($a) => $a->whereNull('age_max_days')->orWhere('age_max_days', '>=', $days)))
            ->orderByRaw('pathology_test_id is null')->orderByRaw("sex = 'all'")->first();
        if (!$range) return ['text' => null, 'low' => null, 'high' => null, 'unit' => null];
        // Limits are shown with the parameter's decimal places (4.00-10.00), else without trailing zeros.
        $fmt = fn ($v) => $v === null ? null : ($p->decimal_places !== null ? number_format((float) $v, (int) $p->decimal_places, '.', '')
            : rtrim(rtrim(number_format((float) $v, 6, '.', ''), '0'), '.'));
        $low = $fmt($range->lower_limit); $high = $fmt($range->upper_limit);
        $text = $range->reference_text ?: ($low !== null && $high !== null ? $low.'-'.$high : ($low !== null ? '≥ '.$low : ($high !== null ? '≤ '.$high : null)));
        return ['text' => $text ?: null, 'low' => $range->lower_limit, 'high' => $range->upper_limit, 'unit' => $range->unit];
    }

    /** Result Entry → Save. Held tests are skipped; every other test needs all its required values. */
    public function saveResults(User $user, string $sampleNo, array $input): int
    {
        self::authorize($user, 'results', 'can_edit');
        $d = Validator::make($input, ['values' => 'nullable|array', 'values.*' => 'array', 'values.*.*' => 'nullable|string|max:1000', 'hold' => 'nullable|array'])->validate();
        return DB::transaction(function () use ($user, $sampleNo, $d) {
            $saved = 0;
            foreach ($this->resultSheet($sampleNo) as $sheet) {
                $track = LabOrderTrack::whereKey($sheet['track']->id)->lockForUpdate()->first();
                if (!empty($d['hold'][$track->clinical_order_id]) || !in_array($track->stage, ['accepted', 'resulted'], true)) continue;
                // A test with results already saved and no new values sent keeps its results.
                if ($track->stage === 'resulted' && !isset($d['values'][$track->clinical_order_id])) continue;
                $values = $d['values'][$track->clinical_order_id] ?? [];
                $results = [];
                foreach ($sheet['rows'] as $row) {
                    $value = trim((string) ($values[$row['key']] ?? ''));
                    abort_if($value === '' && $row['required'], 422, 'Enter '.$row['name'].' for '.($sheet['order']->details['text'] ?? 'the test').', or tick Hold Test.');
                    $flag = null;
                    if ($value !== '' && is_numeric($value)) {
                        if ($row['low'] !== null && (float) $value < (float) $row['low']) $flag = 'L';
                        if ($row['high'] !== null && (float) $value > (float) $row['high']) $flag = 'H';
                    }
                    $results[] = ['key' => $row['key'], 'name' => $row['name'], 'value' => $value, 'unit' => $row['unit'], 'range' => $row['range'], 'flag' => $flag];
                }
                $track->update(['stage' => 'resulted', 'results' => $results, 'result_by' => $user->id, 'result_at' => now(), 'version' => $track->version + 1]);
                $this->audit($user, 'lab_result_entered', $track, ['results' => $results]);
                $saved++;
            }
            abort_if($saved === 0, 422, 'No result was saved. Enter the values, or untick Hold Test.');
            return $saved;
        }, 3);
    }

    /** Approve Result: the order is completed and the result shows to the doctor. */
    public function approve(User $user, array $sampleNos): int
    {
        self::authorize($user, 'approve', 'can_approve');
        abort_if(!$sampleNos, 422, 'Tick the results to approve.');
        return DB::transaction(function () use ($user, $sampleNos) {
            $tracks = LabOrderTrack::with('order')->whereIn('sample_no', $sampleNos)->where('stage', 'resulted')->lockForUpdate()->get();
            abort_if($tracks->isEmpty(), 422, 'These results are no longer waiting. Reload the page.');
            foreach ($tracks as $track) {
                $track->update(['stage' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'version' => $track->version + 1]);
                $order = ClinicalOrder::whereKey($track->clinical_order_id)->lockForUpdate()->first();
                $text = collect($track->results)->map(fn ($r) => $r['name'].': '.$r['value'].($r['unit'] ? ' '.$r['unit'] : '').($r['range'] ? ' (normal '.$r['range'].')' : '').($r['flag'] ? ' '.$r['flag'] : ''))->implode("\n")
                    .($track->doctor_advice ? "\nAdvice: ".$track->doctor_advice : '');
                if (!in_array($order->status, ['completed', 'cancelled'], true)) {
                    $order->update(['status' => 'completed', 'result' => $text, 'completed_by' => $user->id, 'completed_at' => now(), 'version' => $order->version + 1]);
                }
                $this->audit($user, 'lab_result_approved', $track, ['sample_no' => $track->sample_no]);
            }
            return $tracks->count();
        }, 3);
    }

    public function advise(User $user, string $sampleNo, ?string $advice): void
    {
        self::authorize($user, 'approve', 'can_edit');
        DB::transaction(function () use ($user, $sampleNo, $advice) {
            $tracks = LabOrderTrack::where('sample_no', $sampleNo)->whereIn('stage', ['resulted'])->lockForUpdate()->get();
            abort_if($tracks->isEmpty(), 422, 'Advice can be added before the result is approved.');
            foreach ($tracks as $track) $track->update(['doctor_advice' => trim((string) $advice) ?: null, 'version' => $track->version + 1]);
            $this->audit($user, 'lab_advice_saved', $tracks->first(), ['sample_no' => $sampleNo, 'advice' => $advice]);
        }, 3);
    }

    /** Cancel Lab Request. A test already billed at OPD, or on a final IPD bill, cannot be cancelled here. */
    public function cancel(User $user, ClinicalOrder $hint, string $reason): void
    {
        self::authorize($user, 'cancel', 'can_edit');
        abort_if(mb_strlen(trim($reason)) < 3, 422, 'Write the reason for cancelling the test.');
        DB::transaction(function () use ($user, $hint, $reason) {
            $order = ClinicalOrder::whereKey($hint->id)->where('kind', 'laboratory')->lockForUpdate()->firstOrFail();
            abort_if(in_array($order->status, ['completed', 'cancelled'], true), 422, 'Approved or cancelled tests cannot be cancelled.');
            $billed = DB::table('opd_bill_lines')->where('clinical_order_id', $order->id)->exists();
            abort_if($billed, 422, 'This test is already billed at OPD. Cancel it from the OPD bill (refund) first, so accounting stays correct.');
            if ($order->inpatient_admission_id) {
                abort_if(IpdBill::where('inpatient_admission_id', $order->inpatient_admission_id)->where('status', 'finalized')->exists(), 422, 'The IPD bill of this patient is final. The test cannot be cancelled.');
            }
            $track = LabOrderTrack::where('clinical_order_id', $order->id)->lockForUpdate()->first() ?? new LabOrderTrack(['clinical_order_id' => $order->id]);
            $track->fill(['stage' => 'cancelled', 'cancel_reason' => trim($reason), 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'version' => ($track->version ?? 0) + 1])->save();
            $order->update(['status' => 'cancelled', 'version' => $order->version + 1]);
            $this->audit($user, 'lab_request_cancelled', $track, ['reason' => trim($reason)]);
        }, 3);
    }

    /** Inpatients the doctor or nurse has sent a Discharge Intimation for, with their laboratory clearance. */
    public function dischargeRows(array $f): Collection
    {
        $stays = DB::table('nursing_stays')->where('discharge_notice', true)->get()->keyBy('inpatient_admission_id');
        $admissions = InpatientAdmission::with(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed'])->whereIn('id', $stays->keys())->where('status', 'active')
            ->when(!empty($f['uhid']), fn ($q) => $q->whereHas('patient', fn ($p) => $p->where('uhid', 'like', '%'.$f['uhid'].'%')))
            ->when(!empty($f['admission_number']), fn ($q) => $q->where('admission_number', 'like', '%'.$f['admission_number'].'%'))
            ->when(!empty($f['name']), fn ($q) => $q->whereHas('patient', fn ($p) => $p->where('first_name', 'like', '%'.$f['name'].'%')))->get();
        $users = User::whereIn('id', $stays->pluck('updated_by'))->pluck('username', 'id');
        return $admissions->map(function ($a) use ($stays, $users) {
            $stay = $stays[$a->id];
            $clearance = LabDischargeClearance::with('decider')->where('inpatient_admission_id', $a->id)->latest('id')->first();
            return ['admission' => $a, 'requested_by' => $users[$stay->updated_by] ?? '—', 'requested_on' => CarbonImmutable::parse($stay->updated_at)->timezone(config('app.timezone')),
                'open_tests' => $this->openTests($a), 'clearance' => $clearance, 'status' => $clearance?->status ?? 'initial'];
        })->sortByDesc('requested_on')->values();
    }

    public function openTests(InpatientAdmission $admission): int
    {
        return ClinicalOrder::where('inpatient_admission_id', $admission->id)->where('kind', 'laboratory')->whereNotIn('status', ['completed', 'cancelled'])->count();
    }

    public function decideDischarge(User $user, InpatientAdmission $hint, string $status, ?string $note): void
    {
        self::authorize($user, 'discharge', 'can_approve');
        DB::transaction(function () use ($user, $hint, $status, $note) {
            $admission = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            abort_unless($admission->status === 'active' && DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->where('discharge_notice', true)->exists(), 422, 'This patient has no Discharge Intimation.');
            if ($status === 'approved') {
                $open = $this->openTests($admission);
                abort_if($open > 0, 422, $open.' laboratory test(s) of this patient are not finished. Approve or cancel them first.');
            }
            $row = LabDischargeClearance::create(['inpatient_admission_id' => $admission->id, 'status' => $status, 'note' => trim((string) $note) ?: null, 'decided_by' => $user->id]);
            $this->audit($user, 'lab_discharge_'.$status, $row, ['note' => $note]);
        }, 3);
    }

    /** Latest laboratory clearance of an admission (null when none). */
    public static function clearance(InpatientAdmission $admission): ?LabDischargeClearance
    {
        return LabDischargeClearance::where('inpatient_admission_id', $admission->id)->latest('id')->first();
    }

    private function audit(User $user, string $action, $record, array $after): void
    {
        AccountingAuditLog::create(['module' => 'pathology', 'action' => $action, 'record_type' => get_class($record), 'record_id' => $record->id, 'user_id' => $user->id, 'after_data' => $after]);
    }
}
