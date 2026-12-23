<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceipt extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['receipt_date' => 'date', 'reversal_date' => 'date', 'accepted_value' => 'decimal:2', 'verified_at' => 'datetime', 'posted_at' => 'datetime', 'cancelled_at' => 'datetime', 'reversed_at' => 'datetime'];

    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class)->orderBy('line_number');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function reversalJournal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'reversal_journal_entry_id');
    }

    protected static function booted(): void
    {
        static::updating(function (self $r) {
            if ($r->isDirty('grn_no')) {
                throw new \DomainException('GRN numbers are permanent.');
            }
            if ($r->getRawOriginal('status') !== 'draft' && $r->isDirty(['purchase_order_id', 'supplier_id', 'store_id', 'po_no', 'supplier_code', 'supplier_name', 'store_code', 'store_name', 'department_name', 'currency_code', 'receipt_date', 'delivery_reference', 'remarks', 'accepted_value', 'received_by_name'])) {
                throw new \DomainException('Only draft goods receipts can be edited.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Cancel drafts or use controlled reversal; do not delete goods receipts.'));
    }
}
