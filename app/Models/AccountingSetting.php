<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingSetting extends Model
{
    public const SERVICE_AREAS = ['consultation' => 'Consultation', 'pharmacy' => 'Pharmacy',
        'laboratory' => 'Laboratory', 'radiology' => 'Radiology', 'inpatient' => 'Inpatient', 'general' => 'General'];

    public static function discountServiceArea(string $group, string $key): ?string
    {
        if ($group === 'billing' && $key === 'consultation_discount_account') return 'consultation';
        return $key === 'discount_account' && in_array($group, ['pharmacy', 'laboratory', 'radiology', 'inpatient', 'general'], true) ? $group : null;
    }
    protected $table = 'accounting_settings';

    protected $fillable = [
        'setting_group',
        'setting_key',
        'service_area',
        'account_id',
        'setting_value',
        'is_default',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'account_id' => 'integer',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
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

    public function scopeMapping(
        Builder $query,
        string $group,
        string $key
    ): Builder {
        return $query
            ->where('setting_group', $group)
            ->where('setting_key', $key);
    }

    public static function eligibleAccounts(
        string $group,
        string $key
    ): Builder {
        return Account::query()
            ->where('is_active', true)
            ->where('is_postable', true)
            ->whereDoesntHave('children');
    }

    public static function resolveAccountId(
        string $group,
        string $key,
        ?int $selectedAccountId = null,
        string $serviceArea = 'general'
    ): ?int {
        $serviceArea = self::discountServiceArea($group, $key) ?? $serviceArea;
        $query = self::query()
            ->active()
            ->mapping($group, $key)
            ->where('service_area', $serviceArea)
            ->whereNotNull('account_id')
            ->whereHas('account', function (Builder $account) {
                $account->where('is_active', true)
                    ->where('is_postable', true)
                    ->whereDoesntHave('children');
            });

        if ($selectedAccountId !== null) {
            $mapping = (clone $query)
                ->where('account_id', $selectedAccountId)
                ->first();

            if (!$mapping) {
                return null;
            }

            return (int) $mapping->account_id;
        }

        $default = (clone $query)
            ->where('is_default', true)
            ->first();

        return $default
            ? (int) $default->account_id
            : null;
    }
}
