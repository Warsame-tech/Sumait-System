<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequestItem extends Model
{
    protected $table = 'purchase_request_items';

    protected $fillable = [
        'purchase_request_id',
        'item_id',
        'quantity',
        'approved_quantity',
        'estimated_unit_cost',
        'remarks',
        'approval_remarks',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'approved_quantity' => 'decimal:3',
            'estimated_unit_cost' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (PurchaseRequestItem $line) {
            if ($line->isDirty($line->getFillable()) && PurchaseRequest::whereIn('id', array_filter([$line->getRawOriginal('purchase_request_id'), $line->purchase_request_id]))
                ->whereIn('status', ['approved', 'partially_approved', 'rejected', 'cancelled'])->exists()) {
                throw new \DomainException('Finalized purchase request lines cannot be modified.');
            }
        });
        static::deleting(function (PurchaseRequestItem $line) {
            if ($line->purchaseRequest()->where('status', '!=', 'draft')->exists()) {
                throw new \DomainException('Submitted or finalized request lines cannot be deleted.');
            }
        });
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(
            PurchaseRequest::class,
            'purchase_request_id'
        );
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function getUnapprovedQuantityAttribute(): ?string
    {
        return $this->rejected_quantity;
    }

    /** Unapproved portions are final rejections under the one-time decision policy. */
    public function getRejectedQuantityAttribute(): ?string
    {
        if ($this->approved_quantity === null) {
            return null;
        }

        return (string) BigDecimal::of($this->quantity)->minus($this->approved_quantity)->toScale(3);
    }

    /** Future PO selection must use finalized positive approved lines, never requested quantities. */
    public function scopeEligibleForPurchaseOrder($query)
    {
        return $query->where('approved_quantity', '>', 0)->whereColumn('approved_quantity', '<=', 'quantity')
            ->whereHas('purchaseRequest', fn ($q) => $q->whereIn('status', ['approved', 'partially_approved']));
    }

    public function getOrderableQuantityAttribute(): string
    {
        if ($this->approved_quantity === null || ! $this->purchaseRequest?->isApproved()) {
            return '0.000';
        }
        $approved = BigDecimal::of($this->approved_quantity);

        return $approved->isGreaterThan(0) && $approved->isLessThanOrEqualTo($this->quantity) ? (string) $approved->toScale(3) : '0.000';
    }

    public function getEstimatedTotalAttribute(): string
    {
        return (string) BigDecimal::of($this->quantity)
            ->multipliedBy($this->estimated_unit_cost ?? '0')
            ->toScale(4, RoundingMode::HALF_UP);
    }
    public function rfqItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RfqItem::class);
    }
}
