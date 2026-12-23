<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsultationPolicy extends Model
{
    public const FOLLOW_UP_FEE = '0.00';

    public const RULE_FIELDS = [
        'follow_up_days',
        'same_doctor_required',
        'same_department_required',
        'allow_expired_follow_up',
        'expired_follow_up_requires_approval',
        'expired_follow_up_max_days',
        'require_expired_follow_up_reason',
    ];

    protected $table = 'consultation_policies';

    protected $fillable = [
        'name',
        ...self::RULE_FIELDS,
        'effective_from',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'follow_up_days' => 'integer',
        'same_doctor_required' => 'boolean',
        'same_department_required' => 'boolean',
        'allow_expired_follow_up' => 'boolean',
        'expired_follow_up_requires_approval' => 'boolean',
        'expired_follow_up_max_days' => 'integer',
        'require_expired_follow_up_reason' => 'boolean',
        'effective_from' => 'date',
        'is_active' => 'boolean',
        'created_by' => 'integer',
        'updated_by' => 'integer',
    ];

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

    public function scopeApplicableOn(Builder $query, DateTimeInterface|string $date): Builder
    {
        return $query->whereDate('effective_from', '<=', self::calendarDate($date)->toDateString())
            ->orderByDesc('effective_from')->orderByDesc('id');
    }

    public static function calendarDate(DateTimeInterface|string $date): CarbonImmutable
    {
        $timezone = config('app.timezone');

        return CarbonImmutable::parse($date, $timezone)->setTimezone($timezone)->startOfDay();
    }

    public function standardExpiryDate(DateTimeInterface|string $originalDate): CarbonImmutable
    {
        return self::calendarDate($originalDate)->addDays($this->follow_up_days);
    }

    public function maximumExceptionExpiryDate(DateTimeInterface|string $originalDate): ?CarbonImmutable
    {
        if (!$this->allow_expired_follow_up || $this->expired_follow_up_max_days === null) {
            return null;
        }

        return $this->standardExpiryDate($originalDate)->addDays($this->expired_follow_up_max_days);
    }

    public function allowsExpiredFollowUp(DateTimeInterface|string $originalDate, DateTimeInterface|string $visitDate): bool
    {
        if (!$this->allow_expired_follow_up) {
            return false;
        }

        $visit = self::calendarDate($visitDate);
        $maximum = $this->maximumExceptionExpiryDate($originalDate);

        return $visit->greaterThan($this->standardExpiryDate($originalDate))
            && ($maximum === null || $visit->lessThanOrEqualTo($maximum));
    }

    public function summary(): string
    {
        $summary = 'Patients may receive a free Follow-Up within ' . $this->follow_up_days
            . ' calendar days of the original consultation, including the expiry date.';
        if ($this->same_doctor_required) {
            $summary .= ' The same doctor is required.';
        }
        if ($this->same_department_required) {
            $summary .= ' The same department is required.';
        }
        if (!$this->allow_expired_follow_up) {
            return $summary . ' After expiry, register as First Visit using the doctor consultation fee.';
        }

        $summary .= ' An expired Follow-Up is permitted '
            . ($this->expired_follow_up_requires_approval ? 'only with supervisor approval' : 'without supervisor approval');
        if ($this->require_expired_follow_up_reason) {
            $summary .= ' and a recorded reason';
        }
        $summary .= $this->expired_follow_up_max_days === null
            ? ', with no additional day limit.'
            : ', up to ' . $this->expired_follow_up_max_days . ' extra calendar days.';

        return $summary . ' All eligible or approved Follow-Ups are FREE ($0.00).';
    }
}
