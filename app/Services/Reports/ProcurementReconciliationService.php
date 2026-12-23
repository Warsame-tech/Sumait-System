<?php
namespace App\Services\Reports;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
class ProcurementReconciliationService {
 public function __construct(private readonly ProcurementReportService $reports){}
 private function gl(array $ids,array $f,bool $credit=true,?array $sources=null): string {
  if(!$ids)return '0.00';$q=DB::table('journal_entry_lines as l')->join('journal_entries as j','j.id','=','l.journal_entry_id')->join('currencies as c','c.id','=','j.currency_id')->where('j.status','posted')->where('c.code','USD')->whereDate('j.entry_date','<=',$f['date_to'])->whereIn('l.account_id',$ids);if($sources)$q->whereIn('j.source_type',$sources);return $this->reports->money($q->selectRaw('COALESCE(SUM('.($credit?'l.credit-l.debit':'l.debit-l.credit').'),0) as balance')->value('balance'));
 }
 private function row(string $name,$sub,$gl,?string $reason=null,array $ids=[]): array {
  $difference=$gl===null?null:$this->reports->money(BigDecimal::of($sub)->minus($gl));return ['name'=>$name,'subledger_total'=>$this->reports->money($sub),'gl_total'=>$gl,'difference'=>$difference,'status'=>$reason?'Not comparable':(BigDecimal::of($difference)->isZero()?'Matched':'Difference'),'note'=>$reason??'All posted USD transactions through the cutoff, including effective reversals.','accounts'=>DB::table('accounts')->whereIn('id',$ids)->orderBy('account_code')->get(['account_code','account_name'])->toArray()];
 }
 public function generate(array $f): array {
  $scopeNote=(!$f['full_store_scope']||!empty($f['supplier_id'])||!empty($f['store_id']))?'A filtered or restricted subledger cannot be compared with a global GL control account. Clear supplier/store filters and use full reporting access.':null;
  $totals=$this->reports->totals('aging',$this->reports->filtered('aging',array_replace($f,['search'=>[]])));$ap=$totals['outstanding'];
  $grni=$this->reports->totals('grni',$this->reports->filtered('grni',array_replace($f,['search'=>[]])))['outstanding'];
  if($scopeNote)return [$this->row('Accounts Payable',$ap,null,$scopeNote),$this->row('GRNI',$grni,null,$scopeNote),$this->row('Posted Payment Allocations','0.00',null,$scopeNote),$this->row('Inventory Valuation','0.00',null,$scopeNote)];
  $apMap=DB::table('accounting_settings')->where('setting_group','procurement')->where('setting_key','payable_account')->where('service_area','general')->where('is_active',true)->where('is_default',true)->get();
  $apIds=$apMap->pluck('account_id')->merge(DB::table('supplier_invoices')->whereDate('posting_date','<=',$f['date_to'])->where('currency_code','USD')->whereNotNull('payable_account_id')->pluck('payable_account_id'))->unique()->values()->all();
  $grniMap=DB::table('accounting_settings')->where('setting_group','procurement')->where('setting_key','grni_account')->where('service_area','general')->where('is_active',true)->where('is_default',true)->get();
  $grniIds=$grniMap->pluck('account_id')->merge(DB::table('goods_receipts')->where('currency_code','USD')->whereDate('receipt_date','<=',$f['date_to'])->whereNotNull('grni_account_id')->pluck('grni_account_id'))->merge(DB::table('accounts')->where('account_code','210108')->pluck('id'))->unique()->values()->all();
  $rows=[$this->row('Accounts Payable',$ap,$this->gl($apIds,$f),$apMap->count()===1?null:'Configure one active default Supplier Payables mapping. Historical payable accounts are included.', $apIds),$this->row('GRNI',$grni,$this->gl($grniIds,$f),$grniIds?null:'No GRNI account is available.',$grniIds)];
  $payments=DB::table('supplier_payment_allocations as a')->join('supplier_payments as p','p.id','=','a.supplier_payment_id')->whereIn('p.status',['posted','reversed'])->where('p.currency_code','USD')->whereDate('p.payment_date','<=',$f['date_to'])->where(fn($q)=>$q->whereNull('p.reversal_date')->orWhereDate('p.reversal_date','>',$f['date_to']));
  $paid=$this->reports->money((clone $payments)->sum('a.amount'));$sources=['supplier_payment','supplier_payment_reversal'];
  $rows[]=$this->row('Payment Allocations / Payables',$paid,$this->gl($apIds,$f,false,$sources),null,$apIds);
  $funds=DB::table('supplier_payments')->whereIn('status',['posted','reversed'])->where('currency_code','USD')->whereDate('payment_date','<=',$f['date_to'])->pluck('payment_account_id')->unique()->all();
  $rows[]=$this->row('Payment Allocations / Funding Accounts',$paid,$this->gl($funds,$f,true,$sources),null,$funds);
  $inventoryIds=DB::table('accounting_settings')->where('setting_group','store')->where('setting_key','like','STR-%')->where('is_active',true)->pluck('account_id')->merge(DB::table('goods_receipts')->where('currency_code','USD')->whereDate('receipt_date','<=',$f['date_to'])->whereNotNull('inventory_account_id')->pluck('inventory_account_id'));
  $transfers=DB::table('store_transfers')->whereIn('status',['dispatched','received'])->where('currency_code','USD')->whereDate('dispatch_date','<=',$f['date_to']);
  foreach(['source_account_id','destination_account_id','transit_account_id'] as $column)$inventoryIds=$inventoryIds->merge((clone $transfers)->whereNotNull($column)->pluck($column));$inventoryIds=$inventoryIds->filter()->unique()->values()->all();
  $ledger=DB::table('inventory_movements')->where('currency_code','USD')->whereDate('movement_date','<=',$f['date_to']);
  $inventory=BigDecimal::of((string)(clone $ledger)->sum('total_value'))->plus((string)(clone $transfers)->where(fn($q)=>$q->whereNull('receipt_date')->orWhereDate('receipt_date','>',$f['date_to']))->sum('total_value'));
  $unlinked=(clone $ledger)->where('total_value','!=',0)->whereNull('journal_entry_id')->whereNotIn('source_type',['store_transfer'])->exists();
  $rows[]=$this->row('Inventory Valuation (stores + transit)',$this->reports->money($inventory),$inventoryIds?$this->gl($inventoryIds,$f,false):null,$unlinked?'Some valued movements lack journal links; valuation comparison requires review.':(!$inventoryIds?'Inventory accounts are not configured.':null),$inventoryIds);
  return $rows;
 }
}
