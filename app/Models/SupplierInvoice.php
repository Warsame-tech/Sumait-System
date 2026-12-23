<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierInvoice extends Model
{
    public const STATUSES=['draft','verified','posted','cancelled','reversed'];
    protected $guarded=['id'];
    protected $appends=['amount_paid','remaining_balance','payment_status','grn_references'];
    protected $casts=['invoice_date'=>'date','received_date'=>'date','due_date'=>'date','posting_date'=>'date','reversal_date'=>'date','verified_at'=>'datetime','posted_at'=>'datetime','reversed_at'=>'datetime','cancelled_at'=>'datetime','variance_authorized_at'=>'datetime','subtotal'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','total'=>'decimal:2','grni_value'=>'decimal:2','variance'=>'decimal:2'];
    public function items(){return $this->hasMany(SupplierInvoiceItem::class)->orderBy('id');}
    public function supplier(){return $this->belongsTo(Supplier::class);}
    public function purchaseOrder(){return $this->belongsTo(PurchaseOrder::class);}
    public function journal(){return $this->belongsTo(JournalEntry::class,'journal_entry_id');}
    public function reversalJournal(){return $this->belongsTo(JournalEntry::class,'reversal_journal_entry_id');}
    public function paymentAllocations(){return $this->hasMany(SupplierPaymentAllocation::class);}
    public function getAmountPaidAttribute(): string {return app(\App\Services\Procurement\SupplierPaymentWorkflowService::class)->amounts($this)['paid'];}
    public function getRemainingBalanceAttribute(): string {return $this->status==='posted'?app(\App\Services\Procurement\SupplierPaymentWorkflowService::class)->amounts($this)['outstanding']:'0.00';}
    public function getPaymentStatusAttribute(): string {return $this->status!=='posted'?'not_payable':($this->remaining_balance==='0.00'?'paid':($this->amount_paid==='0.00'?'unpaid':'partially_paid'));}
    public function getGrnReferencesAttribute(): array {return $this->relationLoaded('items')?$this->items->pluck('grn_no')->unique()->values()->all():[];}
    protected static function booted(): void
    {
        static::updating(function(self $invoice){
            if($invoice->isDirty(['invoice_no','supplier_invoice_key'])&&$invoice->getRawOriginal('status')!=='draft'){throw new \DomainException('Finalized supplier invoice identity cannot change.');}
            $workflow=['status','verified_by','verified_by_name','verified_at','posted_by','posted_by_name','posted_at','posting_date','payable_account_id','variance_account_id','journal_entry_id','resolution_reason','variance_authorized_by','variance_authorized_at','cancelled_by','cancelled_by_name','cancelled_at','cancellation_reason','reversed_by','reversed_by_name','reversed_at','reversal_reason','reversal_date','reversal_journal_entry_id','updated_by','updated_by_name','updated_at'];
            if($invoice->getRawOriginal('status')!=='draft'&&$invoice->isDirty(array_diff(array_keys($invoice->getAttributes()),$workflow))){throw new \DomainException('Only draft supplier invoice details can be edited.');}
        });
        static::deleting(fn()=>throw new \DomainException('Cancel or reverse supplier invoices to preserve accounting history.'));
    }
}
