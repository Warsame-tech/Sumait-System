<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PharmacySale extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['account_snapshot' => 'array', 'sale_date' => 'date', 'finalized_at' => 'datetime', 'gross_amount' => 'decimal:2', 'discount_amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'paid_amount' => 'decimal:2', 'outstanding_amount' => 'decimal:2', 'cost_total' => 'decimal:2'];

    public function items()
    {
        return $this->hasMany(PharmacySaleItem::class);
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function consultation()
    {
        return $this->belongsTo(Consultation::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'finalized_by');
    }

    public function reference(): string
    {
        return $this->sale_number ?? 'Draft '.$this->id;
    }

    protected static function booted(): void
    {
        static::updating(function ($sale) {
            if ($sale->getRawOriginal('status') === 'finalized') {
                throw new \DomainException('Finalized pharmacy sales are immutable. Use collections or controlled returns.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Pharmacy sales cannot be deleted.'));
    }
}
