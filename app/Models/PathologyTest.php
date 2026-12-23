<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class PathologyTest extends Model
{
    protected $table = 'pathology_tests';
    protected $fillable = ['pathology_group_id', 'lab_sample_id', 'test_name', 'service_code', 'sort_order', 'standard_price', 'doctor_amount_percent', 'machine_code', 'requires_upload', 'requires_template', 'culture_reporting', 'separate_entry_required', 'is_active'];
    protected $casts = ['pathology_group_id' => 'integer', 'lab_sample_id' => 'integer', 'sort_order' => 'integer', 'standard_price' => 'decimal:2', 'doctor_amount_percent' => 'decimal:2', 'requires_upload' => 'boolean', 'requires_template' => 'boolean', 'culture_reporting' => 'boolean', 'separate_entry_required' => 'boolean', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->active()->whereHas('pathologyGroup', fn (Builder $q) => $q->active())
            ->whereHas('labSample', fn (Builder $q) => $q->active());
    }

    public function pathologyGroup(): BelongsTo { return $this->belongsTo(PathologyGroup::class, 'pathology_group_id'); }
    public function labSample(): BelongsTo { return $this->belongsTo(LabSample::class, 'lab_sample_id'); }
    public function testParameters(): HasMany { return $this->hasMany(PathologyTestParameter::class, 'pathology_test_id'); }
    public function referenceRanges(): HasMany { return $this->hasMany(LabReferenceRange::class, 'pathology_test_id'); }
}

