<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $table = 'accounts';

    protected $fillable = [
        'account_code',
        'account_name',
        'account_type_id',
        'parent_id',
        'normal_balance',
        'is_contra',
        'is_postable',
        'is_control_account',
        'allow_manual_posting',
        'is_system',
        'is_active',
        'description',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'account_type_id' => 'integer',
        'parent_id' => 'integer',
        'is_contra' => 'boolean',
        'is_postable' => 'boolean',
        'is_control_account' => 'boolean',
        'allow_manual_posting' => 'boolean',
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function accountType(): BelongsTo
    {
        return $this->belongsTo(AccountType::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopePostable(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where('is_postable', true)
            ->whereDoesntHave('children');
    }

    public function scopeManualPostable(Builder $query): Builder
    {
        return $query->postable()
            ->where('allow_manual_posting', true)
            ->where('is_control_account', false);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->account_code . ' - ' . $this->account_name;
    }

    public function isLeaf(): bool
    {
        return !$this->children()->exists();
    }

    public function canReceivePosting(bool $manual = false): bool
    {
        if (!$this->is_active ||
            !$this->is_postable ||
            !$this->isLeaf()) {
            return false;
        }

        if ($manual &&
            (!$this->allow_manual_posting ||
                $this->is_control_account)) {
            return false;
        }

        return true;
    }
}
