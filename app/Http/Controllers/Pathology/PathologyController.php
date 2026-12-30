<?php
namespace App\Http\Controllers\Pathology;

use App\Http\Controllers\Controller;
use App\Models\{ClinicalOrder, InpatientAdmission, LabContainer, LabInjection, LabOrderTrack, LabSample, PathologyGroup, PathologyTest};
use App\Services\Pathology\LabWorkflow;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Pathology menu pages: the laboratory workflow and the Sample Type / Injection / Container masters. */
class PathologyController extends Controller
{
    /** Masters: model, name column, label. */
    public const MASTERS = ['sample_type' => [LabSample::class, 'sample_name', 'Sample Types'], 'injection' => [LabInjection::class, 'name', 'Injections'], 'container' => [LabContainer::class, 'name', 'Containers']];

    public function __construct(private LabWorkflow $lab) {}

    private function filters(Request $r): array
    {
        $f = $r->validate(['uhid' => 'nullable|string|max:50', 'name' => 'nullable|string|max:100', 'group_id' => 'nullable|integer', 'test_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d', 'type' => 'nullable|in:opd,ipd', 'sample_no' => 'nullable|string|max:30', 'admission_number' => 'nullable|string|max:50']);
        // Open requests are shown for the last 30 days unless dates are chosen.
        $f['from'] ??= now(config('app.timezone'))->subDays(30)->toDateString();
        $f['to'] ??= now(config('app.timezone'))->toDateString();
        return $f;
    }

    public function index(Request $r, string $page)
    {
        abort_unless(array_key_exists($page, LabWorkflow::PAGES) && $page !== 'discharge', 404);
        LabWorkflow::authorize($r->user(), $page);
        $f = $this->filters($r);
        return view('pathology.list', ['page' => $page, 'f' => $f, 'rows' => $this->lab->rows($page, $f), 'lab' => $this->lab,
            'groups' => PathologyGroup::where('is_active', true)->orderBy('group_name')->get(), 'tests' => PathologyTest::where('is_active', true)->orderBy('test_name')->get(['id', 'test_name']),
            'canEdit' => LabWorkflow::can($r->user(), $page, 'can_edit'), 'canApprove' => LabWorkflow::can($r->user(), $page, 'can_approve'), 'nav' => $this->nav($r)]);
    }

    public function collectForm(Request $r, ClinicalOrder $order)
    {
        LabWorkflow::authorize($r->user(), 'collection');
        $orders = $this->lab->collectable($order);
        abort_if($orders->isEmpty(), 404);
        return view('pathology.collect', ['order' => $order, 'orders' => $orders, 'lab' => $this->lab, 'nav' => $this->nav($r),
            'samples' => LabSample::where('is_active', true)->orderBy('sample_name')->get(), 'injections' => LabInjection::where('is_active', true)->orderBy('id')->get(),
            'containers' => LabContainer::where('is_active', true)->orderBy('id')->get(), 'canCreate' => LabWorkflow::can($r->user(), 'collection', 'can_create')]);
    }

    public function collect(Request $r, ClinicalOrder $order)
    {
        return $this->run(fn () => $this->lab->collect($r->user(), $order, $r->all()), fn ($n) => [route('pathology.collection'), $n.' test(s) collected. They are now in Accept Sample.']);
    }

    public function accept(Request $r)
    {
        $d = $r->validate(['sample_no' => 'required|string|max:30', 'decision' => 'required|in:accept,reject', 'reason' => 'nullable|string|max:1000']);
        return $this->run(fn () => $this->lab->accept($r->user(), $d['sample_no'], $d['decision'] === 'accept', $d['reason'] ?? null),
            fn () => [null, $d['decision'] === 'accept' ? 'Sample '.$d['sample_no'].' accepted. It is now in Result Entry.' : 'Sample rejected. It went back to Sample Collection.']);
    }

    public function resultForm(Request $r, string $sample)
    {
        LabWorkflow::authorize($r->user(), 'results');
        $sheets = $this->lab->resultSheet($sample);
        return view('pathology.result', ['sample' => $sample, 'sheets' => $sheets, 'nav' => $this->nav($r), 'canEdit' => LabWorkflow::can($r->user(), 'results', 'can_edit')]);
    }

    public function saveResults(Request $r, string $sample)
    {
        return $this->run(fn () => $this->lab->saveResults($r->user(), $sample, $r->all()), fn ($n) => [route('pathology.results'), $n.' test result(s) saved. They are now in Approve Result.']);
    }

    public function approve(Request $r)
    {
        $d = $r->validate(['samples' => 'nullable|array', 'samples.*' => 'string|max:30']);
        return $this->run(fn () => $this->lab->approve($r->user(), $d['samples'] ?? []), fn ($n) => [null, $n.' test(s) approved. Doctors can see the results; print them in Print Lab Report.']);
    }

    public function advise(Request $r)
    {
        $d = $r->validate(['sample_no' => 'required|string|max:30', 'advice' => 'nullable|string|max:2000']);
        return $this->run(fn () => $this->lab->advise($r->user(), $d['sample_no'], $d['advice'] ?? null), fn () => [null, 'Advice saved.']);
    }

    public function print(Request $r)
    {
        LabWorkflow::authorize($r->user(), 'reports');
        $d = $r->validate(['orders' => 'required|array|min:1', 'orders.*' => 'integer']);
        $tracks = LabOrderTrack::with(['order.patient', 'order.doctor.employee', 'order.inpatientAdmission', 'technician', 'approver', 'sampleType'])
            ->whereIn('clinical_order_id', $d['orders'])->where('stage', 'approved')->get();
        abort_if($tracks->isEmpty(), 422, 'Only approved results can be printed. Tick approved tests.');
        return view('pathology.print', ['byPatient' => $tracks->groupBy(fn ($t) => $t->order->patient_id), 'lab' => $this->lab]);
    }

    public function cancel(Request $r, ClinicalOrder $order)
    {
        $d = $r->validate(['reason' => 'required|string|max:1000']);
        return $this->run(fn () => $this->lab->cancel($r->user(), $order, $d['reason']), fn () => [null, 'Lab request cancelled.']);
    }

    public function discharge(Request $r)
    {
        LabWorkflow::authorize($r->user(), 'discharge');
        $f = $r->validate(['uhid' => 'nullable|string|max:50', 'admission_number' => 'nullable|string|max:50', 'name' => 'nullable|string|max:100']);
        return view('pathology.discharge', ['rows' => $this->lab->dischargeRows($f), 'f' => $f, 'nav' => $this->nav($r), 'canApprove' => LabWorkflow::can($r->user(), 'discharge', 'can_approve')]);
    }

    public function decideDischarge(Request $r, InpatientAdmission $admission)
    {
        $d = $r->validate(['status' => 'required|in:approved,cancelled', 'note' => 'nullable|string|max:1000']);
        return $this->run(fn () => $this->lab->decideDischarge($r->user(), $admission, $d['status'], $d['note'] ?? null),
            fn () => [null, $d['status'] === 'approved' ? 'Laboratory approved the discharge.' : 'Laboratory discharge approval cancelled.']);
    }

    public function masters(Request $r, string $type)
    {
        [$model, $column, $label] = self::MASTERS[$type] ?? abort(404);
        $this->authorizeMaster($r, $type);
        return view('pathology.master', ['type' => $type, 'label' => $label, 'column' => $column, 'records' => $model::orderBy($column)->get(), 'nav' => $this->nav($r),
            'canCreate' => app(PermissionService::class)->can($r->user(), 'pathology.masters.'.$type, 'can_create'),
            'canEdit' => app(PermissionService::class)->can($r->user(), 'pathology.masters.'.$type, 'can_edit')]);
    }

    public function saveMaster(Request $r, string $type, ?int $record = null)
    {
        [$model, $column, $label] = self::MASTERS[$type] ?? abort(404);
        $this->authorizeMaster($r, $type, $record ? 'can_edit' : 'can_create');
        $table = (new $model)->getTable();
        $rules = [$column => ['required', 'string', 'max:'.($type === 'sample_type' ? 150 : 100), Rule::unique($table, $column)->ignore($record)], 'description' => 'nullable|string|max:1000', 'is_active' => 'nullable|boolean'];
        if ($type === 'sample_type') $rules['sample_code'] = ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique($table, 'sample_code')->ignore($record)];
        $d = $r->validate($rules);
        $d['is_active'] = $r->boolean('is_active', !$record);
        if ($type === 'sample_type') $d['sample_code'] = strtoupper($d['sample_code']);
        DB::transaction(function () use ($model, $record, $d) { $record ? $model::findOrFail($record)->update($d) : $model::create($d); });
        return back()->with('success', $record ? 'Saved.' : 'Added.');
    }

    private function authorizeMaster(Request $r, string $type, string $ability = 'can_view'): void
    {
        abort_unless(app(PermissionService::class)->can($r->user(), 'pathology.masters.'.$type, $ability), 403);
    }

    /** Top links between the Pathology pages the user may open. */
    private function nav(Request $r): array
    {
        $links = [];
        foreach (LabWorkflow::PAGES as $page => $label) if (LabWorkflow::can($r->user(), $page)) $links[$page] = ['label' => $label, 'url' => route('pathology.'.$page)];
        return $links;
    }

    private function run(callable $work, callable $done)
    {
        try { $result = $work(); }
        catch (\DomainException $e) { return back()->withErrors(['lab' => $e->getMessage()])->withInput(); }
        catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) throw $e;
            return back()->withErrors(['lab' => $e->getMessage()])->withInput();
        }
        [$url, $message] = $done($result);
        return ($url ? redirect($url) : back())->with('success', $message);
    }
}
