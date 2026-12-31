<?php
namespace App\Services\Radiology;

use App\Models\{AccountingAuditLog, ClinicalNote, ClinicalOrder, DiagnosticTest, InpatientAdmission, IpdBill, RadiologyDischargeClearance, RadiologyOrderTrack, User};
use App\Services\PermissionService;
use App\Services\RadiologyTemplateHtml;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Radiology workflow for radiology orders (OPD and IPD):
 * Confirm Request → Report Entry → Approve Report → Print Diagnostic Report.
 * Approving completes the order (its report shows to doctors).
 * Charges: OPD tests are billed by OPD Billing; IPD tests by IPD Billing (cancelled tests are not charged).
 */
class RadiologyWorkflow
{
    public const PAGES = ['confirm' => 'Confirm Request', 'entry' => 'Report Entry', 'approve' => 'Approve Report',
        'print' => 'Print Diagnostic Report', 'cancel' => 'Cancel Diagnostic Request', 'discharge' => 'Discharge Approval From Radiology'];
    /** Diagnostic number prefix by Diagnostic Group code; other groups use the first two letters of their code. */
    private const PREFIXES = ['XRAY' => 'XR', 'USG' => 'US', 'CT' => 'CT', 'MRI' => 'MR', 'ECG' => 'EC'];

    public function __construct(private RadiologyTemplateHtml $html) {}

    public static function can(User $user, string $page, string $ability = 'can_view'): bool
    {
        return app(PermissionService::class)->can($user, 'radiology.'.$page, $ability);
    }

    public static function authorize(User $user, string $page, string $ability = 'can_view'): void
    {
        abort_unless(self::can($user, $page, $ability), 403, 'Radiology permission is required for this page.');
    }

    /** Radiology orders for a page, with filters. One row per test. */
    public function rows(string $page, array $f): Collection
    {
        $q = ClinicalOrder::with(['patient', 'radiologyTrack.reporter', 'radiologyTrack.approver', 'inpatientAdmission.currentBedAssignment.room', 'doctor.employee'])
            ->where('kind', 'radiology');
        $stage = fn (array $stages, bool $orNone = false) => $q->where(fn ($w) => $w->whereHas('radiologyTrack', fn ($t) => $t->whereIn('stage', $stages))
            ->when($orNone, fn ($x) => $x->orDoesntHave('radiologyTrack')));
        match ($page) {
            'confirm' => $stage(['initial'], true)->whereNotIn('status', ['cancelled', 'completed']),
            'entry' => $stage(['confirmed', 'resulted']),
            'approve' => $stage(['resulted', 'approved']),
            'print' => $q->where('status', '!=', 'cancelled'),
            'cancel' => $stage(['initial', 'confirmed', 'resulted'], true)->whereNotIn('status', ['cancelled', 'completed']),
        };
        $from = $f['from'] ?? null; $to = $f['to'] ?? null;
        $q->when($from, fn ($x) => $x->where('created_at', '>=', CarbonImmutable::parse($from, config('app.timezone'))->startOfDay()->utc()))
            ->when($to, fn ($x) => $x->where('created_at', '<=', CarbonImmutable::parse($to, config('app.timezone'))->endOfDay()->utc()))
            ->when(!empty($f['uhid']), fn ($x) => $x->whereHas('patient', fn ($p) => $p->where('uhid', 'like', '%'.$f['uhid'].'%')))
            ->when(!empty($f['name']), fn ($x) => $x->whereHas('patient', fn ($p) => $p->where(fn ($n) => $n->where('first_name', 'like', '%'.$f['name'].'%')
                ->orWhere('middle_name', 'like', '%'.$f['name'].'%')->orWhere('last_name', 'like', '%'.$f['name'].'%'))))
            ->when(!empty($f['test_id']), fn ($x) => $x->where('details->id', (int) $f['test_id']))
            ->when(!empty($f['group_id']), fn ($x) => $x->whereIn('details->id', DiagnosticTest::where('diagnostic_group_id', $f['group_id'])->pluck('id')->all()))
            ->when(($f['type'] ?? '') === 'opd', fn ($x) => $x->whereNull('inpatient_admission_id'))
            ->when(($f['type'] ?? '') === 'ipd', fn ($x) => $x->whereNotNull('inpatient_admission_id'))
            ->when(!empty($f['diagnostic_no']), fn ($x) => $x->whereHas('radiologyTrack', fn ($t) => $t->where('diagnostic_no', 'like', '%'.$f['diagnostic_no'].'%')));
        $orders = $q->orderByDesc('id')->limit(500)->get();
        $priority = ClinicalNote::whereIn('consultation_id', $orders->pluck('consultation_id')->filter()->unique())->get(['consultation_id', 'document'])
            ->mapWithKeys(fn ($n) => [$n->consultation_id => $n->document['priority'] ?? null]);
        return $orders->map(fn (ClinicalOrder $o) => $this->row($o, ($priority[$o->consultation_id] ?? null) === 'emergency'));
    }

    private function row(ClinicalOrder $o, bool $emergency): array
    {
        $track = $o->radiologyTrack;
        $bed = $o->inpatientAdmission?->currentBedAssignment;
        return ['request_no' => $o->id, 'order' => $o, 'patient' => $o->patient, 'track' => $track, 'stage' => $track?->stage ?? 'initial',
            'diagnostic_no' => $track?->diagnostic_no, 'type' => $o->inpatient_admission_id ? 'IPD' : 'OPD', 'test' => $o->details['text'] ?? 'Test',
            'location' => $o->inpatient_admission_id ? trim(ucfirst($bed?->room?->room_type ?? '').' Room '.($bed?->room?->room_number ?? '')) : 'OPD',
            'date' => $o->created_at->timezone(config('app.timezone')), 'emergency' => $emergency];
    }

    public function test(ClinicalOrder $order): ?DiagnosticTest
    {
        return DiagnosticTest::with('group', 'template')->find($order->details['id'] ?? 0);
    }

    /** Confirm Request: each ticked test gets its own diagnostic number and goes to Report Entry. */
    public function confirm(User $user, array $orderIds): int
    {
        self::authorize($user, 'confirm', 'can_create');
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));
        abort_if(!$orderIds, 422, 'Tick at least one request to confirm.');
        return DB::transaction(function () use ($user, $orderIds) {
            $done = 0;
            foreach ($orderIds as $id) {
                $order = ClinicalOrder::whereKey($id)->where('kind', 'radiology')->lockForUpdate()->first();
                abort_unless($order && !in_array($order->status, ['cancelled', 'completed'], true), 422, 'A request was changed by someone else. Reload the page.');
                $track = RadiologyOrderTrack::where('clinical_order_id', $order->id)->lockForUpdate()->first() ?? new RadiologyOrderTrack(['clinical_order_id' => $order->id]);
                abort_unless(in_array($track->stage ?? 'initial', ['initial'], true), 422, 'Request '.$order->id.' is already confirmed. Reload the page.');
                $track->fill(['stage' => 'confirmed', 'diagnostic_no' => $this->nextDiagnosticNo($this->test($order)?->group?->group_code),
                    'confirmed_by' => $user->id, 'confirmed_at' => now(), 'version' => ($track->version ?? 0) + 1])->save();
                if ($order->status === 'pending') $order->update(['status' => 'processing', 'version' => $order->version + 1]);
                $this->audit($user, 'radiology_request_confirmed', $track, ['diagnostic_no' => $track->diagnostic_no]);
                $done++;
            }
            return $done;
        }, 3);
    }

    private function nextDiagnosticNo(?string $groupCode): string
    {
        $prefix = strtoupper(self::PREFIXES[$groupCode ?? ''] ?? substr($groupCode ?: 'RD', 0, 2)).now(config('app.timezone'))->format('y');
        $last = RadiologyOrderTrack::where('diagnostic_no', 'like', $prefix.'%')->lockForUpdate()->pluck('diagnostic_no')
            ->map(fn ($no) => (int) substr($no, strlen($prefix)))->max() ?? 0;
        return $prefix.str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
    }

    /** The order and track for Report Entry, with the report to start from (saved report, else the test's template). */
    public function reportSheet(ClinicalOrder $order): array
    {
        abort_unless($order->kind === 'radiology', 404);
        $track = RadiologyOrderTrack::where('clinical_order_id', $order->id)->whereIn('stage', ['confirmed', 'resulted', 'approved'])->first();
        abort_unless($track, 404);
        $test = $this->test($order);
        return ['order' => $order->load('patient', 'doctor.employee', 'inpatientAdmission'), 'track' => $track, 'test' => $test,
            'report' => $track->report ?? $this->html->sanitize($test?->template?->template_content ?? '<p><strong>Findings:</strong> </p><p><strong>Impression:</strong> </p>')];
    }

    /** Report Entry → Save. The report goes to Approve Report. */
    public function saveReport(User $user, ClinicalOrder $hint, string $report): void
    {
        self::authorize($user, 'entry', 'can_edit');
        $clean = $this->html->sanitize($report);
        abort_unless($this->html->meaningful($clean), 422, 'Write the report before saving.');
        abort_if(mb_strlen($clean) > 100000, 422, 'The report is too long.');
        DB::transaction(function () use ($user, $hint, $clean) {
            $track = RadiologyOrderTrack::where('clinical_order_id', $hint->id)->lockForUpdate()->first();
            abort_unless($track && in_array($track->stage, ['confirmed', 'resulted'], true), 422, 'This report can no longer be changed. Reload the page.');
            $track->update(['stage' => 'resulted', 'report' => $clean, 'result_by' => $user->id, 'result_at' => now(), 'version' => $track->version + 1]);
            $this->audit($user, 'radiology_report_entered', $track, ['diagnostic_no' => $track->diagnostic_no]);
        }, 3);
    }

    /** Approve Report: the order is completed and the report shows to the doctor. */
    public function approve(User $user, array $orderIds): int
    {
        self::authorize($user, 'approve', 'can_approve');
        abort_if(!$orderIds, 422, 'Tick the reports to approve.');
        return DB::transaction(function () use ($user, $orderIds) {
            $tracks = RadiologyOrderTrack::whereIn('clinical_order_id', array_map('intval', $orderIds))->where('stage', 'resulted')->lockForUpdate()->get();
            abort_if($tracks->isEmpty(), 422, 'These reports are no longer waiting. Reload the page.');
            foreach ($tracks as $track) {
                $track->update(['stage' => 'approved', 'approved_by' => $user->id, 'approved_at' => now(), 'version' => $track->version + 1]);
                $order = ClinicalOrder::whereKey($track->clinical_order_id)->lockForUpdate()->first();
                if (!in_array($order->status, ['completed', 'cancelled'], true)) {
                    $order->update(['status' => 'completed', 'result' => mb_substr(self::plainText($track->report), 0, 20000), 'completed_by' => $user->id, 'completed_at' => now(), 'version' => $order->version + 1]);
                }
                $this->audit($user, 'radiology_report_approved', $track, ['diagnostic_no' => $track->diagnostic_no]);
            }
            return $tracks->count();
        }, 3);
    }

    /** Report HTML as plain text lines, for the order result the doctor sees. */
    public static function plainText(?string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|h[1-6]|li|tr)>/i'], "\n", (string) $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim(preg_replace(["/[ \t\x{00A0}]+/u", "/\n\s*\n+/"], [' ', "\n"], $text));
    }

    /** Cancel Diagnostic Request. A test already billed at OPD, or on a final IPD bill, cannot be cancelled here. */
    public function cancel(User $user, ClinicalOrder $hint, string $reason): void
    {
        self::authorize($user, 'cancel', 'can_edit');
        abort_if(mb_strlen(trim($reason)) < 3, 422, 'Write the reason for cancelling the test.');
        DB::transaction(function () use ($user, $hint, $reason) {
            $order = ClinicalOrder::whereKey($hint->id)->where('kind', 'radiology')->lockForUpdate()->firstOrFail();
            abort_if(in_array($order->status, ['completed', 'cancelled'], true), 422, 'Approved or cancelled tests cannot be cancelled.');
            abort_if(DB::table('opd_bill_lines')->where('clinical_order_id', $order->id)->exists(), 422, 'This test is already billed at OPD. Cancel it from the OPD bill (refund) first, so accounting stays correct.');
            if ($order->inpatient_admission_id) {
                abort_if(IpdBill::where('inpatient_admission_id', $order->inpatient_admission_id)->where('status', 'finalized')->exists(), 422, 'The IPD bill of this patient is final. The test cannot be cancelled.');
            }
            $track = RadiologyOrderTrack::where('clinical_order_id', $order->id)->lockForUpdate()->first() ?? new RadiologyOrderTrack(['clinical_order_id' => $order->id]);
            $track->fill(['stage' => 'cancelled', 'cancel_reason' => trim($reason), 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'version' => ($track->version ?? 0) + 1])->save();
            $order->update(['status' => 'cancelled', 'version' => $order->version + 1]);
            $this->audit($user, 'radiology_request_cancelled', $track, ['reason' => trim($reason)]);
        }, 3);
    }

    /** Inpatients the doctor or nurse has sent a Discharge Intimation for, with their radiology clearance. */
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
            $clearance = RadiologyDischargeClearance::with('decider')->where('inpatient_admission_id', $a->id)->latest('id')->first();
            return ['admission' => $a, 'requested_by' => $users[$stay->updated_by] ?? '—', 'requested_on' => CarbonImmutable::parse($stay->updated_at)->timezone(config('app.timezone')),
                'open_tests' => $this->openTests($a), 'clearance' => $clearance, 'status' => $clearance?->status ?? 'initial'];
        })->sortByDesc('requested_on')->values();
    }

    public function openTests(InpatientAdmission $admission): int
    {
        return ClinicalOrder::where('inpatient_admission_id', $admission->id)->where('kind', 'radiology')->whereNotIn('status', ['completed', 'cancelled'])->count();
    }

    public function decideDischarge(User $user, InpatientAdmission $hint, string $status, ?string $note): void
    {
        self::authorize($user, 'discharge', 'can_approve');
        DB::transaction(function () use ($user, $hint, $status, $note) {
            $admission = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            abort_unless($admission->status === 'active' && DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->where('discharge_notice', true)->exists(), 422, 'This patient has no Discharge Intimation.');
            if ($status === 'approved') {
                $open = $this->openTests($admission);
                abort_if($open > 0, 422, $open.' radiology test(s) of this patient are not finished. Approve or cancel them first.');
            }
            $row = RadiologyDischargeClearance::create(['inpatient_admission_id' => $admission->id, 'status' => $status, 'note' => trim((string) $note) ?: null, 'decided_by' => $user->id]);
            $this->audit($user, 'radiology_discharge_'.$status, $row, ['note' => $note]);
        }, 3);
    }

    /** Latest radiology clearance of an admission (null when none). */
    public static function clearance(InpatientAdmission $admission): ?RadiologyDischargeClearance
    {
        return RadiologyDischargeClearance::where('inpatient_admission_id', $admission->id)->latest('id')->first();
    }

    private function audit(User $user, string $action, $record, array $after): void
    {
        AccountingAuditLog::create(['module' => 'radiology', 'action' => $action, 'record_type' => get_class($record), 'record_id' => $record->id, 'user_id' => $user->id, 'after_data' => $after]);
    }
}
