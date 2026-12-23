<?php
namespace App\Services\Procurement;
use App\Models\{Account,AccountingAuditLog,AccountingPeriod,AccountingSetting,Menu,Supplier,SupplierInvoice,SupplierPayment,SupplierPaymentAllocation,User};
use App\Services\{PermissionService};
use App\Services\Accounting\JournalWorkflowService;
use Brick\Math\{BigDecimal,RoundingMode};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\Rule;
class SupplierPaymentWorkflowService {
 public const ROUTE='procurement.supplier-payments.index';
 public function authorize(User $user,string $ability): void {if(!app(PermissionService::class)->can($user,self::ROUTE,$ability))throw new AuthorizationException('Supplier Payment permission is required.');}
 private function money($value): string {return (string)BigDecimal::of($value)->toScale(2,RoundingMode::HALF_UP);}
 private function lock(): void {Menu::where('name','Procurement')->lockForUpdate()->firstOrFail();}
 public function amounts(SupplierInvoice $invoice,?int $exclude=null): array {
  return $this->amountsForInvoices(collect([$invoice]),$exclude)[$invoice->id];
 }
 public function amountsForInvoices(\Illuminate\Support\Collection $invoices,?int $exclude=null): array {
  $totals=[];
  foreach($invoices as $invoice)$totals[$invoice->id]=['paid'=>BigDecimal::zero(),'reserved'=>BigDecimal::zero()];
  if($invoices->isNotEmpty()&&Schema::hasTable('supplier_payment_allocations')){
   $rows=DB::table('supplier_payment_allocations as a')->join('supplier_payments as p','p.id','=','a.supplier_payment_id')->whereIn('a.supplier_invoice_id',$invoices->pluck('id'))->whereIn('p.status',['draft','verified','posted'])->select(['a.supplier_invoice_id','a.supplier_payment_id','a.amount','p.status'])->get();
   foreach($rows as $row){$id=$row->supplier_invoice_id;if($row->status==='posted')$totals[$id]['paid']=$totals[$id]['paid']->plus($row->amount);if((int)$row->supplier_payment_id!==$exclude)$totals[$id]['reserved']=$totals[$id]['reserved']->plus($row->amount);}
  }
  $result=[];
  foreach($invoices as $invoice){$t=$totals[$invoice->id];$result[$invoice->id]=['paid'=>$this->money($t['paid']),'outstanding'=>$this->money(BigDecimal::of($invoice->total)->minus($t['paid'])),'available'=>$this->money(BigDecimal::of($invoice->total)->minus($t['reserved']))];}
  return $result;
 }
 public function paymentAccounts(){
  return Account::postable()->where('is_contra',false)->where('normal_balance','debit')->whereHas('accountType',fn($q)=>$q->where('category','asset')->where('is_active',true))->whereIn('id',AccountingSetting::active()->mapping('payments','payment_account')->where('service_area','general')->whereNotNull('account_id')->select('account_id'));
 }
 private function account(int $id): Account {return $this->paymentAccounts()->lockForUpdate()->find($id)??throw new \DomainException('Select an active Cash/Bank account configured in Accounting Settings → Payments → Payment Account.');}
 private function payable(int $id): Account {
  return Account::postable()->where('is_contra',false)->where('normal_balance','credit')->whereHas('accountType',fn($q)=>$q->where('category','liability')->where('is_active',true))->lockForUpdate()->find($id)??throw new \DomainException('The invoice Accounts Payable account is no longer active and postable.');
 }
 private function assertInvoiceJournal(SupplierInvoice $invoice): void {
  $journal=$invoice->journal()->with(['lines','currency'])->lockForUpdate()->first();
  if(!$journal || $journal->status!=='posted' || $journal->source_type!=='supplier_invoice' || (string)$journal->source_id!==(string)$invoice->id || $journal->currency?->code!==$invoice->currency_code || $journal->reversal()->exists())throw new \DomainException('The selected invoice must have its own posted, unreversed Accounts Payable journal.');
  $debit=BigDecimal::zero();$credit=BigDecimal::zero();$payable=BigDecimal::zero();
  foreach($journal->lines as $line){$debit=$debit->plus($line->debit);$credit=$credit->plus($line->credit);if($line->account_id===$invoice->payable_account_id)$payable=$payable->plus($line->credit)->minus($line->debit);}
  if(!$debit->isEqualTo($credit)||!$debit->isEqualTo($journal->total_debit)||!$credit->isEqualTo($journal->total_credit)||!$payable->isEqualTo($invoice->total))throw new \DomainException('The invoice journal does not reconcile with its supplier payable. Review the original invoice posting before payment.');
 }
 public function save(User $user,array $input,?int $id=null): SupplierPayment {
  $this->authorize($user,$id?'can_edit':'can_create');
  $data=Validator::make($input,['supplier_id'=>['required','integer','exists:suppliers,id'],'payment_date'=>['required','date_format:Y-m-d','before_or_equal:today'],'payment_method'=>['sometimes',Rule::in(array_keys(SupplierPayment::METHODS))],'payment_account_id'=>['required','integer','exists:accounts,id'],'payment_reference'=>['required','string','max:150'],'remarks'=>['nullable','string','max:5000'],'allocations'=>['required','array','min:1','max:100'],'allocations.*.supplier_invoice_id'=>['required','integer','distinct','exists:supplier_invoices,id'],'allocations.*.amount'=>['required','numeric','decimal:0,2','gt:0','max:9999999999999999.99']])->validate();
  $data['payment_method']??='account_payment';
  return DB::transaction(function()use($user,$data,$id){
   $this->lock();$supplier=Supplier::where('is_active',true)->lockForUpdate()->findOrFail($data['supplier_id']);$account=$this->account((int)$data['payment_account_id']);
   $p=$id?SupplierPayment::lockForUpdate()->findOrFail($id):new SupplierPayment;
   if($id&&$p->status!=='draft')throw new \DomainException('Only draft payments may be edited.');
   $total=BigDecimal::zero();$allocations=[];$inputs=collect($data['allocations'])->sortBy('supplier_invoice_id');
   foreach($inputs as $line){
    $invoice=SupplierInvoice::lockForUpdate()->findOrFail($line['supplier_invoice_id']);$a=$this->amounts($invoice,$id);$amount=BigDecimal::of($line['amount']);
    if($invoice->supplier_id!==$supplier->id||$invoice->status!=='posted'||$invoice->currency_code!=='USD'||!$invoice->payable_account_id)throw new \DomainException('Select posted USD invoices for the selected supplier.');
    $this->assertInvoiceJournal($invoice);
    if($data['payment_date']<$invoice->posting_date->toDateString())throw new \DomainException('Payment date cannot precede invoice posting.');
    if($amount->isGreaterThan($a['available']))throw new \DomainException('Payment exceeds available invoice balance for '.$invoice->invoice_no.'. Draft and verified payments reserve allocations.');
    $this->payable($invoice->payable_account_id);if($account->id===$invoice->payable_account_id)throw new \DomainException('Cash/Bank and Payables accounts must differ.');
    $allocations[]=['supplier_invoice_id'=>$invoice->id,'invoice_no'=>$invoice->invoice_no,'supplier_invoice_no'=>$invoice->supplier_invoice_no,'payable_account_id'=>$invoice->payable_account_id,'invoice_total'=>$invoice->total,'previously_paid'=>$a['paid'],'outstanding'=>$a['outstanding'],'amount'=>$this->money($amount)];$total=$total->plus($amount);
   }
   if($total->isGreaterThan('9999999999999999.99'))throw new \DomainException('Payment amount exceeds the supported limit.');
   $before=$id?$p->load('allocations')->toArray():null;
   if(!$id){$prefix='SP-'.substr($data['payment_date'],0,4);$last=SupplierPayment::where('payment_no','like',$prefix.'%')->orderByDesc('payment_no')->value('payment_no');$number=$last?(int)substr($last,7)+1:1;if($number>999999)throw new \DomainException('Annual payment number range exhausted.');$p->payment_no=$prefix.sprintf('%06d',$number);$p->created_by=$user->id;$p->created_by_name=$user->name;}
   $p->fill(collect($data)->except('allocations')->all());$p->supplier_name=$supplier->name;$p->account_name=$account->display_name;$p->currency_code='USD';$p->total=$this->money($total);$p->status='draft';$p->updated_by=$user->id;$p->updated_by_name=$user->name;$p->save();
   $p->allocations()->delete();$p->allocations()->createMany($allocations);$this->audit($p,$user,'save',$before);return $p->fresh('allocations');
  },5);
 }
 private function check(SupplierPayment $p): array {
  // Require current payable configuration, but clear each invoice's original liability account.
  app(SupplierInvoiceWorkflowService::class)->mapping('payable_account','liability');
  if(!Supplier::whereKey($p->supplier_id)->where('is_active',true)->exists())throw new \DomainException('Supplier is inactive.');$this->account($p->payment_account_id);
  $lines=$p->allocations()->orderBy('supplier_invoice_id')->lockForUpdate()->get();$total=BigDecimal::zero();$groups=[];
  foreach($lines as $line){$i=SupplierInvoice::lockForUpdate()->findOrFail($line->supplier_invoice_id);$this->assertInvoiceJournal($i);$a=$this->amounts($i,$p->id);if($i->status!=='posted'||$i->supplier_id!==$p->supplier_id||$i->currency_code!==$p->currency_code||$i->payable_account_id!==$line->payable_account_id||$p->payment_date->lt($i->posting_date)||BigDecimal::of($line->amount)->isLessThanOrEqualTo(0)||BigDecimal::of($line->amount)->isGreaterThan($a['available']))throw new \DomainException('Invoice allocation is no longer payable or exceeds its available balance.');$this->payable($line->payable_account_id);$total=$total->plus($line->amount);$groups[$line->payable_account_id]=($groups[$line->payable_account_id]??BigDecimal::zero())->plus($line->amount);}
  if($lines->isEmpty()||!$total->isEqualTo($p->total))throw new \DomainException('Payment allocations do not reconcile.');
  return $groups;
 }
 public function decide(User $user,int $id,string $action,array $input): SupplierPayment {
  $ability=['verify'=>'can_verify','post'=>'can_post','cancel'=>'can_edit','reverse'=>'can_reverse'][$action]??null;if(!$ability)throw new \DomainException('Unsupported payment action.');$this->authorize($user,$ability);
  $data=Validator::make($input,['reason'=>[Rule::requiredIf(in_array($action,['reverse','cancel'])),'nullable','string','max:5000'],'date'=>[Rule::requiredIf($action==='reverse'),'nullable','date_format:Y-m-d','before_or_equal:today']])->validate();
  return DB::transaction(function()use($user,$id,$action,$data){
   $this->lock();$p=SupplierPayment::lockForUpdate()->findOrFail($id);if(($action==='post'&&$p->status==='posted')||($action==='reverse'&&$p->status==='reversed'))return $p->load('allocations');$before=$p->load('allocations')->toArray();
   if(in_array($action,['cancel','reverse'])&&!trim($data['reason']??''))throw new \DomainException('A reason is required.');
   if($action==='cancel'){if(!in_array($p->status,['draft','verified']))throw new \DomainException('Only unposted payments can be cancelled.');$p->status='cancelled';$p->cancellation_reason=$data['reason'];}
   elseif($action==='reverse'){
    if($p->status!=='posted'||$data['date']<$p->payment_date->toDateString())throw new \DomainException('Reverse a posted payment on or after its payment date.');
    $original=$p->journal()->with('accountingPeriod')->lockForUpdate()->firstOrFail();
    if(!AccountingPeriod::whereKey($original->accounting_period_id)->where('status','open')->whereHas('fiscalYear',fn($q)=>$q->where('status','open'))->exists())throw new \DomainException('The original payment period or fiscal year is closed; follow the accounting period controls.');
    $journal=app(JournalWorkflowService::class)->postSupplierPayment($p,$data['date'],[],$user->id,true);$p->status='reversed';$p->reversal_date=$data['date'];$p->reversal_reason=$data['reason'];$p->reversal_journal_entry_id=$journal->id;
   }else{
    if($p->status!==($action==='verify'?'draft':'verified'))throw new \DomainException('Verify a draft before posting.');$groups=$this->check($p);
    if($action==='verify')$p->status='verified';else{$lines=[];foreach($groups as $account=>$amount)$lines[]=['account_id'=>$account,'debit'=>$this->money($amount),'credit'=>'0.00'];$lines[]=['account_id'=>$p->payment_account_id,'debit'=>'0.00','credit'=>$p->total];$journal=app(JournalWorkflowService::class)->postSupplierPayment($p,$p->payment_date->toDateString(),$lines,$user->id);$p->journal_entry_id=$journal->id;$p->status='posted';}
   }
   $stage=['verify'=>'verified','post'=>'posted','cancel'=>'cancelled','reverse'=>'reversed'][$action];$p->{$stage.'_by'}=$user->id;$p->{$stage.'_by_name'}=$user->name;$p->{$stage.'_at'}=now();$p->updated_by=$user->id;$p->updated_by_name=$user->name;$p->save();$this->audit($p,$user,$action,$before);return $p->fresh(['allocations','journal.lines.account','reversalJournal.lines.account']);
  },5);
 }
 private function audit(SupplierPayment $p,User $user,string $action,?array $before): void {AccountingAuditLog::create(['module'=>'procurement','action'=>'supplier_payment_'.$action,'record_type'=>SupplierPayment::class,'record_id'=>$p->id,'user_id'=>$user->id,'before_data'=>$before,'after_data'=>$p->fresh('allocations')->toArray()]);}
}
