<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SupplierPaymentAllocation extends Model {
 public $timestamps=false;protected $guarded=['id'];protected $casts=['invoice_total'=>'decimal:2','previously_paid'=>'decimal:2','outstanding'=>'decimal:2','amount'=>'decimal:2'];
 public function payment(){return $this->belongsTo(SupplierPayment::class,'supplier_payment_id');}
 public function invoice(){return $this->belongsTo(SupplierInvoice::class,'supplier_invoice_id');}
 protected static function booted(): void {
  $guard=function(self $allocation){
   $ids=array_filter([$allocation->supplier_payment_id,$allocation->getRawOriginal('supplier_payment_id')]);
   if(SupplierPayment::whereIn('id',$ids)->where('status','!=','draft')->exists())throw new \DomainException('Finalized payment allocations cannot be changed.');
  };
  static::creating($guard);static::updating($guard);static::deleting($guard);
 }
}
