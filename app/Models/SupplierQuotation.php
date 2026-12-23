<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierQuotation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quotation_date' => 'date', 'received_date' => 'date', 'valid_until' => 'date', 'submitted_at' => 'datetime', 'evaluated_at' => 'datetime', 'awarded_at' => 'datetime', 'rejected_at' => 'datetime', 'cancelled_at' => 'datetime', 'late_authorized_at' => 'datetime', 'subtotal' => 'decimal:4', 'discount' => 'decimal:4', 'tax' => 'decimal:4', 'total' => 'decimal:4'];

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierQuotationItem::class)->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }

    public function awarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'awarded_by');
    }

    public function scopeAwarded($q)
    {
        return $q->where('status', 'awarded')->whereColumn('active_award_rfq_id', 'rfq_id');
    }

    protected static function booted(): void
    {
        static::updating(function (self $q) {
            if ($q->isDirty('quotation_no')) {
                throw new \DomainException('Quotation numbers are permanent.');
            }if ($q->getRawOriginal('status') !== 'draft' && $q->isDirty(['rfq_id', 'supplier_id', 'supplier_reference', 'supplier_name', 'quotation_date', 'received_date', 'valid_until', 'currency_code', 'delivery_terms', 'lead_time_days', 'payment_terms_days', 'remarks', 'late_entry_reason', 'subtotal', 'discount', 'tax', 'total'])) {
                throw new \DomainException('Finalized supplier prices and terms cannot be edited.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Quotations must be cancelled instead of deleted.'));
    }
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_quotation_id');
    }
}
