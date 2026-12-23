<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class State extends Model
{
    protected $table = 'states';

    protected $fillable = [
        'name',
        'code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIP FOR FUTURE CITY MODULE
    |--------------------------------------------------------------------------
    */

    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'state_id');
    }
}
