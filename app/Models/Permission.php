<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Permission extends Model
{
    protected $table = 'permissions';

    protected $fillable = [
        'group_id',
        'submenu_id',
        'can_view',
        'can_create',
        'can_edit',
        'can_delete',
        'can_approve',
        'can_verify',
        'can_post',
        'can_reverse',
    ];

    protected $casts = [
        'can_view' => 'boolean',
        'can_create' => 'boolean',
        'can_edit' => 'boolean',
        'can_delete' => 'boolean',
        'can_approve' => 'boolean',
        'can_verify' => 'boolean',
        'can_post' => 'boolean',
        'can_reverse' => 'boolean',
    ];

    /**
     * Permission belongs to one group.
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(
            Group::class,
            'group_id'
        );
    }

    /**
     * Permission belongs to one submenu.
     */
    public function submenu(): BelongsTo
    {
        return $this->belongsTo(
            Submenu::class,
            'submenu_id'
        );
    }

    /**
     * Filter permissions by group.
     */
    public function scopeForGroup(
        Builder $query,
        int $groupId
    ): Builder {
        return $query->where('group_id', $groupId);
    }

    /**
     * Filter permissions allowing viewing.
     */
    public function scopeViewable(Builder $query): Builder
    {
        return $query->where('can_view', true);
    }
}
