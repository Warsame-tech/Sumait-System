<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class MicrobiologyAntibioticMapping extends Model
{
    protected $table = 'microbiology_antibiotic_mappings';
    protected $fillable = ['microbiology_organism_id', 'microbiology_antibiotic_id', 'microbiology_method_id', 'lab_sample_id', 'unit', 'susceptible_max', 'resistant_min', 'resistant_max', 'intermediate_min', 'interpretation_standard', 'standard_version', 'effective_from', 'effective_to', 'is_active'];
    protected $casts = ['microbiology_organism_id' => 'integer', 'microbiology_antibiotic_id' => 'integer', 'microbiology_method_id' => 'integer', 'lab_sample_id' => 'integer', 'susceptible_max' => 'decimal:6', 'resistant_min' => 'decimal:6', 'resistant_max' => 'decimal:6', 'intermediate_min' => 'decimal:6', 'effective_from' => 'date:Y-m-d', 'effective_to' => 'date:Y-m-d', 'is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    public function microbiologyOrganism(): BelongsTo { return $this->belongsTo(MicrobiologyOrganism::class, 'microbiology_organism_id'); }
    public function microbiologyAntibiotic(): BelongsTo { return $this->belongsTo(MicrobiologyAntibiotic::class, 'microbiology_antibiotic_id'); }
    public function microbiologyMethod(): BelongsTo { return $this->belongsTo(MicrobiologyMethod::class, 'microbiology_method_id'); }
    public function labSample(): BelongsTo { return $this->belongsTo(LabSample::class, 'lab_sample_id'); }
}

