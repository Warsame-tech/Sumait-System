<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class City extends Model
{
    protected $table = 'cities';

    protected $fillable = [
        'state_id',
        'name',
        'code',
        'is_active',
    ];

    protected $casts = [
        'state_id' => 'integer',
        'is_active' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | CITY BELONGS TO STATE
    |--------------------------------------------------------------------------
    */

    public function state(): BelongsTo
    {
        return $this->belongsTo(
            State::class,
            'state_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVE CITIES
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /*
    |--------------------------------------------------------------------------
    | CITIES WITH ACTIVE PARENT STATES
    |--------------------------------------------------------------------------
    */

    public function scopeAvailable($query)
    {
        return $query
            ->where('is_active', true)
            ->whereHas('state', function ($state) {
                $state->where('is_active', true);
            });
    }

    /*
    |--------------------------------------------------------------------------
    | FILTER BY PARENT STATE
    |--------------------------------------------------------------------------
    */

    public function scopeForState($query, int $stateId)
    {
        return $query->where('state_id', $stateId);
    }
}
