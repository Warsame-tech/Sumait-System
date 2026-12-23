<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['po_date' => 'date', 'expected_delivery_date' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'cancelled_at' => 'datetime', 'subtotal' => 'decimal:4', 'discount' => 'decimal:4', 'tax' => 'decimal:4', 'total' => 'decimal:4'];

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SupplierQuotation::class, 'supplier_quotation_id');
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected static function booted(): void
    {
        static::updating(function (self $po) {
            if ($po->isDirty('po_no')) {
                throw new \DomainException('Purchase Order numbers are permanent.');
            }
            $protected = array_diff(array_keys($po->getAttributes()), ['status', 'updated_by', 'submitted_by', 'submitted_at', 'approved_by', 'approved_by_name', 'approved_at', 'approval_remarks', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'updated_at']);
            if ($po->getRawOriginal('status') !== 'draft' && $po->isDirty($protected)) {
                throw new \DomainException('Only draft Purchase Order details can be edited.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Cancel Purchase Orders to preserve their history.'));
    }
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }
}
