<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rfq extends Model
{
    protected $fillable = ['rfq_no', 'rfq_date', 'quotation_deadline', 'purchase_request_id', 'status', 'remarks', 'created_by', 'updated_by', 'issued_by', 'issued_at', 'closed_by', 'closed_at', 'cancelled_by', 'cancelled_at', 'cancellation_reason'];

    protected $casts = ['rfq_date' => 'date', 'quotation_deadline' => 'date', 'issued_at' => 'datetime', 'closed_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class)->orderBy('id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(RfqSupplier::class)->orderBy('id');
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'rfq_suppliers')->withTimestamps();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    protected static function booted(): void
    {
        static::updating(function (Rfq $record) {
            if ($record->isDirty('rfq_no')) {
                throw new \DomainException('Assigned RFQ numbers cannot change.');
            }
            if ($record->isDirty('rfq_date') && substr($record->getRawOriginal('rfq_date'), 0, 4) !== $record->rfq_date->format('Y')) {
                throw new \DomainException('The RFQ numbering year cannot change.');
            }
            if ($record->getRawOriginal('status') !== 'draft' && $record->isDirty(['purchase_request_id', 'rfq_date', 'quotation_deadline', 'remarks'])) {
                throw new \DomainException('Only draft RFQ details can be edited.');
            }
        });
        static::deleting(fn () => throw new \DomainException('RFQs must be cancelled instead of deleted.'));
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(SupplierQuotation::class, 'rfq_id');
    }
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'rfq_id');
    }
}
