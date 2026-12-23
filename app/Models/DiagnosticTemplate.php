<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiagnosticTemplate extends Model
{
    protected $fillable = ['template_code', 'template_name', 'modality', 'template_content', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];

    public function tests(): HasMany { return $this->hasMany(DiagnosticTest::class); }
    public function scopeActive(Builder $query): Builder { return $query->where('is_active', true); }
}
