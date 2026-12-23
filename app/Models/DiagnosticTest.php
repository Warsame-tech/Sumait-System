<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiagnosticTest extends Model
{
    protected $fillable = ['diagnostic_group_id', 'test_name', 'service_code', 'diagnostic_template_id',
        'sort_order', 'standard_price', 'is_supplementary', 'doctor_required', 'doctor_amount',
        'doctor_amount_percent', 'gender', 'is_confidential', 'sac_code', 'third_party_code', 'is_active'];
    protected $casts = ['diagnostic_group_id' => 'integer', 'diagnostic_template_id' => 'integer',
        'sort_order' => 'integer', 'standard_price' => 'decimal:2', 'doctor_amount' => 'decimal:2',
        'doctor_amount_percent' => 'decimal:2', 'is_supplementary' => 'boolean', 'doctor_required' => 'boolean',
        'is_confidential' => 'boolean', 'is_active' => 'boolean'];

    public function group(): BelongsTo { return $this->belongsTo(DiagnosticGroup::class, 'diagnostic_group_id'); }
    public function template(): BelongsTo { return $this->belongsTo(DiagnosticTemplate::class, 'diagnostic_template_id'); }
    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }

    // Future order selectors must use this scope; no order or financial workflow is created here.
    public function scopeSelectable(Builder $query): Builder
    {
        return $query->active()->whereHas('group', fn (Builder $group) => $group->active())
            ->where(fn (Builder $test) => $test->whereNull('diagnostic_template_id')
                ->orWhereHas('template', fn (Builder $template) => $template->active()));
    }
}
