<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\{AccountingAuditLog, Branch, Department, Doctor};
use App\Services\Reports\{PatientOutstandingService, ProcurementReportExport};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Validation\{Rule, ValidationException};

class PatientOutstandingController extends Controller
{
    public function __construct(private readonly PatientOutstandingService $reports) {}

    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'mode'=>'nullable|in:current,asof','cutoff'=>'nullable|date_format:Y-m-d|before_or_equal:today',
            'date_from'=>'nullable|date_format:Y-m-d','date_to'=>'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'service'=>['nullable',Rule::in(array_keys(PatientOutstandingService::SERVICES))],
            'department_id'=>'nullable|integer|exists:departments,id','doctor_id'=>'nullable|integer|exists:doctors,id',
            'branch_id'=>'nullable|integer|exists:branches,id','status'=>'nullable|in:unpaid,partial',
            'min_amount'=>['nullable','regex:/^\d{1,10}(\.\d{1,2})?$/D'],'max_amount'=>['nullable','regex:/^\d{1,10}(\.\d{1,2})?$/D'],
            'aging'=>'nullable|in:0,1-30,31-60,61-90,90+','search.value'=>'nullable|string|max:100',
            'draw'=>'nullable|integer|min:0','start'=>'nullable|integer|min:0','length'=>'nullable|integer|in:10,25,50,100',
            'order.0.column'=>'nullable|integer|between:0,12','order.0.dir'=>'nullable|in:asc,desc',
            'export'=>'nullable|in:data,excel',
        ]);
        $filters['mode'] ??= 'current';
        if ($filters['mode']==='asof' && empty($filters['cutoff'])) {
            throw ValidationException::withMessages(['cutoff'=>'Select a historical cutoff date.']);
        }
        $filters['cutoff'] = $filters['mode']==='current' ? CarbonImmutable::today(config('app.timezone'))->toDateString() : $filters['cutoff'];
        $branch = $this->reports->branch($request->user());
        abort_if($branch !== null && !empty($filters['branch_id']) && (int)$filters['branch_id'] !== $branch,403);
        if (isset($filters['min_amount'],$filters['max_amount']) &&
            \App\Models\Consultation::asCents($filters['min_amount']) > \App\Models\Consultation::asCents($filters['max_amount'])) {
            throw ValidationException::withMessages(['max_amount'=>'Maximum must be at least the minimum amount.']);
        }
        return [$filters,$branch];
    }

    private function audit(Request $request, string $action, array $filters): void
    {
        AccountingAuditLog::create(['module'=>'patient_outstanding_report','action'=>$action,
            'record_type'=>'report','record_id'=>0,'user_id'=>$request->user()->id,
            'after_data'=>$filters,'ip_address'=>$request->ip()]);
    }

    public function index(Request $request)
    {
        [$filters,$branch] = $this->filters($request);
        $this->audit($request, $request->has('export')?'export':'view', $filters);
        if (!$request->expectsJson() && !$request->has('draw') && !$request->has('export')) {
            return response()->view('reports.patient-outstanding.index', [
                'filters'=>$filters,
                'doctors'=>Doctor::with('employee')->whereHas('employee',fn($q)=>$q->when($branch,fn($q)=>$q->where('branch_id',$branch)))->get(),
                'departments'=>Department::orderBy('name')->get(['id','name']),
                'branches'=>Branch::when($branch,fn($q)=>$q->whereKey($branch))->orderBy('name')->get(['id','name']),
            ])->header('Cache-Control','no-store, private');
        }
        try {
            $payload = DB::transaction(function () use ($filters,$branch,$request) {
                $patients = $this->reports->patients($filters,$branch);
                $count = (clone $patients)->count();
                $summary = $this->reports->summary($patients,$filters,$branch);
                $keys = ['patient_id','uhid','patient_name','mobile','last_service_date','charges_cents','paid_cents','adjustments_cents','balance_cents','oldest_date','oldest_date','paid_cents'];
                $column = $keys[(int)($filters['order'][0]['column'] ?? 8)] ?? 'balance_cents';
                $patients->orderBy($column,$filters['order'][0]['dir'] ?? 'desc')->orderBy('patient_id');
                if (!empty($filters['export']) && $count>25000) {
                    throw ValidationException::withMessages(['export'=>'Export exceeds 25,000 patients. Narrow the filters.']);
                }
                $rows = !empty($filters['export']) ? $patients->get() : $patients->offset($filters['start'] ?? 0)->limit($filters['length'] ?? 10)->get();
                $description = collect($filters)->except(['draw','start','length','order','export'])->toJson(JSON_UNESCAPED_UNICODE);
                return ['draw'=>(int)($filters['draw'] ?? 0),'recordsTotal'=>$this->reports->patients(['cutoff'=>$filters['cutoff']],$branch)->count(),
                    'recordsFiltered'=>$count,'data'=>$rows->map(fn($row)=>$this->reports->format($row,$filters['cutoff']))->all(),
                    'summary'=>$summary,'totals'=>$summary['totals'],'reconciliation'=>[$this->reports->reconciliation($filters,$branch)],
                    'columns'=>PatientOutstandingService::COLUMNS,'title'=>'PATIENT OUTSTANDING PAYMENTS REPORT',
                    'filters'=>[...$filters,'date_from'=>$filters['date_from'] ?? 'All charge dates','date_to'=>$filters['cutoff']],
                    'filter_description'=>$description,
                    'scope_note'=>'USD · Age Since Charge · Due-date policy unavailable · Generated by '.$request->user()->username,
                    'generated_at'=>now(config('app.timezone'))->format('d M Y H:i T')];
            });
            if (($filters['export'] ?? '') === 'excel') {
                return response(app(ProcurementReportExport::class)->excel($payload),200,[
                    'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition'=>'attachment; filename="patient-outstanding-'.$filters['cutoff'].'.xlsx"',
                    'Cache-Control'=>'no-store, private']);
            }
            return response()->json($payload)->header('Cache-Control','no-store, private');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::error('Patient outstanding report failed',['user_id'=>$request->user()->id,'exception'=>$exception]);
            return response()->json(['message'=>'Unable to generate patient balances.'],500);
        }
    }

    public function details(Request $request, int $patient)
    {
        [$filters,$branch] = $this->filters($request);
        $result = DB::transaction(function () use ($filters,$branch,$patient,$request) {
            abort_unless($this->reports->patients($filters,$branch)->where('patient_id',$patient)->exists(),404);
            $rows = $this->reports->debts($filters,$branch)->where('debt.patient_id',$patient)->orderBy('charge_date')->get();
            abort_if($rows->isEmpty(),404);
            $ids = $rows->whereIn('service',['laboratory','radiology'])->pluck('id');
            $lines = $ids->isEmpty() ? collect() : DB::table('opd_bill_lines')->whereIn('opd_bill_id',$ids)->get()->groupBy('opd_bill_id');
            $pharmacyIds=$rows->where('service','pharmacy')->pluck('id');
            $pharmacyLines=$pharmacyIds->isEmpty()?collect():DB::table('pharmacy_sale_items')->whereIn('pharmacy_sale_id',$pharmacyIds)->select('pharmacy_sale_id','item_name as service_name','unit_selling_price as fee','discount_amount','quantity')->get()->groupBy('pharmacy_sale_id');
            return ['patient'=>collect($rows->first())->only(['uhid','patient_name','mobile','patient_active']),
                'data'=>$rows->map(fn($row)=>[
                    'date'=>$row->charge_date,'reference'=>$row->reference,'service'=>PatientOutstandingService::SERVICES[$row->service],
                    'doctor'=>$row->doctor_name,'department'=>$row->department,
                    'charge'=>\App\Services\Accounting\AccountingReportService::money((int)$row->gross_cents),
                    'adjustments'=>\App\Services\Accounting\AccountingReportService::money((int)$row->gross_cents-(int)$row->net_cents),
                    'paid'=>\App\Services\Accounting\AccountingReportService::money((int)$row->paid_cents),
                    'balance'=>\App\Services\Accounting\AccountingReportService::money((int)$row->net_cents-(int)$row->paid_cents),
                    'age_days'=>(int)CarbonImmutable::parse($row->charge_date)->diffInDays(CarbonImmutable::parse($filters['cutoff'])),
                    'status'=>$row->paid_cents>0?'Partially Paid':'Unpaid',
                    'items'=>$row->service==='consultation'?[]:($row->service==='pharmacy'?$pharmacyLines:$lines)->get($row->id,collect())->map(fn($line)=>[
                        'name'=>$line->service_name,'fee'=>$line->fee,'discount'=>$line->discount_amount ?? '0.00'])->values(),
                    'collection_url'=>$row->service==='pharmacy'
                        ? (app(\App\Services\PermissionService::class)->can($request->user(),'pharmacy.sales.index','can_view')?route('pharmacy.sales.show',$row->id):null)
                        : ($row->service!=='consultation' && app(\App\Services\PermissionService::class)->canCreate($request->user(),'patients.index')
                            ? route('patients.opd-services',['patient'=>$patient,'doctor_id'=>$row->doctor_id,'service_area'=>$row->service]) : null),
                ])->all()];
        });
        $this->audit($request,'patient_details',[...$filters,'patient_id'=>$patient]);
        return response()->json($result)->header('Cache-Control','no-store, private');
    }
}

