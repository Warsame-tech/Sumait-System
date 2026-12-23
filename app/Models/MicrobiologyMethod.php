<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class MicrobiologyMethod extends Model
{
    protected $table = 'microbiology_methods';
    protected $fillable = ['method_code', 'method_name', 'unit', 'description', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function antibioticMappings(): HasMany { return $this->hasMany(MicrobiologyAntibioticMapping::class, 'microbiology_method_id'); }
}

