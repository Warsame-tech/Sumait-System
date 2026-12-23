<?php
namespace App\Services\Reports;
use App\Models\{Store,User};
use Brick\Math\{BigDecimal,RoundingMode};
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
class ProcurementReportService {
 public const REPORTS=[
  'purchases'=>['title'=>'Purchase Report','columns'=>['date'=>'PO Date','reference'=>'Purchase Order','supplier'=>'Supplier','department'=>'Department','item_code'=>'Item Code','item_name'=>'Item','unit'=>'Unit','quantity'=>'Quantity','unit_cost'=>'Purchase Cost','discount'=>'Discount','tax'=>'Tax','amount'=>'Purchase Value','status'=>'PO Status'],'money'=>['unit_cost','discount','tax','amount'],'totals'=>['discount','tax','amount']],
  'statement'=>['title'=>'Supplier Statement','columns'=>['date'=>'Posting Date','supplier'=>'Supplier','type'=>'Transaction','reference'=>'Reference','related'=>'Related Document','debit'=>'Debit / Reduces Payable','credit'=>'Credit / Increases Payable','balance'=>'Supplier Running Balance','status'=>'Status at Cutoff'],'money'=>['debit','credit','balance'],'totals'=>['debit','credit']],
  'aging'=>['title'=>'Accounts Payable Aging','columns'=>['supplier'=>'Supplier','reference'=>'Invoice','related'=>'Supplier Invoice','date'=>'Posting Date','due_date'=>'Due Date','amount'=>'Invoice Total','paid'=>'Posted Payments','outstanding'=>'Outstanding','current'=>'Current','days_1_30'=>'1–30 Days','days_31_60'=>'31–60 Days','days_61_90'=>'61–90 Days','days_over_90'=>'Over 90 Days'],'money'=>['amount','paid','outstanding','current','days_1_30','days_31_60','days_61_90','days_over_90'],'totals'=>['amount','paid','outstanding','current','days_1_30','days_31_60','days_61_90','days_over_90']],
  'grni'=>['title'=>'GRNI Reconciliation','columns'=>['date'=>'Receipt Date','reference'=>'Goods Receipt','related'=>'Purchase Order','supplier'=>'Supplier','store'=>'Store','item_code'=>'Item Code','item_name'=>'Item / Batch','quantity'=>'Accepted Qty','received_value'=>'Received Value','invoiced_value'=>'Matched Invoice Accrual','outstanding'=>'Remaining GRNI'],'money'=>['received_value','invoiced_value','outstanding'],'totals'=>['received_value','invoiced_value','outstanding']],
  'payments'=>['title'=>'Supplier Payment Report','columns'=>['date'=>'Payment Date','reference'=>'Payment','supplier'=>'Supplier','method'=>'Payment Type','account'=>'Funding Account','transaction_reference'=>'Transaction Reference','status'=>'Status at Cutoff','invoice_count'=>'Invoice Count','amount'=>'Original Payment','reversal_date'=>'Reversal Date','reversed_amount'=>'Reversed by Cutoff','net_paid'=>'Effective Payment'],'money'=>['amount','reversed_amount','net_paid'],'totals'=>['amount','reversed_amount','net_paid']],
  'summary'=>['title'=>'Procurement Summary','columns'=>['date'=>'PR Date','reference'=>'Purchase Request','department'=>'Department','status'=>'Current PR Status','approval'=>'Approval by Cutoff','rfq_count'=>'RFQs','quotation_count'=>'Quotations','po_count'=>'POs','grn_count'=>'Posted GRNs','invoice_count'=>'Posted Invoices','payment_count'=>'Posted Payments','po_amount'=>'PO Value','received_value'=>'Accepted Receipts','invoiced_value'=>'Invoices','paid'=>'Payments','outstanding'=>'Payable'],'money'=>['po_amount','received_value','invoiced_value','paid','outstanding'],'totals'=>['po_amount','received_value','invoiced_value','paid','outstanding']],
 ];
 public function money($v,int $scale=2): string {return (string)BigDecimal::of((string)($v??0))->toScale($scale,RoundingMode::HALF_UP);}
 public function storeIds(User $user): array {
  $q=Store::query();if($user->group?->name!=='Super Administrator'){$e=$user->employee;if(!$e||$e->employment_status!=='active')return []; $q->where(fn($q)=>$q->where('responsible_employee_id',$e->id)->when($e->department_id,fn($q)=>$q->orWhere('department_id',$e->department_id)));}
  return $q->pluck('id')->map(fn($id)=>(int)$id)->all();
 }
 private function financial(Builder $q,string $alias,array $f,string $date='posting_date'): Builder {
  return $q->whereIn($alias.'.status',['posted','reversed'])->where($alias.'.currency_code','USD')->whereDate($alias.'.'.$date,'<=',$f['date_to'])->where(fn($q)=>$q->whereNull($alias.'.reversal_date')->orWhereDate($alias.'.reversal_date','>',$f['date_to']));
 }
 private function invoiceScope(Builder $q,string $alias,array $f): Builder {
  if(!empty($f['supplier_id']))$q->where($alias.'.supplier_id',$f['supplier_id']);
  // A mixed-store invoice is visible only when every linked receipt is authorized.
  $q->whereExists(fn($g)=>$g->selectRaw('1')->from('goods_receipts as scope_g')->whereColumn('scope_g.purchase_order_id',$alias.'.purchase_order_id')->whereIn('scope_g.store_id',$f['allowed_stores']));
  $q->whereNotExists(fn($g)=>$g->selectRaw('1')->from('goods_receipts as hidden_g')->whereColumn('hidden_g.purchase_order_id',$alias.'.purchase_order_id')->whereNotIn('hidden_g.store_id',$f['allowed_stores']));
  return $q;
 }
 private function paymentScope(Builder $q,string $alias,array $f): Builder {
  if(!empty($f['supplier_id']))$q->where($alias.'.supplier_id',$f['supplier_id']);
  $q->whereNotExists(fn($a)=>$a->selectRaw('1')->from('supplier_payment_allocations as scope_a')->join('supplier_invoices as scope_i','scope_i.id','=','scope_a.supplier_invoice_id')->join('goods_receipts as scope_r','scope_r.purchase_order_id','=','scope_i.purchase_order_id')->whereColumn('scope_a.supplier_payment_id',$alias.'.id')->whereNotIn('scope_r.store_id',$f['allowed_stores']));
  return $q;
 }
 private function scopedPO(Builder $q,array $f): Builder {
  if(!empty($f['supplier_id']))$q->where('p.supplier_id',$f['supplier_id']);
  // The requisition department also controls access before a PO has receipts.
  if(!$f['full_store_scope'])$q->whereIn('p.department_id',Store::whereIn('id',$f['allowed_stores'])->whereNotNull('department_id')->pluck('department_id'));
  if(!empty($f['store_id']))$q->whereExists(fn($s)=>$s->selectRaw('1')->from('goods_receipts as pg')->whereColumn('pg.purchase_order_id','p.id')->where('pg.store_id',$f['store_id']));
  return $q;
 }
 private function paymentsByInvoice(array $f): Builder {
  return $this->financial(DB::table('supplier_payment_allocations as a')->join('supplier_payments as p','p.id','=','a.supplier_payment_id'),'p',$f,'payment_date')->select('a.supplier_invoice_id')->selectRaw('SUM(a.amount) as paid')->groupBy('a.supplier_invoice_id');
 }
 private function ageBase(array $f): Builder {
  return $this->invoiceScope($this->financial(DB::table('supplier_invoices as i'),'i',$f),'i',$f)->leftJoinSub($this->paymentsByInvoice($f),'payments','payments.supplier_invoice_id','=','i.id')->select(['i.id','i.supplier_id','i.supplier_name as supplier','i.invoice_no as reference','i.supplier_invoice_no as related','i.posting_date as date','i.due_date'])->selectRaw('i.total as amount, COALESCE(payments.paid,0) as paid, (i.total-COALESCE(payments.paid,0)) as outstanding');
 }
 public function query(string $report,array $f): Builder {
  if($report==='purchases'){
   $q=$this->scopedPO(DB::table('purchase_order_items as l')->join('purchase_orders as p','p.id','=','l.purchase_order_id'),$f)->where('p.currency_code','USD')->whereBetween('p.po_date',[$f['date_from'],$f['date_to']]);
   if(!empty($f['status']))$q->where('p.status',$f['status']);else $q->whereIn('p.status',['approved','partially_received','received']);
   return $q->select(['l.id','p.po_date as date','p.po_no as reference','p.supplier_name as supplier','p.department_name as department','l.item_code','l.item_name','l.unit','l.quantity','l.unit_purchase_price as unit_cost','l.discount','l.tax','l.line_total as amount','p.status']);
  }
  if($report==='aging'){
   $date=CarbonImmutable::parse($f['date_to']);$q=DB::query()->fromSub($this->ageBase($f),'a')->where('outstanding','!=',0)->select('a.*');
   $q->selectRaw('CASE WHEN due_date >= ? THEN outstanding ELSE 0 END as current',[$f['date_to']]);
   $q->selectRaw('CASE WHEN due_date < ? AND due_date >= ? THEN outstanding ELSE 0 END as days_1_30',[$f['date_to'],$date->subDays(30)->toDateString()]);
   $q->selectRaw('CASE WHEN due_date < ? AND due_date >= ? THEN outstanding ELSE 0 END as days_31_60',[$date->subDays(30)->toDateString(),$date->subDays(60)->toDateString()]);
   $q->selectRaw('CASE WHEN due_date < ? AND due_date >= ? THEN outstanding ELSE 0 END as days_61_90',[$date->subDays(60)->toDateString(),$date->subDays(90)->toDateString()]);
   return $q->selectRaw('CASE WHEN due_date < ? THEN outstanding ELSE 0 END as days_over_90',[$date->subDays(90)->toDateString()]);
  }
  if($report==='grni'){
   $matched=$this->financial(DB::table('supplier_invoice_items as x')->join('supplier_invoices as i','i.id','=','x.supplier_invoice_id'),'i',$f)->select('x.goods_receipt_item_id')->selectRaw('SUM(x.grni_value) as matched')->groupBy('x.goods_receipt_item_id');
   $q=$this->financial(DB::table('goods_receipt_items as l')->join('goods_receipts as g','g.id','=','l.goods_receipt_id'),'g',$f,'receipt_date')->whereIn('g.store_id',$f['allowed_stores'])->leftJoinSub($matched,'m','m.goods_receipt_item_id','=','l.id');
   if(!empty($f['supplier_id']))$q->where('g.supplier_id',$f['supplier_id']);if(!empty($f['store_id']))$q->where('g.store_id',$f['store_id']);
   return $q->where('l.accepted_quantity','>',0)->select(['l.id','g.receipt_date as date','g.grn_no as reference','g.po_no as related','g.supplier_name as supplier','g.store_name as store','l.item_code','l.item_name','l.batch_no','l.accepted_quantity as quantity','l.accepted_value as received_value'])->selectRaw('COALESCE(m.matched,0) as invoiced_value, (l.accepted_value-COALESCE(m.matched,0)) as outstanding');
  }
  if($report==='payments'){
   $count=DB::table('supplier_payment_allocations')->select('supplier_payment_id')->selectRaw('COUNT(*) as invoice_count')->groupBy('supplier_payment_id');
   $q=$this->paymentScope(DB::table('supplier_payments as p'),'p',$f)->leftJoinSub($count,'a','a.supplier_payment_id','=','p.id')->where('p.currency_code','USD')->whereBetween('p.payment_date',[$f['date_from'],$f['date_to']]);
   if(empty($f['status'])||in_array($f['status'],['posted','reversed']))$q->whereIn('p.status',['posted','reversed']);else $q->where('p.status',$f['status']);
   $q=$q->select(['p.id','p.payment_date as date','p.payment_no as reference','p.supplier_name as supplier','p.payment_method as method','p.account_name as account','p.payment_reference as transaction_reference','p.total as amount','a.invoice_count'])->selectRaw("CASE WHEN p.status='reversed' AND p.reversal_date > ? THEN 'posted' ELSE p.status END as status",[$f['date_to']])->selectRaw('CASE WHEN p.reversal_date <= ? THEN p.reversal_date ELSE NULL END as reversal_date',[$f['date_to']])->selectRaw("CASE WHEN p.status='reversed' AND p.reversal_date <= ? THEN p.total ELSE 0 END as reversed_amount",[$f['date_to']])->selectRaw("CASE WHEN p.status='posted' OR (p.status='reversed' AND p.reversal_date > ?) THEN p.total ELSE 0 END as net_paid",[$f['date_to']]);
   $result=DB::query()->fromSub($q,'payment_report')->select('payment_report.*');if(!empty($f['status']))$result->where('status',$f['status']);return $result;
  }
  if($report==='statement')return $this->statement($f);
  return $this->summary($f);
 }
 private function statement(array $f): Builder {
  $events=[];
  foreach([false,true] as $reverse){
   $i=$this->invoiceScope(DB::table('supplier_invoices as i'),'i',$f)->whereIn('i.status',['posted','reversed'])->where('i.currency_code','USD')->whereNotNull('i.posting_date');
   if($reverse)$i->where('i.status','reversed')->whereNotNull('i.reversal_date');
   $events[]=$i->selectRaw("i.id as source_id, i.supplier_id, i.supplier_name as supplier, ".($reverse?'i.reversal_date':'i.posting_date')." as date, i.invoice_no as reference, i.supplier_invoice_no as related, '".($reverse?'Invoice Reversal':'Invoice')."' as type, ".($reverse?'i.total':'0')." as debit, ".($reverse?'0':'i.total')." as credit, ".($reverse?'2':'1')." as event_order, CASE WHEN i.reversal_date IS NOT NULL AND i.reversal_date <= ? THEN 'reversed' ELSE 'posted' END as status",[$f['date_to']]);
   $p=$this->paymentScope(DB::table('supplier_payments as p'),'p',$f)->whereIn('p.status',['posted','reversed']);if($reverse)$p->where('p.status','reversed')->whereNotNull('p.reversal_date');
   $events[]=$p->where('p.currency_code','USD')->selectRaw("p.id as source_id, p.supplier_id, p.supplier_name as supplier, ".($reverse?'p.reversal_date':'p.payment_date')." as date, p.payment_no as reference, p.payment_reference as related, '".($reverse?'Payment Reversal':'Payment')."' as type, ".($reverse?'0':'p.total')." as debit, ".($reverse?'p.total':'0')." as credit, ".($reverse?'4':'3')." as event_order, CASE WHEN p.reversal_date IS NOT NULL AND p.reversal_date <= ? THEN 'reversed' ELSE 'posted' END as status",[$f['date_to']]);
  }
  $union=array_shift($events);foreach($events as $event)$union->unionAll($event);
  $running=DB::query()->fromSub($union,'e')->whereDate('date','<=',$f['date_to'])->select('e.*')->selectRaw('SUM(credit-debit) OVER (PARTITION BY supplier_id ORDER BY date, event_order, source_id ROWS UNBOUNDED PRECEDING) as balance');
  $q=DB::query()->fromSub($running,'s')->whereDate('date','>=',$f['date_from'])->select('s.*');if(!empty($f['status']))$q->where('status',$f['status']);return $q;
 }
 private function summary(array $f): Builder {
  $rfq=DB::table('rfqs')->whereDate('rfq_date','<=',$f['date_to'])->select('purchase_request_id')->selectRaw('COUNT(*) as rfq_count')->groupBy('purchase_request_id');
  $quotes=DB::table('supplier_quotations as q')->join('rfqs as r','r.id','=','q.rfq_id')->where('q.currency_code','USD')->whereDate('q.quotation_date','<=',$f['date_to']);if(!empty($f['supplier_id']))$quotes->where('q.supplier_id',$f['supplier_id']);$quotes->select('r.purchase_request_id')->selectRaw('COUNT(*) as quotation_count')->groupBy('r.purchase_request_id');
  $po=$this->scopedPO(DB::table('purchase_orders as p'),$f)->where('p.currency_code','USD')->whereDate('p.po_date','<=',$f['date_to'])->whereIn('p.status',['approved','partially_received','received'])->select('p.purchase_request_id')->selectRaw('COUNT(*) as po_count, SUM(p.total) as po_amount')->groupBy('p.purchase_request_id');
  $grn=$this->financial(DB::table('goods_receipts as g')->join('purchase_orders as p','p.id','=','g.purchase_order_id'),'g',$f,'receipt_date')->whereIn('g.store_id',$f['allowed_stores']);if(!empty($f['supplier_id']))$grn->where('g.supplier_id',$f['supplier_id']);if(!empty($f['store_id']))$grn->where('g.store_id',$f['store_id']);$grn->select('p.purchase_request_id')->selectRaw('COUNT(*) as grn_count, SUM(g.accepted_value) as received_value')->groupBy('p.purchase_request_id');
  $invoice=$this->invoiceScope($this->financial(DB::table('supplier_invoices as i')->join('purchase_orders as p','p.id','=','i.purchase_order_id'),'i',$f),'i',$f)->select('p.purchase_request_id')->selectRaw('COUNT(*) as invoice_count, SUM(i.total) as invoiced_value')->groupBy('p.purchase_request_id');
  $payments=$this->financial(DB::table('supplier_payment_allocations as a')->join('supplier_payments as pay','pay.id','=','a.supplier_payment_id')->join('supplier_invoices as i','i.id','=','a.supplier_invoice_id')->join('purchase_orders as p','p.id','=','i.purchase_order_id'),'pay',$f,'payment_date');$this->invoiceScope($payments,'i',$f);$payments->select('p.purchase_request_id')->selectRaw('COUNT(DISTINCT pay.id) as payment_count, SUM(a.amount) as paid')->groupBy('p.purchase_request_id');
  $q=DB::table('purchase_requests as r')->leftJoin('departments as d','d.id','=','r.department_id')->leftJoinSub($rfq,'rf','rf.purchase_request_id','=','r.id')->leftJoinSub($quotes,'qu','qu.purchase_request_id','=','r.id')->leftJoinSub($po,'po','po.purchase_request_id','=','r.id')->leftJoinSub($grn,'gr','gr.purchase_request_id','=','r.id')->leftJoinSub($invoice,'iv','iv.purchase_request_id','=','r.id')->leftJoinSub($payments,'pa','pa.purchase_request_id','=','r.id')->whereBetween('r.request_date',[$f['date_from'],$f['date_to']]);
  if(!$f['full_store_scope'])$q->whereIn('r.department_id',Store::whereIn('id',$f['allowed_stores'])->whereNotNull('department_id')->pluck('department_id'));
  if(!empty($f['supplier_id'])||!empty($f['store_id']))$q->whereNotNull('po.purchase_request_id');if(!empty($f['status']))$q->where('r.status',$f['status']);
  return $q->select(['r.id','r.request_date as date','r.request_no as reference','d.name as department','r.status'])->selectRaw("CASE WHEN r.approved_at IS NOT NULL AND r.approved_at <= ? THEN 'Approved' ELSE 'Not approved by cutoff' END as approval",[$f['date_to'].' 23:59:59'])->selectRaw('COALESCE(rf.rfq_count,0) as rfq_count, COALESCE(qu.quotation_count,0) as quotation_count, COALESCE(po.po_count,0) as po_count, COALESCE(gr.grn_count,0) as grn_count, COALESCE(iv.invoice_count,0) as invoice_count, COALESCE(pa.payment_count,0) as payment_count, COALESCE(po.po_amount,0) as po_amount, COALESCE(gr.received_value,0) as received_value, COALESCE(iv.invoiced_value,0) as invoiced_value, COALESCE(pa.paid,0) as paid, (COALESCE(iv.invoiced_value,0)-COALESCE(pa.paid,0)) as outstanding');
 }
 public function filtered(string $report,array $f): Builder {
  $q=DB::query()->fromSub($this->query($report,$f),'report');$term=trim($f['search']['value']??'');if($term!==''){$like='%'.addcslashes($term,'%_\\').'%';$keys=array_keys(self::REPORTS[$report]['columns']);$q->where(function($q)use($keys,$like){foreach($keys as $key)$q->orWhere($key,'like',$like);});}return $q;
 }
 public function totals(string $report,Builder $q): array {
  $fields=self::REPORTS[$report]['totals'];$select=implode(', ',array_map(fn($field)=>'COALESCE(SUM('.$field.'),0) as '.$field,$fields));$row=(clone $q)->reorder()->selectRaw($select)->first();$result=[];foreach($fields as $field)$result[$field]=$this->money($row->$field??0);return $result;
 }
 public function formatRows(string $report,iterable $rows): array {
  return collect($rows)->map(function($row)use($report){$row=(array)$row;foreach(self::REPORTS[$report]['money'] as $field)$row[$field]=$this->money($row[$field]??0,$field==='unit_cost'?4:2);if(isset($row['quantity']))$row['quantity']=$this->money($row['quantity'],3);if($report==='grni'&&!empty($row['batch_no']))$row['item_name'].=' / '.$row['batch_no'];if(isset($row['method']))$row['method']=\App\Models\SupplierPayment::METHODS[$row['method']]??ucwords(str_replace('_',' ',$row['method']));return $row;})->all();
 }
}
