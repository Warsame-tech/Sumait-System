<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class PathologyGroup extends Model
{
    protected $table = 'pathology_groups';
    protected $fillable = ['group_code', 'group_name', 'department_id', 'delay_alert_hours', 'separate_entry_required', 'is_active'];
    protected $casts = ['department_id' => 'integer', 'delay_alert_hours' => 'decimal:2', 'separate_entry_required' => 'boolean', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function department(): BelongsTo { return $this->belongsTo(Department::class, 'department_id'); }
    public function tests(): HasMany { return $this->hasMany(PathologyTest::class, 'pathology_group_id'); }
    public function groupSeries(): HasMany { return $this->hasMany(PathologyGroupSeries::class, 'pathology_group_id'); }
}

