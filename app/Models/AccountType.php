<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccountType extends Model
{
    protected $table = 'account_types';

    /*
    |--------------------------------------------------------------------------
    | ACCOUNTING CATEGORIES
    |--------------------------------------------------------------------------
    */

    public const ASSET = 'asset';
    public const LIABILITY = 'liability';
    public const EQUITY = 'equity';
    public const REVENUE = 'revenue';
    public const EXPENSE = 'expense';

    public const CATEGORIES = [
        self::ASSET,
        self::LIABILITY,
        self::EQUITY,
        self::REVENUE,
        self::EXPENSE,
    ];

    public const DEBIT = 'debit';
    public const CREDIT = 'credit';

    /*
    |--------------------------------------------------------------------------
    | MASS ASSIGNMENT
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'code',
        'name',
        'category',
        'normal_balance',
        'description',
        'is_system',
        'is_active',
    ];

    /*
    |--------------------------------------------------------------------------
    | ATTRIBUTE CASTING
    |--------------------------------------------------------------------------
    */

    protected $casts = [
        'is_system' => 'boolean',
        'is_active' => 'boolean',
    ];

    /*
    |--------------------------------------------------------------------------
    | RELATIONSHIP
    |--------------------------------------------------------------------------
    |
    | One account type has many ledger accounts.
    |
    */

    public function accounts(): HasMany
    {
        return $this->hasMany(
            Account::class,
            'account_type_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVE ACCOUNT TYPES
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /*
    |--------------------------------------------------------------------------
    | SYSTEM ACCOUNT TYPES
    |--------------------------------------------------------------------------
    */

    public function scopeSystem($query)
    {
        return $query->where('is_system', true);
    }

    /*
    |--------------------------------------------------------------------------
    | FINANCIAL STATEMENT CLASSIFICATION
    |--------------------------------------------------------------------------
    */

    public function isBalanceSheetType(): bool
    {
        return in_array(
            $this->category,
            [
                self::ASSET,
                self::LIABILITY,
                self::EQUITY,
            ],
            true
        );
    }

    public function isIncomeStatementType(): bool
    {
        return in_array(
            $this->category,
            [
                self::REVENUE,
                self::EXPENSE,
            ],
            true
        );
    }
}
