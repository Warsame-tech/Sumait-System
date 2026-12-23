<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class LabSample extends Model
{
    protected $table = 'lab_samples';
    protected $fillable = ['sample_code', 'sample_name', 'description', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function tests(): HasMany { return $this->hasMany(PathologyTest::class, 'lab_sample_id'); }
    public function referenceRanges(): HasMany { return $this->hasMany(LabReferenceRange::class, 'lab_sample_id'); }
    public function antibioticMappings(): HasMany { return $this->hasMany(MicrobiologyAntibioticMapping::class, 'lab_sample_id'); }
}

