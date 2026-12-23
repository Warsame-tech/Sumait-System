<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class LabParameter extends Model
{
    protected $table = 'lab_parameters';
    protected $fillable = ['parameter_code', 'parameter_name', 'unit', 'result_type', 'decimal_places', 'description', 'is_active'];
    protected $casts = ['decimal_places' => 'integer', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function testParameters(): HasMany { return $this->hasMany(PathologyTestParameter::class, 'lab_parameter_id'); }
    public function referenceRanges(): HasMany { return $this->hasMany(LabReferenceRange::class, 'lab_parameter_id'); }
}

