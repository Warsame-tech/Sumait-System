<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreTransferItem extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    protected $casts = ['expiry_date' => 'date', 'quantity' => 'decimal:3', 'unit_cost' => 'decimal:4', 'total_value' => 'decimal:2'];
    public function transfer() { return $this->belongsTo(StoreTransfer::class, 'store_transfer_id'); }
    public function batch() { return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id'); }

    protected static function booted(): void
    {
        $guard = function (self $line) {
            if ($line->transfer()->value('status') !== 'draft') {
                throw new \DomainException('Finalized transfer lines cannot be edited.');
            }
        };
        static::updating($guard);
        static::deleting($guard);
    }
}
