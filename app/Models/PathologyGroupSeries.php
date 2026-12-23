<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class PathologyGroupSeries extends Model
{
    protected $table = 'pathology_group_series';
    protected $fillable = ['pathology_group_id', 'prefix_suffix', 'series_value', 'reset_basis', 'initial_number', 'effective_from', 'is_active'];
    protected $casts = ['pathology_group_id' => 'integer', 'initial_number' => 'string', 'effective_from' => 'date:Y-m-d', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function pathologyGroup(): BelongsTo { return $this->belongsTo(PathologyGroup::class, 'pathology_group_id'); }
}

