<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiagnosticGroup extends Model
{
    protected $fillable = ['group_code', 'group_name', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function tests(): HasMany { return $this->hasMany(DiagnosticTest::class); }
    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }
}
