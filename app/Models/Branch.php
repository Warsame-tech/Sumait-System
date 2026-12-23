<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    protected $table = 'branches';

    protected $fillable = [
        'name',
        'code',
        'phone',
        'email',
        'address',
        'city',
        'description',
        'is_main_branch',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_main_branch' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Employees assigned to this branch.
     */
    public function employees(): HasMany
    {
        return $this->hasMany(
            Employee::class,
            'branch_id'
        );
    }

    /**
     * Active branches.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Order branches for dropdowns.
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * Main hospital branch.
     */
    public function scopeMain($query)
    {
        return $query->where('is_main_branch', true);
    }
}
