<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Item extends Model
{
    protected $fillable = ['item_code', 'name', 'item_category_id', 'item_type', 'unit', 'description', 'purchase_cost', 'selling_price', 'track_batch', 'track_expiry', 'is_stock_item', 'is_active', 'requires_prescription'];

    protected $casts = ['purchase_cost' => 'decimal:4', 'selling_price' => 'decimal:4', 'requires_prescription' => 'boolean', 'track_batch' => 'boolean', 'track_expiry' => 'boolean', 'is_stock_item' => 'boolean', 'is_active' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    public function purchaseRequestItems(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function scopeSelectable($query)
    {
        return $query->where('is_active', true)->whereHas('category', fn ($q) => $q->where('is_active', true));
    }

    protected static function booted(): void
    {
        static::deleting(function (Item $item) {
            if ($item->purchaseRequestItems()->exists()) {
                throw new \DomainException('Referenced items must be deactivated instead of deleted.');
            }
        });
    }
}
