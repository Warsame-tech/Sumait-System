<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Doctor extends Model
{
    public const FOLLOW_UP_FEE = '0.00';

    protected $fillable = [
        'employee_id',
        'medical_license_no',
        'specialization',
        'qualification',
        'consultation_fee',
        'is_active',
    ];

    protected $casts = [
        'employee_id' => 'integer',
        'consultation_fee' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function scopeSelectable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereHas('employee', function (Builder $employee) {
                $employee->active()->whereHas('department', function (Builder $department) {
                    $department->consultation();
                });
            });
    }
}
