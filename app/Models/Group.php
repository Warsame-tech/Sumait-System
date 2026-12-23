<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    protected $table = 'groups';

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Get all users belonging to this group.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'group_id');
    }

    /**
     * Get only active groups.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
