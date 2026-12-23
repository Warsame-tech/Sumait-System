<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PharmacySaleItemBatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'decimal:3', 'unit_purchase_cost' => 'decimal:4', 'cost_total' => 'decimal:2'];

    public function batch()
    {
        return $this->belongsTo(InventoryBatch::class, 'inventory_batch_id');
    }
}
