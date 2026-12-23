<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierInvoiceItem extends Model
{
    public $timestamps=false;
    protected $guarded=['id'];
    protected $casts=['quantity'=>'decimal:3','unit_invoice_cost'=>'decimal:4','po_unit_cost'=>'decimal:4','grn_unit_cost'=>'decimal:4','discount'=>'decimal:2','tax'=>'decimal:2','line_total'=>'decimal:2','grni_value'=>'decimal:2','variance'=>'decimal:2','requires_resolution'=>'boolean','expiry_date'=>'date'];
    public function invoice(){return $this->belongsTo(SupplierInvoice::class,'supplier_invoice_id');}
    public function receiptItem(){return $this->belongsTo(GoodsReceiptItem::class,'goods_receipt_item_id');}
    protected static function booted(): void
    {
        $guard=function(self $line){if($line->invoice()->value('status')!=='draft'){throw new \DomainException('Finalized supplier invoice lines cannot change.');}};
        static::updating($guard);static::deleting($guard);
    }
}
