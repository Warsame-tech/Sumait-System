<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class MicrobiologyAntibiotic extends Model
{
    protected $table = 'microbiology_antibiotics';
    protected $fillable = ['antibiotic_code', 'antibiotic_name', 'description', 'sort_order', 'is_active'];
    protected $casts = ['sort_order' => 'integer', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function antibioticMappings(): HasMany { return $this->hasMany(MicrobiologyAntibioticMapping::class, 'microbiology_antibiotic_id'); }
}

