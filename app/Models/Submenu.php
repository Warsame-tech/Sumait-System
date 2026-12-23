<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Submenu extends Model
{
    protected $table = 'submenus';

    protected $fillable = [
        'menu_id',
        'name',
        'route_name',
        'icon',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Parent menu.
     */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(
            Menu::class,
            'menu_id'
        );
    }

    /**
     * Group permissions for this submenu.
     */
    public function permissions(): HasMany
    {
        return $this->hasMany(
            Permission::class,
            'submenu_id'
        );
    }

    /**
     * Active submenus only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Sort submenus.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy('name');
    }
}
