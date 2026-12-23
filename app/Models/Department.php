<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    protected $fillable = [
        'name',
        'code',
        'department_type',
        'has_consultation',
        'has_admission',
        'description',
        'is_active',
    ];

    protected $casts = [
        'has_consultation' => 'boolean',
        'has_admission' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeConsultation($query)
    {
        return $query->where('has_consultation', true)
            ->where('is_active', true);
    }

    public function scopeAdmission($query)
    {
        return $query->where('has_admission', true)
            ->where('is_active', true);
    }
}
