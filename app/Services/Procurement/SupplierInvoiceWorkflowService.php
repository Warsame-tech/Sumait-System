<?php

namespace App\Services\Procurement;

use App\Models\{Account,AccountingAuditLog,AccountingSetting,GoodsReceipt,GoodsReceiptItem,JournalEntry,Menu,PurchaseOrder,Supplier,SupplierInvoice,SupplierInvoiceItem,User};
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use Brick\Math\{BigDecimal,RoundingMode};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

class SupplierInvoiceWorkflowService
{
    public const ROUTE='procurement.supplier-invoices.index';
    public function authorize(User $user,string $ability): void
    {
        if(!app(PermissionService::class)->can($user,self::ROUTE,$ability)){throw new AuthorizationException('Supplier Invoice permission is required.');}
    }
    private function money($value): string {return (string)BigDecimal::of($value)->toScale(2,RoundingMode::HALF_UP);}
    private function lock(): void {Menu::where('name','Procurement')->lockForUpdate()->firstOrFail();}

    public function allocation(GoodsReceiptItem $line,?int $exclude=null): array
    {
        $rows=SupplierInvoiceItem::where('goods_receipt_item_id',$line->id)->whereHas('invoice',fn($q)=>$q->whereIn('status',['draft','verified','posted']))->when($exclude,fn($q)=>$q->where('supplier_invoice_id','!=',$exclude))->get();
        $qty=BigDecimal::zero();$value=BigDecimal::zero();
        foreach($rows as $row){$qty=$qty->plus($row->quantity);$value=$value->plus($row->grni_value);}
        return ['available_quantity'=>(string)BigDecimal::max(0,BigDecimal::of($line->accepted_quantity)->minus($qty))->toScale(3),'remaining_grni_value'=>$this->money(BigDecimal::of($line->accepted_value)->minus($value))];
    }

    public function save(User $user,array $input,?int $id=null): SupplierInvoice
    {
        $this->authorize($user,$id?'can_edit':'can_create');
        $data=Validator::make($input,[
            'supplier_id'=>['required','integer','exists:suppliers,id'],'purchase_order_id'=>['required','integer','exists:purchase_orders,id'],
            'supplier_invoice_no'=>['required','string','max:150'],'invoice_date'=>['required','date_format:Y-m-d','before_or_equal:today'],
            'received_date'=>['required','date_format:Y-m-d','after_or_equal:invoice_date','before_or_equal:today'],'due_date'=>['required','date_format:Y-m-d','after_or_equal:invoice_date'],
            'payment_terms_days'=>['required','integer','between:0,3650'],'remarks'=>['nullable','string','max:5000'],
            'items'=>['required','array','min:1','max:100'],'items.*.goods_receipt_item_id'=>['required','integer','distinct','exists:goods_receipt_items,id'],
            'items.*.quantity'=>['required','numeric','gt:0','max:99999999999.999','decimal:0,3'],
            'items.*.unit_invoice_cost'=>['required','numeric','min:0','max:9999999999.9999','decimal:0,4'],
            'items.*.discount'=>['required','numeric','min:0','max:9999999999999999.99','decimal:0,2'],
            'items.*.tax'=>['required','numeric','min:0','max:9999999999999999.99','decimal:0,2'],
            'status'=>['prohibited'],'invoice_no'=>['prohibited'],'amount_paid'=>['prohibited'],'journal_entry_id'=>['prohibited'],
        ])->validate();
        return DB::transaction(function()use($user,$data,$id){
            $this->lock();
            $invoice=$id?SupplierInvoice::lockForUpdate()->findOrFail($id):new SupplierInvoice;
            if($id&&($invoice->status!=='draft'||$invoice->purchase_order_id!==(int)$data['purchase_order_id']||$invoice->supplier_id!==(int)$data['supplier_id'])){throw new \DomainException('Only drafts can be edited; the supplier and source PO cannot change.');}
            if($id&&$invoice->invoice_date->format('Y')!==substr($data['invoice_date'],0,4)){throw new \DomainException('The invoice numbering year cannot change.');}
            $supplier=Supplier::lockForUpdate()->findOrFail($data['supplier_id']);
            $po=PurchaseOrder::lockForUpdate()->findOrFail($data['purchase_order_id']);
            if(!$supplier->is_active||$po->supplier_id!==$supplier->id||!in_array($po->status,['approved','partially_received','received'])){throw new \DomainException('Select an active supplier and its approved, partially received or received PO.');}
            if($po->currency_code!=='USD'){throw new \DomainException('Supplier invoice accounting supports USD only; no exchange rate is assumed.');}
            if($data['invoice_date']<$po->po_date->toDateString()){throw new \DomainException('Invoice date cannot precede the PO.');}
            $number=preg_replace('/\s+/u',' ',trim($data['supplier_invoice_no']));
            if($number===''){throw new \DomainException('Enter the supplier invoice number.');}
            $key=mb_strtolower($number);
            if(SupplierInvoice::where('supplier_id',$supplier->id)->where('supplier_invoice_key',$key)->when($id,fn($q)=>$q->whereKeyNot($id))->exists()){throw new \DomainException('This supplier invoice number already exists, including cancelled or reversed records.');}
            $before=$id?$invoice->load('items')->toArray():null;
            $lines=[];$subtotal=BigDecimal::zero();$discount=BigDecimal::zero();$tax=BigDecimal::zero();$grni=BigDecimal::zero();$total=BigDecimal::zero();
            foreach($data['items'] as $inputLine){
                $source=GoodsReceiptItem::with(['goodsReceipt','purchaseOrderItem'])->lockForUpdate()->findOrFail($inputLine['goods_receipt_item_id']);
                $grn=GoodsReceipt::lockForUpdate()->findOrFail($source->goods_receipt_id);
                $this->matchSource($source,$grn,$po);
                if($data['received_date']<$grn->receipt_date->toDateString()){throw new \DomainException('Invoice received date cannot precede its matched Goods Receipt.');}
                $available=$this->allocation($source,$id);$quantity=BigDecimal::of($inputLine['quantity']);
                if($quantity->isGreaterThan($available['available_quantity'])){throw new \DomainException('Invoice quantity exceeds uninvoiced accepted stock for '.$source->item_code.' / '.$grn->grn_no.'. Draft and verified invoices also reserve quantities.');}
                $base=$quantity->isEqualTo($available['available_quantity'])?BigDecimal::of($available['remaining_grni_value']):$quantity->multipliedBy($source->accepted_value)->dividedBy($source->accepted_quantity,2,RoundingMode::HALF_UP);
                $base=BigDecimal::min($base,BigDecimal::of($available['remaining_grni_value']));
                if($base->isLessThan(0)){throw new \DomainException('Existing GRNI allocations do not reconcile with the receipt.');}
                $gross=BigDecimal::of($inputLine['unit_invoice_cost'])->multipliedBy($quantity)->toScale(2,RoundingMode::HALF_UP);
                $d=BigDecimal::of($inputLine['discount']);$t=BigDecimal::of($inputLine['tax']);
                if($d->isGreaterThan($gross)){throw new \DomainException('Discount cannot exceed the item gross invoice cost.');}
                $net=$gross->minus($d)->plus($t);$variance=$net->minus($base);
                $poLine=$source->purchaseOrderItem;
                // Compare commercial PO components independently of net GRN clearing.
                $expectedDiscount=$quantity->multipliedBy($poLine->discount)->dividedBy($poLine->quantity,2,RoundingMode::HALF_UP);
                $expectedTax=$quantity->multipliedBy($poLine->tax)->dividedBy($poLine->quantity,2,RoundingMode::HALF_UP);
                $requires=!$variance->isZero()||!BigDecimal::of($inputLine['unit_invoice_cost'])->isEqualTo($poLine->unit_purchase_price)||!$d->isEqualTo($expectedDiscount)||!$t->isEqualTo($expectedTax);
                $lines[]=['goods_receipt_item_id'=>$source->id,'purchase_order_item_id'=>$poLine->id,'item_id'=>$source->item_id,'grni_account_id'=>$grn->grni_account_id,'item_code'=>$source->item_code,'item_name'=>$source->item_name,'unit'=>$source->unit,'grn_no'=>$grn->grn_no,'batch_no'=>$source->batch_no,'expiry_date'=>$source->expiry_date?->toDateString(),
                    'quantity'=>(string)$quantity->toScale(3),'unit_invoice_cost'=>$inputLine['unit_invoice_cost'],'po_unit_cost'=>$poLine->unit_purchase_price,'grn_unit_cost'=>$source->actual_unit_cost,'discount'=>$this->money($d),'tax'=>$this->money($t),'line_total'=>$this->money($net),'grni_value'=>$this->money($base),'variance'=>$this->money($variance),'requires_resolution'=>$requires];
                $subtotal=$subtotal->plus($gross);$discount=$discount->plus($d);$tax=$tax->plus($t);$total=$total->plus($net);$grni=$grni->plus($base);
            }
            foreach([$subtotal,$discount,$tax,$total,$grni] as $amount){if($amount->isGreaterThan('9999999999999999.99'))throw new \DomainException('Invoice exceeds supported accounting precision.');}
            $invoice->fill(collect($data)->except('items')->all());$invoice->supplier_invoice_no=$number;$invoice->supplier_invoice_key=$key;
            if(!$id){
                $prefix='SIN-'.substr($data['invoice_date'],0,4);$last=SupplierInvoice::where('invoice_no','like',$prefix.'%')->orderByDesc('invoice_no')->value('invoice_no');
                $next=$last?(int)substr($last,strlen($prefix))+1:1;if($next>999999)throw new \DomainException('Annual supplier invoice numbering exhausted.');
                $invoice->fill(['invoice_no'=>$prefix.sprintf('%06d',$next),'status'=>'draft','supplier_name'=>$supplier->name,'supplier_code'=>$supplier->supplier_code,'supplier_address'=>$supplier->address,'po_no'=>$po->po_no,'currency_code'=>$po->currency_code,'created_by'=>$user->id,'created_by_name'=>$user->name]);
            }
            $invoice->fill(['subtotal'=>$this->money($subtotal),'discount'=>$this->money($discount),'tax'=>$this->money($tax),'total'=>$this->money($total),'grni_value'=>$this->money($grni),'variance'=>$this->money($total->minus($grni)),'updated_by'=>$user->id,'updated_by_name'=>$user->name]);
            $invoice->save();$invoice->items()->delete();$invoice->items()->createMany($lines);
            $this->audit($user,$invoice,'saved',$before);return $invoice->fresh('items');
        },5);
    }

    private function matchSource(GoodsReceiptItem $line,GoodsReceipt $grn,PurchaseOrder $po): void
    {
        if($grn->status!=='posted'||!$grn->posted_at||$grn->supplier_id!==$po->supplier_id||$grn->purchase_order_id!==$po->id||$grn->currency_code!==$po->currency_code||!BigDecimal::of($line->accepted_quantity)->isGreaterThan(0)){throw new \DomainException('Match only accepted items on posted Goods Receipts for the selected supplier and PO.');}
        $poLine=$line->purchaseOrderItem;
        if(!$poLine||$poLine->purchase_order_id!==$po->id||$poLine->item_id!==$line->item_id||BigDecimal::of($poLine->received_quantity)->isGreaterThan($poLine->quantity)){throw new \DomainException('The PO and Goods Receipt item identities or quantities do not match.');}
        if(!BigDecimal::of($line->accepted_quantity)->multipliedBy($line->actual_unit_cost)->toScale(2,RoundingMode::HALF_UP)->isEqualTo($line->accepted_value)){throw new \DomainException('The source receipt acquisition quantity and value do not reconcile.');}
        if(BigDecimal::of($grn->accepted_value)->isGreaterThan(0)){
            $journal=JournalEntry::with('lines')->find($grn->journal_entry_id);
            $credit=BigDecimal::zero();if($journal){foreach($journal->lines as $jline){if((int)$jline->account_id===(int)$grn->grni_account_id){$credit=$credit->plus($jline->credit);}}}
            if(!$journal||$journal->status!=='posted'||$journal->source_type!=='goods_receipt'||(int)$journal->source_id!==$grn->id||!BigDecimal::of($journal->total_credit)->isEqualTo($grn->accepted_value)||!$credit->isEqualTo($grn->accepted_value)){throw new \DomainException('The receipt GRNI posting is missing or inconsistent. Reconcile the original GRN before invoicing.');}
        }
    }

    public function decide(User $user,int $id,string $action,array $input): SupplierInvoice
    {
        $ability=['verify'=>'can_verify','post'=>'can_post','cancel'=>'can_edit','reverse'=>'can_reverse'][$action]??null;if(!$ability)throw new \DomainException('Unsupported invoice action.');$this->authorize($user,$ability);
        $data=Validator::make($input,['reason'=>['nullable','string','max:5000'],'date'=>[Rule::requiredIf(in_array($action,['post','reverse'])),'nullable','date_format:Y-m-d','before_or_equal:today']])->validate();
        return DB::transaction(function()use($user,$id,$action,$data){
            $this->lock();$invoice=SupplierInvoice::lockForUpdate()->findOrFail($id);
            if(($action==='post'&&$invoice->status==='posted')||($action==='reverse'&&$invoice->status==='reversed'))return $invoice;
            $before=$invoice->toArray();$reason=trim($data['reason']??'');
            if($action==='cancel'){
                if(!in_array($invoice->status,['draft','verified'])||$reason==='')throw new \DomainException('Only unposted invoices may be cancelled, with a reason.');
                $invoice->fill(['status'=>'cancelled','cancelled_by'=>$user->id,'cancelled_by_name'=>$user->name,'cancelled_at'=>now(),'cancellation_reason'=>$reason]);
            }elseif($action==='reverse'){
                if($invoice->status!=='posted'||$reason===''||$data['date']<$invoice->posting_date->toDateString())throw new \DomainException('A posted invoice, reason, and reversal date on or after posting are required.');
                if($invoice->amount_paid!=='0.00')throw new \DomainException('Resolve supplier payments before reversing this invoice.');
                if(\Illuminate\Support\Facades\Schema::hasTable('supplier_payment_allocations') && \App\Models\SupplierPaymentAllocation::where('supplier_invoice_id',$invoice->id)->whereHas('payment',fn($q)=>$q->whereIn('status',['draft','verified']))->exists())throw new \DomainException('Cancel reserved supplier payments before reversing this invoice.');
                $journal=app(JournalWorkflowService::class)->postSupplierInvoice($invoice,$data['date'],[],$user->id,true);
                $invoice->fill(['status'=>'reversed','reversed_by'=>$user->id,'reversed_by_name'=>$user->name,'reversed_at'=>now(),'reversal_date'=>$data['date'],'reversal_reason'=>$reason,'reversal_journal_entry_id'=>$journal?->id]);
            }else{
                if($invoice->status!==($action==='verify'?'draft':'verified'))throw new \DomainException('Verify a draft before posting; finalized invoices cannot be edited.');
                $this->check($invoice);
                $needs=$invoice->items->contains(fn($l)=>$l->requires_resolution);
                if($action==='verify'){
                    if($needs){$this->authorize($user,'can_approve');if($reason==='')throw new \DomainException('Document an authorized resolution for PO/GRN price, discount, or tax differences.');}
                    // Confirm a configured treatment before authorizing a financial variance.
                    if($invoice->variance!=='0.00')$this->mapping('purchase_price_variance_account','expense');
                    $invoice->fill(['status'=>'verified','verified_by'=>$user->id,'verified_by_name'=>$user->name,'verified_at'=>now(),'resolution_reason'=>$reason?:null,'variance_authorized_by'=>$needs?$user->id:null,'variance_authorized_at'=>$needs?now():null]);
                }else{
                    if($needs&&(!$invoice->variance_authorized_by||!trim($invoice->resolution_reason??'')))throw new \DomainException('Variance resolution is missing.');
                    $date=$data['date'];if($date<$invoice->received_date->toDateString()||$date<$invoice->invoice_date->toDateString())throw new \DomainException('Posting date cannot precede invoice or received date.');
                    $payable=$this->mapping('payable_account','liability');$invoice->payable_account_id=$payable->id;
                    $lines=[];$groups=[];foreach($invoice->items as $line){$groups[$line->grni_account_id]=($groups[$line->grni_account_id]??BigDecimal::zero())->plus($line->grni_value);}
                    foreach($groups as $account=>$amount){
                        if($amount->isZero())continue;
                        $this->account((int)$account,'liability');if((int)$account===$payable->id)throw new \DomainException('Trade Payables and GRNI must use different accounts.');
                        $lines[]=['account_id'=>(int)$account,'debit'=>$this->money($amount),'credit'=>'0.00'];
                    }
                    if($invoice->variance!=='0.00'){
                        $variance=$this->mapping('purchase_price_variance_account','expense');$invoice->variance_account_id=$variance->id;$diff=BigDecimal::of($invoice->variance);
                        $lines[]=['account_id'=>$variance->id,'debit'=>$diff->isGreaterThan(0)?$this->money($diff):'0.00','credit'=>$diff->isLessThan(0)?$this->money($diff->negated()):'0.00'];
                    }
                    $lines[]=['account_id'=>$payable->id,'debit'=>'0.00','credit'=>$invoice->total];
                    $journal=app(JournalWorkflowService::class)->postSupplierInvoice($invoice,$date,$lines,$user->id);
                    $invoice->fill(['status'=>'posted','posted_by'=>$user->id,'posted_by_name'=>$user->name,'posted_at'=>now(),'posting_date'=>$date,'journal_entry_id'=>$journal?->id]);
                }
            }
            $invoice->updated_by=$user->id;$invoice->updated_by_name=$user->name;$invoice->save();$this->audit($user,$invoice,$action,$before);return $invoice->fresh('items');
        },5);
    }

    private function check(SupplierInvoice $invoice): void
    {
        $po=PurchaseOrder::lockForUpdate()->findOrFail($invoice->purchase_order_id);
        if(!in_array($po->status,['approved','partially_received','received'])||$po->supplier_id!==$invoice->supplier_id)throw new \DomainException('The source PO is no longer eligible.');
        if(!Supplier::whereKey($invoice->supplier_id)->where('is_active',true)->exists())throw new \DomainException('The supplier is inactive.');
        $lines=$invoice->items()->with('receiptItem.purchaseOrderItem')->lockForUpdate()->get();if($lines->isEmpty())throw new \DomainException('Invoice items are required.');
        $net=BigDecimal::zero();$base=BigDecimal::zero();$gross=BigDecimal::zero();$discount=BigDecimal::zero();$tax=BigDecimal::zero();
        foreach($lines as $line){
            $receipt=$line->receiptItem;$grn=GoodsReceipt::lockForUpdate()->findOrFail($receipt->goods_receipt_id);$this->matchSource($receipt,$grn,$po);
            $a=$this->allocation($receipt,$invoice->id);
            if(BigDecimal::of($line->quantity)->isGreaterThan($a['available_quantity'])||BigDecimal::of($line->grni_value)->isGreaterThan($a['remaining_grni_value']))throw new \DomainException('The receipt has already been invoiced or its remaining GRNI allocation changed.');
            if($line->grni_account_id!==$grn->grni_account_id||$line->item_id!==$receipt->item_id||$line->purchase_order_item_id!==$receipt->purchase_order_item_id)throw new \DomainException('The matched receipt identity changed.');
            if(!BigDecimal::of($line->quantity)->multipliedBy($line->unit_invoice_cost)->toScale(2,RoundingMode::HALF_UP)->minus($line->discount)->plus($line->tax)->isEqualTo($line->line_total))throw new \DomainException('Invoice line totals do not reconcile.');
            $net=$net->plus($line->line_total);$base=$base->plus($line->grni_value);
            $gross=$gross->plus(BigDecimal::of($line->quantity)->multipliedBy($line->unit_invoice_cost)->toScale(2,RoundingMode::HALF_UP));$discount=$discount->plus($line->discount);$tax=$tax->plus($line->tax);
        }
        if(!$net->isEqualTo($invoice->total)||!$base->isEqualTo($invoice->grni_value)||!$net->minus($base)->isEqualTo($invoice->variance)||!$gross->isEqualTo($invoice->subtotal)||!$discount->isEqualTo($invoice->discount)||!$tax->isEqualTo($invoice->tax))throw new \DomainException('Invoice header and matched line values do not reconcile.');
        $invoice->setRelation('items',$lines);
    }

    private function account(int $id,string $category): Account
    {
        $account=Account::postable()->where('is_contra',false)->where('normal_balance',$category==='liability'?'credit':'debit')->whereHas('accountType',fn($q)=>$q->where('category',$category)->where('is_active',true))->find($id);
        if(!$account)throw new \DomainException('Configure an active, postable '.$category.' account for supplier invoice posting.');return $account;
    }
    public function mapping(string $key,string $category): Account
    {
        $rows=AccountingSetting::mapping('procurement',$key)->where('service_area','general')->active()->lockForUpdate()->get();
        if($rows->count()!==1||!$rows[0]->is_default)throw new \DomainException('Configure exactly one active default '.($key==='payable_account'?'Supplier Payables':'Purchase Price Variance — expense treatment').' mapping in Accounting Settings.');
        return $this->account($rows[0]->account_id,$category);
    }
    public function outstanding(int $supplier): string {$total=BigDecimal::zero();foreach(SupplierInvoice::where('supplier_id',$supplier)->where('status','posted')->get() as $invoice)$total=$total->plus($invoice->remaining_balance);return $this->money($total);}
    private function audit(User $user,SupplierInvoice $invoice,string $action,?array $before): void
    {
        AccountingAuditLog::create(['module'=>'procurement','action'=>'supplier_invoice_'.$action,'record_type'=>SupplierInvoice::class,'record_id'=>$invoice->id,'user_id'=>$user->id,'before_data'=>$before,'after_data'=>$invoice->fresh('items')->toArray()]);
    }
}
