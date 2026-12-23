<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Menu extends Model
{
    protected $table = 'menus';

    protected $fillable = [
        'name',
        'icon',
        'description',
        'sort_order',
        'is_active',
        'is_auto_open',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'is_auto_open' => 'boolean',
    ];

    /**
     * Menu has many submenus.
     */
    public function submenus(): HasMany
    {
        return $this->hasMany(
            Submenu::class,
            'menu_id'
        );
    }

    /**
     * Active menus only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Sort menus for sidebar.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * Dashboards containing this menu.
     */
    public function dashboards(): BelongsToMany
    {
        return $this->belongsToMany(
            Dashboard::class,
            'dashboard_menu',
            'menu_id',
            'dashboard_id'
        )
            ->withPivot('sort_order')
            ->withTimestamps();
    }





}
