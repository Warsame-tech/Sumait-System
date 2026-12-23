<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'decimal:3', 'received_quantity' => 'decimal:3', 'unit_purchase_price' => 'decimal:4', 'proposed_selling_price'=>'decimal:4', 'awarded_unit_purchase_price'=>'decimal:4', 'price_amendment_approved_at'=>'datetime', 'discount' => 'decimal:4', 'tax' => 'decimal:4', 'line_total' => 'decimal:4'];

    public function withoutInternalPricing(): self
    {
        return $this->makeHidden(['proposed_selling_price','awarded_unit_purchase_price','price_amendment_reason','price_amendment_requested_by','price_amendment_approved_by','price_amendment_approved_at']);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotationItem::class, 'supplier_quotation_item_id');
    }

    public function purchaseRequestItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequestItem::class);
    }

    public function item(): BelongsTo { return $this->belongsTo(Item::class); }

    protected static function booted(): void
    {
        $guard = function (self $line) {
            if ($line->purchaseOrder()->value('status') !== 'draft') {
                throw new \DomainException('Finalized Purchase Order lines cannot be edited.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }
}
