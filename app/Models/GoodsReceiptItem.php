<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['received_quantity' => 'decimal:3', 'accepted_quantity' => 'decimal:3', 'rejected_quantity' => 'decimal:3', 'ordered_quantity' => 'decimal:3', 'agreed_unit_cost' => 'decimal:4', 'actual_unit_cost' => 'decimal:4', 'accepted_value' => 'decimal:2', 'expiry_date' => 'date', 'track_batch' => 'boolean', 'track_expiry' => 'boolean'];

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    protected static function booted(): void
    {
        $guard = function (self $line) {
            if ($line->goodsReceipt()->value('status') !== 'draft') {
                throw new \DomainException('Verified and posted receipt lines are immutable.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }
}
