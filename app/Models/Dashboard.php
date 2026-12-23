<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Dashboard extends Model
{
    protected $table = 'dashboards';

    protected $fillable = [
        'name',
        'code',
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
     * Get active dashboards.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Order dashboards for the header selector.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * Find dashboards by its unique code.
     */
    public function scopeWithCode(
        Builder $query,
        string $code
    ): Builder {
        return $query->where('code', $code);
    }

    /**
     * Menus assigned to this dashboards.
     */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(
            Menu::class,
            'dashboard_menu',
            'dashboard_id',
            'menu_id'
        )
            ->withPivot('sort_order')
            ->withTimestamps();
    }




}
