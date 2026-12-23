<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierQuotationItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['offered_quantity' => 'decimal:3', 'unit_purchase_price' => 'decimal:4', 'discount' => 'decimal:4', 'tax' => 'decimal:4', 'line_total' => 'decimal:4'];

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id');
    }

    public function rfqItem(): BelongsTo
    {
        return $this->belongsTo(RfqItem::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    protected static function booted(): void
    {
        $check = function (self $line) {
            if ($line->quotation()->where('status', '!=', 'draft')->exists()) {
                throw new \DomainException('Finalized quotation items cannot be changed.');
            }
        };
        static::updating($check);
        static::deleting($check);
    }
}
