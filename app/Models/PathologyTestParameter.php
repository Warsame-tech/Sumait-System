<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class PathologyTestParameter extends Model
{
    protected $table = 'pathology_test_parameters';
    protected $fillable = ['pathology_test_id', 'lab_parameter_id', 'sort_order', 'is_required', 'is_active'];
    protected $casts = ['pathology_test_id' => 'integer', 'lab_parameter_id' => 'integer', 'sort_order' => 'integer', 'is_required' => 'boolean', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function pathologyTest(): BelongsTo { return $this->belongsTo(PathologyTest::class, 'pathology_test_id'); }
    public function labParameter(): BelongsTo { return $this->belongsTo(LabParameter::class, 'lab_parameter_id'); }
}

