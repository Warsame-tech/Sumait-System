<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OpdBill extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['gross_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'paid_amount' => 'decimal:2'];

    public function balanceCents(): int
    {
        return Consultation::asCents($this->gross_amount) - Consultation::asCents($this->discount_amount) - Consultation::asCents($this->paid_amount);
    }

    public function reference(): string
    {
        return 'OPD-'.str_pad((string) $this->id, 8, '0', STR_PAD_LEFT);
    }
}
