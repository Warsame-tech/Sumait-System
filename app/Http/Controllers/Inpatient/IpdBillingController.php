<?php
namespace App\Http\Controllers\Inpatient;

use App\Http\Controllers\Controller;
use App\Models\{InpatientAdmission, Room};
use App\Services\Inpatient\IpdBillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Inpatient → IPD Billing: the admission list (Make Bill / Modify Bill) and the bill page. */
class IpdBillingController extends Controller
{
    public const STATES = ['all' => 'All', 'admitted' => 'Admit', 'notice' => 'Discharge Intimation', 'discharged' => 'Discharge'];

    public function __construct(private IpdBillService $bills) {}

    public function index(Request $r)
    {
        IpdBillService::authorize($r->user());
        $f = $r->validate(['admission_number' => 'nullable|string|max:50', 'uhid' => 'nullable|string|max:50', 'name' => 'nullable|string|max:100',
            'mobile' => 'nullable|string|max:30', 'from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'room_id' => 'nullable|integer', 'state' => 'nullable|in:'.implode(',', array_keys(self::STATES))]);
        $notice = DB::table('nursing_stays')->where('discharge_notice', true)->pluck('inpatient_admission_id');
        $state = $f['state'] ?? 'all';
        $admissions = InpatientAdmission::query()->where('status', '!=', 'cancelled')
            ->with(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed', 'lastBedAssignment.room', 'lastBedAssignment.bed'])
            ->addSelect(['has_bill' => DB::table('ipd_bills')->selectRaw('count(*)')->whereColumn('ipd_bills.inpatient_admission_id', 'inpatient_admissions.id')])
            ->when($state === 'admitted', fn ($q) => $q->where('status', 'active')->whereNotIn('id', $notice))
            ->when($state === 'notice', fn ($q) => $q->where('status', 'active')->whereIn('id', $notice))
            ->when($state === 'discharged', fn ($q) => $q->where('status', 'discharged'))
            ->when(!empty($f['admission_number']), fn ($q) => $q->where('admission_number', 'like', '%'.$f['admission_number'].'%'))
            ->when(!empty($f['uhid']) || !empty($f['name']) || !empty($f['mobile']), fn ($q) => $q->whereHas('patient', function ($p) use ($f) {
                if (!empty($f['uhid'])) $p->where('uhid', 'like', '%'.$f['uhid'].'%');
                if (!empty($f['mobile'])) $p->where('mobile_number', 'like', '%'.$f['mobile'].'%');
                foreach (preg_split('/\s+/', trim($f['name'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $term) {
                    $p->where(fn ($n) => $n->where('first_name', 'like', '%'.$term.'%')->orWhere('middle_name', 'like', '%'.$term.'%')->orWhere('last_name', 'like', '%'.$term.'%'));
                }
            }))
            ->when(!empty($f['from']), fn ($q) => $q->where('admission_date', '>=', $f['from'].' 00:00:00'))
            ->when(!empty($f['to']), fn ($q) => $q->where('admission_date', '<=', $f['to'].' 23:59:59'))
            ->when(!empty($f['room_id']), fn ($q) => $q->whereHas('bedAssignments', fn ($b) => $b->where('room_id', $f['room_id'])))
            ->latest('admission_date')->latest('id')->paginate(25)->withQueryString();
        $rooms = Room::orderBy('room_number')->get();
        // Paid or not, for each admission on this page.
        $paid = $admissions->getCollection()->mapWithKeys(fn ($a) => [$a->id => $this->bills->build($a)['summary']]);
        return view('inpatient.billing.index', ['admissions' => $admissions, 'rooms' => $rooms, 'notice' => $notice, 'state' => $state, 'states' => self::STATES, 'paid' => $paid]);
    }

    public function show(Request $r, InpatientAdmission $admission)
    {
        IpdBillService::authorize($r->user());
        abort_if($admission->status === 'cancelled', 404);
        $data = $this->bills->build($admission);
        $data['print'] = $r->query('print');
        if (in_array($data['print'], ['provisional', 'breakup'], true)) return view('inpatient.billing.print', $data);
        $data['masters'] = $this->bills->masters();
        $data['canEdit'] = IpdBillService::can($r->user(), 'can_edit');
        $data['canCreate'] = IpdBillService::can($r->user(), 'can_create');
        $data['canPay'] = IpdBillService::can($r->user(), 'can_post');
        $data['canApprove'] = IpdBillService::can($r->user(), 'can_approve');
        $data['accounts'] = $this->bills->accounts();
        $data['labClearance'] = \Illuminate\Support\Facades\Schema::hasTable('lab_discharge_clearances') ? \App\Services\Pathology\LabWorkflow::clearance($admission) : null;
        $data['radiologyClearance'] = \Illuminate\Support\Facades\Schema::hasTable('radiology_discharge_clearances') ? \App\Services\Radiology\RadiologyWorkflow::clearance($admission) : null;
        $data['notice'] = DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->where('discharge_notice', true)->first();
        return view('inpatient.billing.show', $data);
    }

    public function save(Request $r, InpatientAdmission $admission)
    {
        return $this->mutation(fn () => $this->bills->save($r->user(), $admission, $r->all()), 'Bill saved.');
    }

    public function addService(Request $r, InpatientAdmission $admission)
    {
        return $this->mutation(fn () => $this->bills->addService($r->user(), $admission, $r->all()), 'Service added to the bill.');
    }

    public function removeService(Request $r, InpatientAdmission $admission, int $line)
    {
        return $this->mutation(fn () => $this->bills->removeService($r->user(), $admission, $line, $r->integer('version')), 'Service removed from the bill.');
    }

    public function pay(Request $r, InpatientAdmission $admission)
    {
        return $this->mutation(fn () => $this->bills->pay($r->user(), $admission, $r->all()), $r->input('kind') === 'refund' ? 'Refund paid and posted to accounting.' : 'Payment received and posted to accounting.');
    }

    public function approveDischarge(Request $r, InpatientAdmission $admission)
    {
        return $this->mutation(fn () => $this->bills->approveDischarge($r->user(), $admission, $r->all()), 'Discharge approved. The bill is final, charges are posted to accounting and the bed is free.');
    }

    private function mutation(callable $work, string $done)
    {
        try { $work(); }
        catch (\DomainException $e) { return back()->withErrors(['bill' => $e->getMessage()])->withInput(); }
        catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) throw $e;
            return back()->withErrors(['bill' => $e->getMessage()])->withInput();
        }
        return back()->with('success', $done);
    }
}
