<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'employee_id',
        'group_id',
        'username',
        'email',
        'password',
        'is_active',
        'must_change_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function getNameAttribute(): string
    {
        return $this->employee?->full_name ?: (string) $this->username;
    }

    // Group Relationship
    public function group(): BelongsTo
    {
        return $this->belongsTo(
            Group::class,
            'group_id'
        );
    }

    // Employee Relationship
    public function employee(): BelongsTo
    {
        return $this->belongsTo(
            Employee::class,
            'employee_id'
        );
    }

    // Active Users
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // Check Account Status
    public function isActive(): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if (!$this->group || !$this->group->is_active) {
            return false;
        }

        if (
            $this->employee &&
            $this->employee->employment_status !== 'active'
        ) {
            return false;
        }

        return true;
    }

    // Check User Group
    public function belongsToGroup(string $groupName): bool
    {
        return $this->group?->name === $groupName;
    }

    /** The protected Super Administrator group (granted every page and dashboard, see the 2026_12_29_120000 migration). */
    public function isSuperAdmin(): bool
    {
        return $this->group?->name === 'Super Administrator' && $this->isActive();
    }

    // Check Whether User Has Employee Record
    public function hasEmployee(): bool
    {
        return $this->employee_id !== null;
    }

    /**
     * Dashboards assigned to this user.
     */
    public function dashboards(): BelongsToMany
    {
        return $this->belongsToMany(
            Dashboard::class,
            'dashboard_user',
            'user_id',
            'dashboard_id'
        )
            ->withPivot('is_default')
            ->withTimestamps();
    }

    /**
     * Get the preferred dashboards relationship.
     */
    public function defaultDashboard(): BelongsToMany
    {
        return $this->dashboards()
            ->wherePivot('is_default', true);
    }












}
