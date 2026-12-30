<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PharmacySaleItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['prescription_snapshot' => 'array', 'quantity' => 'decimal:3', 'unit_selling_price' => 'decimal:4', 'gross_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'cost_total' => 'decimal:2'];

    public function batches()
    {
        return $this->hasMany(PharmacySaleItemBatch::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function sale()
    {
        return $this->belongsTo(PharmacySale::class, 'pharmacy_sale_id');
    }

    public function order()
    {
        return $this->belongsTo(ClinicalOrder::class, 'clinical_order_id');
    }
}
