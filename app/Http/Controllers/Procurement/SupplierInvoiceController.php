<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\{AccountingAuditLog,GoodsReceiptItem,PurchaseOrder,Supplier,SupplierInvoice};
use App\Services\PermissionService;
use App\Services\Procurement\SupplierInvoiceWorkflowService;
use Brick\Math\{BigDecimal,RoundingMode};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Log,Validator};
use Illuminate\Validation\{Rule,ValidationException};

class SupplierInvoiceController extends Controller
{
    public function __construct(private readonly SupplierInvoiceWorkflowService $workflow){}
    public function index(Request $r)
    {
        $this->workflow->authorize($r->user(),'can_view');
        return $this->safe(function()use($r){
            if(!$r->expectsJson()&&!$r->ajax()&&!$r->has('draw')){
                $permissions=[];foreach(['can_create','can_edit','can_verify','can_approve','can_post','can_reverse'] as $ability){$permissions[$ability]=app(PermissionService::class)->can($r->user(),SupplierInvoiceWorkflowService::ROUTE,$ability);}
                return view('procurement.supplier-invoices.index',['permissions'=>$permissions,'suppliers'=>Supplier::orderBy('name')->get(['id','supplier_code','name','is_active','payment_terms_days'])]);
            }
            $d=Validator::make($r->all(),['status'=>['nullable',Rule::in(SupplierInvoice::STATUSES)],'supplier_id'=>['nullable','integer','exists:suppliers,id'],
                'date_from'=>['nullable','date_format:Y-m-d'],'date_to'=>['nullable','date_format:Y-m-d',Rule::when($r->filled('date_from'),'after_or_equal:date_from')],
                'draw'=>['nullable','integer','min:0'],'start'=>['nullable','integer','min:0'],'length'=>['nullable','integer',Rule::in([10,25,50,100])],'search.value'=>['nullable','string','max:100'],'order.0.column'=>['nullable','integer','between:0,9'],'order.0.dir'=>['nullable',Rule::in(['asc','desc'])]])->validate();
            $q=SupplierInvoice::query();$total=$q->count();
            foreach(['status','supplier_id'] as $f){if($r->filled($f))$q->where($f,$d[$f]);}
            if($r->filled('date_from'))$q->whereDate('invoice_date','>=',$d['date_from']);if($r->filled('date_to'))$q->whereDate('invoice_date','<=',$d['date_to']);
            if($term=trim($r->input('search.value',''))){$term='%'.addcslashes($term,'%_\\').'%';$q->where(fn($q)=>$q->where('invoice_no','like',$term)->orWhere('supplier_invoice_no','like',$term)->orWhere('supplier_name','like',$term)->orWhere('po_no','like',$term)->orWhereHas('items',fn($q)=>$q->where('grn_no','like',$term)));}
            $count=(clone $q)->count();$sort=['invoice_no','supplier_invoice_no','supplier_name','po_no','invoice_date','due_date','total','status','status'][(int)$r->input('order.0.column',0)]??'invoice_no';
            $rows=$q->with('items')->orderBy($sort,$r->input('order.0.dir')==='asc'?'asc':'desc')->orderByDesc('id')->offset($d['start']??0)->limit($d['length']??10)->get();
            return response()->json(['draw'=>(int)($d['draw']??0),'recordsTotal'=>$total,'recordsFiltered'=>$count,'data'=>$rows,'outstanding_total'=>(string)SupplierInvoice::where('status','posted')->get()->reduce(fn($total,$invoice)=>$total->plus($invoice->remaining_balance),BigDecimal::zero())->toScale(2),'summary'=>SupplierInvoice::selectRaw('status, COUNT(*) AS count, SUM(total) AS total')->groupBy('status')->get()->keyBy('status')]);
        });
    }
    public function show(Request $r,int $supplierInvoice)
    {
        $this->workflow->authorize($r->user(),'can_view');
        return $this->safe(function()use($supplierInvoice){
            $invoice=SupplierInvoice::with(['items','journal.lines.account','reversalJournal.lines.account'])->findOrFail($supplierInvoice);
            $poLines=\App\Models\PurchaseOrderItem::whereIn('id',$invoice->items->pluck('purchase_order_item_id'))->get()->keyBy('id');
            foreach($invoice->items as $line){
                $poLine=$poLines->get($line->purchase_order_item_id);
                foreach(['discount','tax'] as $field){
                    $line->setAttribute('po_expected_'.$field,$poLine?(string)BigDecimal::of($line->quantity)->multipliedBy($poLine->$field)->dividedBy($poLine->quantity,2,RoundingMode::HALF_UP):null);
                }
            }
            return response()->json(['data'=>$invoice,'supplier_outstanding'=>$this->workflow->outstanding($invoice->supplier_id),'audit'=>AccountingAuditLog::where('record_type',SupplierInvoice::class)->where('record_id',$invoice->id)->orderBy('id')->get(['action','user_id','created_at'])]);
        });
    }
    public function store(Request $r){return $this->save($r);}
    public function update(Request $r,int $supplierInvoice){return $this->save($r,$supplierInvoice);}
    private function save(Request $r,?int $id=null){return $this->safe(fn()=>response()->json(['message'=>'Supplier Invoice saved.','data'=>$this->workflow->save($r->user(),$r->all(),$id)],$id?200:201));}
    public function action(Request $r,int $supplierInvoice,string $action){return $this->safe(fn()=>response()->json(['message'=>'Supplier Invoice updated.','data'=>$this->workflow->decide($r->user(),$supplierInvoice,$action,$r->all())]));}
    public function purchaseOrders(Request $r)
    {
        $this->workflow->authorize($r->user(),'can_view');
        return $this->safe(function()use($r){
            $d=Validator::make($r->all(),['supplier_id'=>['required','integer','exists:suppliers,id'],'q'=>['nullable','string','max:100'],'page'=>['nullable','integer','min:1']])->validate();
            $term='%'.addcslashes($d['q']??'','%_\\').'%';
            $q=PurchaseOrder::where('supplier_id',$d['supplier_id'])->whereIn('status',['approved','partially_received','received'])->where('currency_code','USD')->whereHas('goodsReceipts',fn($q)=>$q->where('status','posted')->whereHas('items',fn($q)=>$q->where('accepted_quantity','>',0)->whereRaw("goods_receipt_items.accepted_quantity > COALESCE((SELECT SUM(sii.quantity) FROM supplier_invoice_items sii INNER JOIN supplier_invoices si ON si.id = sii.supplier_invoice_id WHERE sii.goods_receipt_item_id = goods_receipt_items.id AND si.status IN ('draft','verified','posted')), 0)")))->where(function($search)use($term){$search->where('po_no','like',$term)->orWhere('supplier_name','like',$term)->orWhere('department_name','like',$term)->orWhereHas('items',fn($items)=>$items->where('item_code','like',$term)->orWhere('item_name','like',$term));});
            $page=$q->with('items')->orderByDesc('id')->paginate(20,['*'],'page',$d['page']??1);
            return response()->json(['results'=>$page->map(function($p){$summary=$this->poSummary($p);$names=$p->items->pluck('item_name')->unique()->values();return ['id'=>$p->id,'text'=>$p->po_no.' | '.$p->supplier_name.' | '.$p->department_name.' | '.$p->items->count().' Items | '.$names->implode(', ').' | USD '.$summary['remaining_uninvoiced_value'].' Uninvoiced','po_no'=>$p->po_no,'supplier_name'=>$p->supplier_name,'department_name'=>$p->department_name,'item_count'=>$p->items->count(),'item_names'=>$names,'uninvoiced_amount'=>$summary['remaining_uninvoiced_value'],'payment_terms_days'=>$p->payment_terms_days];}),'pagination'=>['more'=>$page->hasMorePages()]]);
        });
    }
    public function eligibleItems(Request $r,int $purchaseOrder)
    {
        $this->workflow->authorize($r->user(),'can_view');
        return $this->safe(function()use($r,$purchaseOrder){
            $d=Validator::make($r->all(),['supplier_id'=>['required','integer','exists:suppliers,id'],'invoice_id'=>['nullable','integer','exists:supplier_invoices,id']])->validate();
            $po=PurchaseOrder::findOrFail($purchaseOrder);
            if($po->supplier_id!==(int)$d['supplier_id']||!in_array($po->status,['approved','partially_received','received'])||$po->currency_code!=='USD')throw new \DomainException('Select this supplier\'s approved or received USD Purchase Order.');
            $exclude=$d['invoice_id']??null;if($exclude){$invoice=SupplierInvoice::findOrFail($exclude);if($invoice->status!=='draft'||$invoice->purchase_order_id!==$po->id||$invoice->supplier_id!==$po->supplier_id)throw new \DomainException('Only the matching draft allocation can be excluded.');}
            $rows=GoodsReceiptItem::with(['goodsReceipt','purchaseOrderItem'])->where('accepted_quantity','>',0)->whereHas('goodsReceipt',fn($q)=>$q->where('purchase_order_id',$po->id)->where('supplier_id',$po->supplier_id)->where('status','posted'))->orderBy('goods_receipt_id')->orderBy('id')->get();
            $data=$rows->map(function($l)use($exclude){$a=$this->workflow->allocation($l,$exclude);$p=$l->purchaseOrderItem;return ['id'=>$l->id,'item_code'=>$l->item_code,'item_name'=>$l->item_name,'unit'=>$l->unit,'batch_no'=>$l->batch_no,'expiry_date'=>$l->expiry_date?->toDateString(),'grn_no'=>$l->goodsReceipt->grn_no,'accepted_quantity'=>$l->accepted_quantity,'accepted_value'=>$l->accepted_value,'already_invoiced_quantity'=>(string)BigDecimal::of($l->accepted_quantity)->minus($a['available_quantity'])->toScale(3),'available_quantity'=>$a['available_quantity'],'remaining_grni_value'=>$a['remaining_grni_value'],'po_unit_cost'=>$p->unit_purchase_price,'grn_unit_cost'=>$l->actual_unit_cost,'po_discount'=>$p->discount,'po_tax'=>$p->tax,'po_quantity'=>$p->quantity,'receipt_date'=>$l->goodsReceipt->receipt_date->toDateString()];})->filter(fn($l)=>BigDecimal::of($l['available_quantity'])->isGreaterThan(0))->values();
            return response()->json(['data'=>$data,'po'=>$this->poSummary($po,$exclude),'supplier_outstanding'=>$this->workflow->outstanding($po->supplier_id)]);
        });
    }
    private function poSummary(PurchaseOrder $po,?int $exclude=null): array
    {
        $rows=GoodsReceiptItem::with('goodsReceipt')->where('accepted_quantity','>',0)->whereHas('goodsReceipt',fn($q)=>$q->where('purchase_order_id',$po->id)->where('supplier_id',$po->supplier_id)->where('status','posted'))->get();
        $allocations=\App\Models\SupplierInvoiceItem::whereIn('goods_receipt_item_id',$rows->pluck('id'))->whereHas('invoice',fn($q)=>$q->whereIn('status',['draft','verified','posted']))->when($exclude,fn($q)=>$q->where('supplier_invoice_id','!=',$exclude))->get();
        $accepted=BigDecimal::zero();foreach($rows as $row)$accepted=$accepted->plus($row->accepted_value);
        $allocated=BigDecimal::zero();$invoiced=BigDecimal::zero();foreach($allocations as $line){$allocated=$allocated->plus($line->grni_value);$invoiced=$invoiced->plus($line->line_total);}
        $money=fn($v)=>(string)BigDecimal::of($v)->toScale(2,RoundingMode::HALF_UP);
        return ['id'=>$po->id,'po_no'=>$po->po_no,'supplier_name'=>$po->supplier_name,'department_name'=>$po->department_name,'po_date'=>$po->po_date->toDateString(),'payment_terms_days'=>$po->payment_terms_days,'currency_code'=>$po->currency_code,'total_po_amount'=>$money($po->total),'accepted_received_value'=>$money($accepted),'previously_invoiced_value'=>$money($invoiced),'allocated_received_value'=>$money($allocated),'remaining_uninvoiced_value'=>$money(BigDecimal::max(0,$accepted->minus($allocated))),'stores'=>$rows->pluck('goodsReceipt.store_name')->unique()->values(),'grn_references'=>$rows->pluck('goodsReceipt.grn_no')->unique()->values()];
    }
    private function safe(callable $fn)
    {
        try{return $fn();}
        catch(ValidationException $e){return response()->json(['message'=>'Check the invoice details or filters.','errors'=>$e->errors()],422);}
        catch(AuthorizationException $e){return response()->json(['message'=>$e->getMessage()],403);}
        catch(ModelNotFoundException){return response()->json(['message'=>'Record not found.'],404);}
        catch(\DomainException $e){return response()->json(['message'=>$e->getMessage()],422);}
        catch(\Throwable $e){Log::error('Supplier Invoice operation failed',['exception'=>$e,'user_id'=>auth()->id()]);return response()->json(['message'=>'The Supplier Invoice operation could not be completed. Refresh and try again.'],500);}
    }
}
