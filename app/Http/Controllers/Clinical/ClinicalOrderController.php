<?php
namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Models\ClinicalOrder;
use App\Services\PermissionService;
use App\Services\Clinical\ClinicalWorkspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClinicalOrderController extends Controller
{
    private function authorizeKind(Request $r, string $kind, string $field = 'can_view'): void
    {
        abort_unless(array_key_exists($kind, ClinicalOrder::QUEUES), 404);
        abort_unless(app(PermissionService::class)->can($r->user(), 'clinical.orders.'.$kind, $field), 403);
    }
    public function index(Request $request, string $kind)
    {
        $this->authorizeKind($request, $kind);
        if (!$request->ajax()) return view('clinical.orders.index', ['kind' => $kind, 'canEdit' => app(PermissionService::class)->can($request->user(), 'clinical.orders.'.$kind, 'can_edit')]);
        $d = $request->validate(['draw' => 'nullable|integer|min:0', 'start' => 'nullable|integer|min:0', 'length' => 'nullable|integer|in:10,25,50,100', 'search.value' => 'nullable|string|max:100','status' => 'nullable|in:pending,processing,completed,cancelled']);
        $q = ClinicalOrder::with(['patient','consultation','inpatientAdmission'])->whereIn('kind', ClinicalOrder::QUEUES[$kind]); $total = (clone $q)->count();
        if ($request->filled('status')) $q->where('status', $request->status);
        if ($s = trim($request->input('search.value', ''))) {
            $s = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($x) => $x->where('reference','like',$s)->orWhere('details','like',$s)->orWhereHas('patient',fn ($p) => $p->where('uhid','like',$s)->orWhere('first_name','like',$s)->orWhere('last_name','like',$s)));
        }
        $filtered = (clone $q)->count();
        $columns = ['reference','created_at',null,null,'status'];
        $column = $columns[(int) $request->input('order.0.column', 1)] ?? 'created_at';
        $dir = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';
        $rows = $q->orderBy($column, $dir)->orderBy('id')->skip($request->integer('start'))->take($request->integer('length',25))->get()->map(fn ($o) => [
            'id'=>$o->id, 'reference'=>$o->reference, 'date'=>$o->created_at->format('d M Y H:i'), 'patient'=>$o->patient->uhid.' — '.$o->patient->full_name,
            'consultation'=>$o->consultation?->consultation_no ?? ('Admission '.($o->inpatientAdmission?->admission_number ?? '—')), 'details'=>$o->details, 'service'=>ClinicalOrder::LABELS[$o->kind] ?? $o->kind, 'status'=>$o->status, 'result'=>$o->result,'version'=>$o->version,
        ]);
        return response()->json(['draw'=>(int)($d['draw'] ?? 0),'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows]);
    }
    public function update(Request $request, ClinicalOrder $order, string $kind)
    {
        $this->authorizeKind($request, $kind, 'can_edit'); abort_unless(in_array($order->kind, ClinicalOrder::QUEUES[$kind], true), 404);
        // Dispensing must eventually use the inventory issue workflow. This queue cannot pretend to dispense.
        abort_if($kind === 'prescription', 422, 'Prescription remains pending until authorized Pharmacy Dispensing is implemented.');
        $data = $request->validate(['version'=>'required|integer|min:1','status'=>'required|in:processing,completed','result'=>'nullable|string|max:20000']);
        return DB::transaction(function () use ($request,$order,$data) {
            $o = ClinicalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if($o->version !== (int)$data['version'],409,'Order changed. Reload first.');
            abort_if(in_array($o->status,['completed','cancelled']),422,'Completed or cancelled orders cannot be processed.');
            if ($data['status'] === 'completed' && !trim($data['result'] ?? '')) abort(422,'Enter the actual result / procedure completion record.');
            $before = $o->toArray();
            $o->fill(['status'=>$data['status'],'result'=>$data['result'] ?? null,'version'=>$o->version+1]);
            if ($o->status === 'completed') $o->fill(['completed_by'=>$request->user()->id,'completed_at'=>now()]);
            $o->save();
            if ($o->consultation_id) app(ClinicalWorkspace::class)->audit($o->consultation_id,$request->user(),'order_update',$before,$o->toArray(),null);
            else app(\App\Services\Nursing\NursingWorkspace::class)->audit($request->user(),'order_update',$o,$o->toArray(),$before);
            return response()->json(['message'=>'Order updated.']);
        });
    }
}
