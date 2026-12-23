<?php
namespace App\Http\Controllers\Reports;
use App\Http\Controllers\Controller;
use App\Models\{Store,Supplier};
use App\Services\{PermissionService,ThemeService};
use App\Services\Reports\{ProcurementReportService,ProcurementReconciliationService,ProcurementReportExport};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Log};
use Illuminate\Validation\{Rule,ValidationException};
class ProcurementReportController extends Controller {
 public function __construct(private readonly ProcurementReportService $reports,private readonly ProcurementReconciliationService $reconciliation){}
 private function filters(Request $r): array {
  $f=$r->validate(['report'=>['nullable',Rule::in(array_keys(ProcurementReportService::REPORTS))],'date_from'=>['nullable','date_format:Y-m-d'],'date_to'=>['nullable','date_format:Y-m-d','before_or_equal:today'],'supplier_id'=>['nullable','integer','exists:suppliers,id'],'store_id'=>['nullable','integer','exists:stores,id'],'status'=>['nullable','string',Rule::in(['draft','submitted','issued','approved','partially_approved','partially_received','received','verified','posted','reversed','cancelled','rejected'])],'draw'=>['nullable','integer','min:0'],'start'=>['nullable','integer','min:0'],'length'=>['nullable','integer',Rule::in([10,25,50,100])],'search.value'=>['nullable','string','max:100'],'order.0.column'=>['nullable','integer','min:0','max:20'],'order.0.dir'=>['nullable',Rule::in(['asc','desc'])],'export'=>['nullable',Rule::in(['excel','data'])]]);
  $today=CarbonImmutable::today(config('app.timezone'));$f['report']??='purchases';$f['date_to']??=$today->toDateString();$f['date_from']??=$today->startOfYear()->toDateString();if($f['date_from']>$f['date_to'])throw ValidationException::withMessages(['date_to'=>'The end date must be on or after the start date.']);
  $f['allowed_stores']=$this->reports->storeIds($r->user());$f['full_store_scope']=count($f['allowed_stores'])===Store::count();if(!empty($f['store_id'])&&!in_array((int)$f['store_id'],$f['allowed_stores'],true))abort(403,'This store is outside your reporting access.');
  if(in_array($f['report'],['statement','aging','payments'])&&!empty($f['store_id']))throw ValidationException::withMessages(['store_id'=>'Store filtering applies to purchases, GRNI and the procurement summary. Financial invoices/payments are not split between stores.']);
  if(in_array($f['report'],['aging','grni'])&&!empty($f['status']))throw ValidationException::withMessages(['status'=>'This balance report includes only transactions posted and unreversed at the selected cutoff.']);
  return $f;
 }
 public function index(Request $r){
  abort_unless(app(PermissionService::class)->can($r->user(),'reports.procurement.index','can_view'),403);
  $f=$this->filters($r);
  if(!$r->expectsJson()&&!$r->has('draw')&&!$r->has('export'))return view('reports.procurement.index',['reports'=>ProcurementReportService::REPORTS,'filters'=>$f,'suppliers'=>Supplier::orderBy('name')->get(['id','supplier_code','name']),'stores'=>Store::whereIn('id',$f['allowed_stores'])->orderBy('name')->get(['id','store_code','name'])]);
  try{
   $payload=DB::transaction(function()use($f){
    $report=$f['report'];$definition=ProcurementReportService::REPORTS[$report];$base=DB::query()->fromSub($this->reports->query($report,$f),'report');$q=$this->reports->filtered($report,$f);$count=(clone $q)->count();$keys=array_keys($definition['columns']);$sort=$keys[(int)($f['order'][0]['column']??0)]??$keys[0];$q->orderBy($sort,($f['order'][0]['dir']??'asc')==='desc'?'desc':'asc');if($report==='statement')$q->orderBy('event_order')->orderBy('source_id');else $q->orderBy('id');
    if(!empty($f['export'])&&$count>25000)throw ValidationException::withMessages(['export'=>'This export exceeds 25,000 rows. Narrow the filters; no rows have been truncated.']);
    $rows=!empty($f['export'])?(clone $q)->get():(clone $q)->offset($f['start']??0)->limit($f['length']??10)->get();
    $supplier=empty($f['supplier_id'])?'All suppliers':(Supplier::find($f['supplier_id'])->name);$store=empty($f['store_id'])?'All authorized stores':Store::find($f['store_id'])->name;
    $note=in_array($report,['aging','grni'])?'Balances include all posted history through Date To; Date From does not reset balances.':($report==='statement'?'Running balances include all prior posted history per supplier. Reversals appear separately on their effective dates.':($report==='summary'?'Operational statuses are current. Financial amounts include posted transactions effective at the cutoff.':'Amounts use USD document records. Draft/cancelled statuses, when selected, are operational values and do not represent posted liabilities.'));
    return ['draw'=>(int)($f['draw']??0),'recordsTotal'=>(clone $base)->count(),'recordsFiltered'=>$count,'title'=>$definition['title'],'columns'=>$definition['columns'],'data'=>$this->reports->formatRows($report,$rows),'totals'=>$this->reports->totals($report,$q),'reconciliation'=>$this->reconciliation->generate($f),'filters'=>collect($f)->except(['allowed_stores'])->all(),'filter_description'=>$supplier.' · '.$store.' · Status: '.($f['status']??'Report defaults').' · Search: '.($f['search']['value']??'—'),'scope_note'=>$note,'currency'=>'USD','generated_at'=>now(config('app.timezone'))->format('d M Y H:i T')];
   });
   if(($f['export']??null)==='excel')return response(app(ProcurementReportExport::class)->excel($payload),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="procurement-'.$f['report'].'-'.$f['date_to'].'.xlsx"','Cache-Control'=>'no-store']);
   return response()->json($payload)->header('Cache-Control','no-store');
  }catch(ValidationException $e){throw $e;}catch(\Throwable $e){Log::error('Procurement report generation failed',['exception'=>$e,'user_id'=>$r->user()->id,'report'=>$f['report']]);return response()->json(['message'=>'Report could not be generated. Please retry or contact your administrator.'],500);}
 }
}
