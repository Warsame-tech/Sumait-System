<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IpdBillLine extends Model
{
    protected $fillable = ['ipd_bill_id', 'line_key', 'category', 'manual', 'service_id', 'description', 'quantity', 'unit_price', 'amount', 'discount_amount', 'created_by', 'updated_by'];
    protected $casts = ['manual' => 'boolean', 'quantity' => 'integer', 'unit_price' => 'decimal:2', 'amount' => 'decimal:2', 'discount_amount' => 'decimal:2'];

    public function bill() { return $this->belongsTo(IpdBill::class, 'ipd_bill_id'); }
}
