<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SupplierPayment extends Model {
 public const STATUSES=['draft','verified','posted','cancelled','reversed'];
 public const METHODS=['account_payment'=>'Account Payment','cash'=>'Cash','bank_transfer'=>'Bank Transfer','cheque'=>'Cheque','mobile_money'=>'Mobile Money'];
 protected $guarded=['id'];
 protected $casts=['payment_date'=>'date','reversal_date'=>'date','total'=>'decimal:2','verified_at'=>'datetime','posted_at'=>'datetime','reversed_at'=>'datetime'];
 public function allocations(){return $this->hasMany(SupplierPaymentAllocation::class)->orderBy('id');}
 public function journal(){return $this->belongsTo(JournalEntry::class,'journal_entry_id');}
 public function reversalJournal(){return $this->belongsTo(JournalEntry::class,'reversal_journal_entry_id');}
 protected static function booted(): void {
  static::updating(function(self $p){$allowed=['status','updated_by','updated_by_name','updated_at','verified_by','verified_by_name','verified_at','posted_by','posted_by_name','posted_at','journal_entry_id','reversed_by','reversed_by_name','reversed_at','reversal_date','reversal_reason','reversal_journal_entry_id','cancelled_by','cancelled_by_name','cancelled_at','cancellation_reason'];if($p->getRawOriginal('status')!=='draft' && $p->isDirty(array_diff(array_keys($p->getAttributes()),$allowed)))throw new \DomainException('Only draft payments may be edited.');if($p->isDirty('payment_no'))throw new \DomainException('Payment numbers are permanent.');});
  static::deleting(fn()=>throw new \DomainException('Cancel or reverse payments to preserve history.'));
 }
}
