<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consultation extends Model
{
    public const STATUSES = ['pending', 'waiting', 'in_progress', 'completed', 'cancelled'];
    public const VISIT_TYPES = ['first_visit', 'follow_up'];

    protected $fillable = [
        'consultation_no', 'patient_id', 'doctor_id', 'consultation_date', 'visit_type',
        'consultation_fee', 'discount_amount', 'discount_approved_by', 'discount_approved_at', 'discount_reason', 'status', 'registered_by',
    ];

    protected $casts = [
        'patient_id' => 'integer',
        'doctor_id' => 'integer',
        'consultation_date' => 'datetime',
        'consultation_fee' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'discount_approved_by' => 'integer',
        'discount_approved_at' => 'datetime',
        'registered_by' => 'integer',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function journals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JournalEntry::class, 'source_id')
            ->whereIn('source_type', ['consultation', 'consultation_receipt']);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function discountApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    public function scopeFirstVisit(Builder $query): Builder
    {
        return $query->where('visit_type', 'first_visit');
    }

    public function scopeFollowUp(Builder $query): Builder
    {
        return $query->where('visit_type', 'follow_up');
    }

    public static function asCents(mixed $amount): int
    {
        if (!is_scalar($amount) || !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', (string) $amount)) {
            throw new DomainException('Amounts must be nonnegative and have at most two decimal places.');
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $amount), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function asMoney(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public function getFinalChargeAttribute(): string
    {
        return self::asMoney(max(0, self::asCents($this->consultation_fee) - self::asCents($this->discount_amount)));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['pending', 'waiting'], true) && $this->final_charge === '0.00';
    }
}
