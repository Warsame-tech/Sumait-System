<?php

namespace App\Models;

use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};

class ExternalLaboratory extends Model
{
    protected $table = 'external_laboratories';
    protected $fillable = ['laboratory_name', 'email', 'phone', 'address', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }


}

