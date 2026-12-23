<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountingPeriod extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'fiscal_year_id',
        'period_number',
        'code',
        'name',
        'start_date',
        'end_date',
        'status',
        'opened_at',
        'opened_by',
        'closed_at',
        'closed_by',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'period_number' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function containsDate(string $date): bool
    {
        if (!$this->start_date || !$this->end_date) {
            return false;
        }
        $value = \Carbon\CarbonImmutable::parse($date)->toDateString();
        return $value >= $this->start_date->toDateString() && $value <= $this->end_date->toDateString();
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
