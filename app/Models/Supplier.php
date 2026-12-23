<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['name', 'supplier_type', 'contact_person', 'phone', 'alternate_phone', 'email', 'address', 'country_id', 'state_id', 'city_id', 'tax_registration_no', 'payment_terms_days', 'currency_code', 'notes', 'is_active'];

    protected $hidden = ['identity_hash'];

    protected $casts = ['is_active' => 'boolean', 'payment_terms_days' => 'integer', 'country_id' => 'integer', 'state_id' => 'integer', 'city_id' => 'integer'];

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code', 'code');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public static function identity(string $name, string $phone): string
    {
        $name = mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
        $phone = preg_replace('/\D/', '', $phone);
        if (str_starts_with($phone, '00')) {
            $phone = substr($phone, 2);
        }

        return hash('sha256', $name.'|'.$phone);
    }

    protected static function booted(): void
    {
        static::creating(function (Supplier $supplier) {
            $supplier->supplier_code = 'TMP-'.bin2hex(random_bytes(12));
        });
        static::created(function (Supplier $supplier) {
            $code = 'SUP-'.str_pad((string) $supplier->id, 6, '0', STR_PAD_LEFT);
            static::whereKey($supplier->id)->update(['supplier_code' => $code]);
            $supplier->supplier_code = $code;
            $supplier->syncOriginalAttribute('supplier_code');
        });
        static::saving(function (Supplier $supplier) {
            if ($supplier->exists && $supplier->isDirty('supplier_code')) {
                throw new \DomainException('Supplier codes are permanent and cannot be changed.');
            }
            $supplier->identity_hash = static::identity($supplier->name, $supplier->phone);
        });
        static::deleting(fn () => throw new \DomainException('Suppliers must be deactivated instead of deleted.'));
    }

    public function rfqInvitations(): HasMany
    {
        return $this->hasMany(RfqSupplier::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(SupplierQuotation::class, 'supplier_id');
    }
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_id');
    }
}
