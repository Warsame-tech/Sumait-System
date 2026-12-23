<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Employee extends Model
{
    protected $table = 'employees';

    protected $fillable = [
        'employee_no',
        'salutation_id',
        'marital_status_id',
        'sex',
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'date_of_marriage',
        'phone',
        'email',
        'address',
        'nationality_id',
        'job_type_id',
        'job_function_id',
        'branch_id',
        'department_id',
        'designation_id',
        'blood_group',
        'hire_date',
        'employment_status',
        'photo',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'date_of_marriage' => 'date',
        'hire_date' => 'date',
    ];

    // Salutation
    public function salutation(): BelongsTo
    {
        return $this->belongsTo(Salutation::class);
    }

    // Marital Status
    public function maritalStatus(): BelongsTo
    {
        return $this->belongsTo(MaritalStatus::class);
    }

    // Nationality
    public function nationality(): BelongsTo
    {
        return $this->belongsTo(
            Country::class,
            'nationality_id'
        );
    }

    // Job Type
    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    // Job Function
    public function jobFunction(): BelongsTo
    {
        return $this->belongsTo(JobFunction::class);
    }

    // Branch / Location
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // Department
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    // Designation
    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class);
    }

    // Optional ERP User Account
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    // Doctor Profile
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    // Full Name
    public function getFullNameAttribute(): string
    {
        return trim(implode(' ', array_filter([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])));
    }

    // Active Employees
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('employment_status', 'active');
    }

    // Employees by Branch
    public function scopeInBranch(
        Builder $query,
        int $branchId
    ): Builder {
        return $query->where('branch_id', $branchId);
    }

    // Employees by Department
    public function scopeInDepartment(
        Builder $query,
        int $departmentId
    ): Builder {
        return $query->where('department_id', $departmentId);
    }
}
