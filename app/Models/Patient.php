<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Patient extends Model
{
    protected $table = 'patients';

    protected $fillable = [
        'uhid',
        'id_type',
        'id_number',
        'salutation_id',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'dob_is_estimated',
        'gender',
        'marital_status_id',
        'mobile_number',
        'alternative_phone',
        'address',
        'area',
        'postal_code',
        'state_id',
        'city_id',
        'nationality',
        'blood_group',
        'relation_type',
        'relative_name',
        'relative_mobile',
        'photo_path',
        'is_active',
    ];

    protected $casts = [
        'salutation_id' => 'integer',
        'marital_status_id' => 'integer',
        'state_id' => 'integer',
        'city_id' => 'integer',
        'date_of_birth' => 'date',
        'dob_is_estimated' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'full_name',
        'age_display',
        'photo_url',
    ];

    public function salutation(): BelongsTo
    {
        return $this->belongsTo(
            Salutation::class,
            'salutation_id'
        );
    }

    public function maritalStatus(): BelongsTo
    {
        return $this->belongsTo(
            MaritalStatus::class,
            'marital_status_id'
        );
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(
            State::class,
            'state_id'
        );
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(
            City::class,
            'city_id'
        );
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function activeInpatientAdmission()
    {
        return $this->hasOne(InpatientAdmission::class)->where('status', 'active');
    }

    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ], fn ($part) => is_string($part) && trim($part) !== '')));
    }

    public function getAgeDisplayAttribute(): ?string
    {
        if (!$this->date_of_birth) {
            return null;
        }

        $dob = Carbon::parse($this->date_of_birth);
        $today = Carbon::today();

        if ($dob->greaterThan($today)) {
            return null;
        }

        $diff = $dob->diff($today);

        if ($diff->y > 0) {
            return $diff->y . ' Y';
        }

        if ($diff->m > 0) {
            return $diff->m . ' M';
        }

        return $diff->d . ' D';
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if (!$this->photo_path) {
            return null;
        }

        return asset(
            'patients/photos/' .
            basename($this->photo_path)
        );
    }

    public function getAgeParts(): ?array
    {
        if (!$this->date_of_birth) {
            return null;
        }

        $dob = Carbon::parse($this->date_of_birth);

        if ($dob->isFuture()) {
            return null;
        }

        $diff = $dob->diff(Carbon::today());

        return [
            'years' => $diff->y,
            'months' => $diff->m,
            'days' => $diff->d,
        ];
    }
}
