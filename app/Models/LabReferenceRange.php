<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class LabReferenceRange extends Model
{
    protected $table = 'lab_reference_ranges';
    protected $attributes = ['is_active' => false];
    protected $fillable = ['lab_parameter_id', 'pathology_test_id', 'lab_sample_id', 'sex', 'age_min_days', 'age_max_days', 'lower_limit', 'upper_limit', 'reference_text', 'unit', 'method', 'effective_from', 'effective_to', 'is_active'];
    protected $casts = ['lab_parameter_id' => 'integer', 'pathology_test_id' => 'integer', 'lab_sample_id' => 'integer', 'age_min_days' => 'integer', 'age_max_days' => 'integer', 'lower_limit' => 'decimal:6', 'upper_limit' => 'decimal:6', 'effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function definitionHash(): string
    {
        $values = [];
        foreach (array_diff($this->getFillable(), ['is_active', 'effective_to']) as $field) {
            $value = $this->$field;
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : ($value === null ? null : (string) $value);
        }
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }

    public function hasRecordedApproval(): bool
    {
        return $this->approved_by && $this->approved_at && $this->approved_definition_hash
            && hash_equals($this->approved_definition_hash, $this->definitionHash());
    }

    public function approvedBy(): BelongsTo { return $this->belongsTo(User::class, 'approved_by'); }

    public function labParameter(): BelongsTo { return $this->belongsTo(LabParameter::class, 'lab_parameter_id'); }
    public function pathologyTest(): BelongsTo { return $this->belongsTo(PathologyTest::class, 'pathology_test_id'); }
    public function labSample(): BelongsTo { return $this->belongsTo(LabSample::class, 'lab_sample_id'); }
}

