<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Store extends Model
{
    public const TYPES = ['central' => 'Central', 'pharmacy' => 'Pharmacy', 'medical_supplies' => 'Medical Supplies', 'general' => 'General'];

    protected $fillable = ['store_code', 'name', 'store_type', 'department_id', 'responsible_employee_id', 'location', 'description', 'is_default_receiving', 'is_active', 'created_by', 'updated_by'];

    protected $hidden = ['name_key', 'active_default_key'];

    protected $casts = ['is_default_receiving' => 'boolean', 'is_active' => 'boolean'];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function responsibleEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'responsible_employee_id');
    }

    public function inventoryMapping(): HasOne
    {
        return $this->hasOne(AccountingSetting::class, 'setting_key', 'store_code')->where('setting_group', 'store')->where('service_area', 'general');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    public static function nameKey(string $name): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
    }

    protected static function booted(): void
    {
        static::saving(function (self $s) {
            $s->name = preg_replace('/\s+/u', ' ', trim($s->name));
            $s->name_key = self::nameKey($s->name);
            if ($s->is_default_receiving && ! $s->is_active) {
                throw new \DomainException('A default receiving store must be active.');
            }
        });
        static::updating(function (self $s) {
            if ($s->isDirty('store_code') && preg_match('/^STR-\d{6}$/', $s->getRawOriginal('store_code'))) {
                throw new \DomainException('Permanent store codes cannot change.');
            }
        });
        static::deleting(fn () => throw new \DomainException('Deactivate stores instead of deleting historical storage locations.'));
    }
}
