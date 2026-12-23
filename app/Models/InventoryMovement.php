<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryMovement extends Model
{
    public const TYPES = ['goods_receipt_in' => 'Goods Receipt In', 'store_transfer_in' => 'Store Transfer In', 'store_transfer_out' => 'Store Transfer Out', 'pharmacy_dispensing_out' => 'Pharmacy Dispensing Out', 'department_issue_out' => 'Department Issue Out', 'supplier_return_out' => 'Supplier Return Out', 'patient_return_in' => 'Patient Return In', 'stock_adjustment_in' => 'Stock Adjustment In', 'stock_adjustment_out' => 'Stock Adjustment Out', 'expiry_write_off' => 'Expiry / Damage Write-off', 'controlled_reversal' => 'Controlled Reversal'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['movement_date' => 'date', 'posted_at' => 'datetime', 'created_at' => 'datetime', 'quantity' => 'decimal:3', 'unit_acquisition_cost' => 'decimal:4', 'total_value' => 'decimal:2'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function journal(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \DomainException('Posted inventory movements are immutable. Use a controlled reversal.'));
        static::deleting(fn () => throw new \DomainException('Posted inventory movements cannot be deleted.'));
    }
}
