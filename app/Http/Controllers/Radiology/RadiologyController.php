<?php
namespace App\Http\Controllers\Radiology;

use App\Http\Controllers\Controller;
use App\Models\{ClinicalOrder, DiagnosticGroup, DiagnosticTest, InpatientAdmission, RadiologyOrderTrack};
use App\Services\Radiology\RadiologyWorkflow;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Radiology menu pages: the imaging workflow from request to printed report. */
class RadiologyController extends Controller
{
    public function __construct(private RadiologyWorkflow $rad) {}

    private function filters(Request $r): array
    {
        $f = $r->validate(['uhid' => 'nullable|string|max:50', 'name' => 'nullable|string|max:100', 'group_id' => 'nullable|integer', 'test_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'type' => 'nullable|in:opd,ipd', 'diagnostic_no' => 'nullable|string|max:30']);
        // Requests are shown for the last 30 days unless dates are chosen.
        $f['from'] ??= now(config('app.timezone'))->subDays(30)->toDateString();
        $f['to'] ??= now(config('app.timezone'))->toDateString();
        return $f;
    }

    public function index(Request $r, string $page)
    {
        abort_unless(array_key_exists($page, RadiologyWorkflow::PAGES) && $page !== 'discharge', 404);
        RadiologyWorkflow::authorize($r->user(), $page);
        $f = $this->filters($r);
        return view('radiology.list', ['page' => $page, 'f' => $f, 'rows' => $this->rad->rows($page, $f),
            'groups' => DiagnosticGroup::where('is_active', true)->orderBy('group_name')->get(), 'tests' => DiagnosticTest::where('is_active', true)->orderBy('test_name')->get(['id', 'test_name']),
            'canCreate' => RadiologyWorkflow::can($r->user(), $page, 'can_create'), 'canEdit' => RadiologyWorkflow::can($r->user(), $page, 'can_edit'),
            'canApprove' => RadiologyWorkflow::can($r->user(), $page, 'can_approve'), 'nav' => $this->nav($r)]);
    }

    public function confirm(Request $r)
    {
        $d = $r->validate(['orders' => 'nullable|array', 'orders.*' => 'integer']);
        return $this->run(fn () => $this->rad->confirm($r->user(), $d['orders'] ?? []), fn ($n) => [null, $n.' request(s) confirmed. They are now in Report Entry.']);
    }

    public function entryForm(Request $r, ClinicalOrder $order)
    {
        RadiologyWorkflow::authorize($r->user(), 'entry');
        return view('radiology.entry', $this->rad->reportSheet($order) + ['nav' => $this->nav($r), 'canEdit' => RadiologyWorkflow::can($r->user(), 'entry', 'can_edit')]);
    }

    public function saveReport(Request $r, ClinicalOrder $order)
    {
        $d = $r->validate(['report' => 'required|string|max:200000']);
        return $this->run(fn () => $this->rad->saveReport($r->user(), $order, $d['report']), fn () => [route('radiology.entry'), 'Report saved. It is now in Approve Report.']);
    }

    public function approve(Request $r)
    {
        $d = $r->validate(['orders' => 'nullable|array', 'orders.*' => 'integer']);
        return $this->run(fn () => $this->rad->approve($r->user(), $d['orders'] ?? []), fn ($n) => [null, $n.' report(s) approved. Doctors can see them; print them in Print Diagnostic Report.']);
    }

    public function print(Request $r)
    {
        RadiologyWorkflow::authorize($r->user(), 'print');
        $d = $r->validate(['orders' => 'required|array|min:1', 'orders.*' => 'integer']);
        $tracks = RadiologyOrderTrack::with(['order.patient', 'order.doctor.employee', 'order.inpatientAdmission', 'reporter', 'approver'])
            ->whereIn('clinical_order_id', $d['orders'])->where('stage', 'approved')->orderBy('clinical_order_id')->get();
        abort_if($tracks->isEmpty(), 422, 'Only approved reports can be printed. Tick approved tests.');
        return view('radiology.print', ['tracks' => $tracks]);
    }

    public function cancel(Request $r, ClinicalOrder $order)
    {
        $d = $r->validate(['reason' => 'required|string|max:1000']);
        return $this->run(fn () => $this->rad->cancel($r->user(), $order, $d['reason']), fn () => [null, 'Diagnostic request cancelled.']);
    }

    public function discharge(Request $r)
    {
        RadiologyWorkflow::authorize($r->user(), 'discharge');
        $f = $r->validate(['uhid' => 'nullable|string|max:50', 'admission_number' => 'nullable|string|max:50', 'name' => 'nullable|string|max:100']);
        return view('radiology.discharge', ['rows' => $this->rad->dischargeRows($f), 'f' => $f, 'nav' => $this->nav($r), 'canApprove' => RadiologyWorkflow::can($r->user(), 'discharge', 'can_approve')]);
    }

    public function decideDischarge(Request $r, InpatientAdmission $admission)
    {
        $d = $r->validate(['status' => 'required|in:approved,cancelled', 'note' => 'nullable|string|max:1000']);
        return $this->run(fn () => $this->rad->decideDischarge($r->user(), $admission, $d['status'], $d['note'] ?? null),
            fn () => [null, $d['status'] === 'approved' ? 'Radiology approved the discharge.' : 'Radiology discharge approval cancelled.']);
    }

    /** Top links between the Radiology pages the user may open. */
    private function nav(Request $r): array
    {
        $links = [];
        foreach (RadiologyWorkflow::PAGES as $page => $label) if (RadiologyWorkflow::can($r->user(), $page)) $links[$page] = ['label' => $label, 'url' => route('radiology.'.$page)];
        return $links;
    }

    private function run(callable $work, callable $done)
    {
        try { $result = $work(); }
        catch (\DomainException $e) { return back()->withErrors(['radiology' => $e->getMessage()])->withInput(); }
        catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) throw $e;
            return back()->withErrors(['radiology' => $e->getMessage()])->withInput();
        }
        [$url, $message] = $done($result);
        return ($url ? redirect($url) : back())->with('success', $message);
    }
}
