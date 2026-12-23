<?php

namespace App\Services;

use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Department;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConsultationEligibilityService
{
    public function __construct(
        private readonly ConsultationPolicyService $policies,
        private readonly PermissionService $permissions,
        private readonly \App\Services\Accounting\ConsultationAccountingService $accounting,
        private readonly \App\Services\Accounting\JournalWorkflowService $journals
    ) {
    }

    public function eligibleDoctors(): Builder
    {
        return Doctor::query()->selectable()->whereNotNull('consultation_fee')->where('consultation_fee', '>=', 0);
    }

    private function doctor(int $id, bool $lock = false): Doctor
    {
        $doctor = Doctor::query()->when($lock, fn (Builder $query) => $query->lockForUpdate())->find($id);
        if (!$doctor) {
            throw ValidationException::withMessages(['doctor_id' => 'Select an eligible consultation doctor.']);
        }
        $employee = Employee::query()->whereKey($doctor->employee_id)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
        $department = $employee ? Department::query()->whereKey($employee->department_id)->when($lock, fn (Builder $query) => $query->lockForUpdate())->first() : null;
        if (!$doctor->is_active || !$employee || $employee->employment_status !== 'active'
            || !$department || !$department->is_active || !$department->has_consultation
            || $doctor->consultation_fee === null) {
            throw ValidationException::withMessages(['doctor_id' => 'Select an active doctor in an active consultation department.']);
        }
        Consultation::asCents($doctor->consultation_fee);
        $employee->setRelation('department', $department);
        $doctor->setRelation('employee', $employee);

        return $doctor;
    }

    public function patient(int $id, bool $lock = false): Patient
    {
        $patient = Patient::query()->when($lock, fn (Builder $query) => $query->lockForUpdate())->find($id);
        if (!$patient || !$patient->is_active) {
            throw ValidationException::withMessages(['patient_id' => 'Select an active, existing patient.']);
        }

        app(\App\Services\Inpatient\PatientServiceAccess::class)->assertOutpatientAvailable($patient, $lock);

        return $patient;
    }

    public function patientData(Patient $patient): array
    {
        $photo = $patient->photo_path ? public_path('patients/photos/' . basename($patient->photo_path)) : null;

        return [
            'id' => $patient->id, 'text' => $patient->uhid . ' — ' . $patient->full_name,
            'uhid' => $patient->uhid, 'full_name' => $patient->full_name, 'age' => $patient->age_display,
            'gender' => $patient->gender, 'mobile_number' => $patient->mobile_number,
            'photo_url' => $photo && is_file($photo) ? $patient->photo_url : null,
        ];
    }

    public function doctorData(Doctor $doctor): array
    {
        return [
            'id' => $doctor->id,
            'text' => $doctor->employee->full_name . ' — ' . $doctor->employee->employee_no . ' — ' . $doctor->employee->department->name,
            'full_name' => $doctor->employee->full_name,
            'employee_no' => $doctor->employee->employee_no,
            'department_id' => $doctor->employee->department_id,
            'department_name' => $doctor->employee->department->name,
            'consultation_fee' => $doctor->consultation_fee,
        ];
    }

    private function followUp(Patient $patient, Doctor $doctor, CarbonImmutable $date, ?int $ignoreId): array
    {
        $fallback = [
            'eligible' => false, 'status' => 'first_visit', 'previous_visit_date' => null,
            'standard_expires_on' => null, 'exception_expires_on' => null,
            'message' => 'No completed First Visit qualifies for this doctor. Register a First Visit.',
        ];
        $previousVisits = Consultation::query()->where('patient_id', $patient->id)->firstVisit()
            ->withStatus('completed')->where('consultation_date', '<=', $date->format('Y-m-d H:i:s'))
            ->when($ignoreId, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
            ->with('doctor.employee')->orderByDesc('consultation_date')->orderByDesc('id')->get();

        foreach ($previousVisits as $previous) {
            try {
                // The minimal consultation schema has no policy snapshot. Resolve the original date's policy.
                $policy = $this->policies->applicablePolicy($previous->consultation_date);
            } catch (DomainException $e) {
                return [...$fallback, 'message' => $e->getMessage()];
            }
            $originalDepartment = $previous->doctor?->employee?->department_id;
            if (($policy->same_doctor_required && $previous->doctor_id !== $doctor->id)
                || ($policy->same_department_required && $originalDepartment !== $doctor->employee->department_id)) {
                continue;
            }
            $result = $this->policies->followUpEligibility(
                $policy, $previous->consultation_date, $date,
                $previous->doctor_id, $doctor->id, (int) $originalDepartment, $doctor->employee->department_id
            );
            $message = 'The standard Follow-Up period has expired. Register a First Visit.';
            if ($result['status'] === 'standard_follow_up') {
                $message = 'Eligible Follow-Up — FREE ($0.00), through ' . $result['standard_expires_on'] . '.';
            } elseif ($result['status'] === 'expired_follow_up') {
                $message = 'Eligible expired Follow-Up — FREE ($0.00).';
            } elseif (in_array($result['status'], ['approval_required', 'reason_required'], true)) {
                $message = 'This expired Follow-Up requires recorded authorization or an exception reason. That workflow is not available. Register a First Visit or contact the administrator.';
                $result['eligible'] = false;
            }

            return [...$fallback, ...$result, 'previous_visit_date' => $previous->consultation_date->format('d M Y H:i'), 'message' => $message];
        }

        return $fallback;
    }

    public function quote(array $data, User $user, bool $lock = false): array
    {
        $patient = $this->patient((int) $data['patient_id'], $lock);
        $doctor = $this->doctor((int) $data['doctor_id'], $lock);
        if (!empty($data['department_id']) && (int) $data['department_id'] !== $doctor->employee->department_id) {
            throw ValidationException::withMessages(['department_id' => 'Select a doctor from the chosen consultation department.']);
        }
        $date = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['consultation_date'], config('app.timezone'))->startOfMinute();
        $followUp = $this->followUp($patient, $doctor, $date, null);
        $standard = Consultation::asCents($doctor->consultation_fee);
        $discount = Consultation::asCents($data['discount_amount'] ?? '0.00');
        $isFollowUp = $data['visit_type'] === 'follow_up';
        if ($isFollowUp && $discount > 0) {
            throw ValidationException::withMessages(['discount_amount' => 'Follow-Up consultations must have zero fee and zero discount.']);
        }
        if ($discount > 0 && !$this->permissions->can($user, 'patients.index', 'can_approve')) {
            throw new AuthorizationException('You do not have permission to approve consultation discounts.');
        }
        if ($discount > 0 && $discount >= $standard) {
            throw ValidationException::withMessages(['discount_amount' => 'The discount must be less than the consultation fee. Full fee discounts are not allowed.']);
        }
        if ($discount > 0 && empty($data['approve_discount'])) {
            throw ValidationException::withMessages(['approve_discount' => 'An authorized user must explicitly approve this discount.']);
        }
        if ($discount > 0 && trim($data['discount_reason'] ?? '') === '') {
            throw ValidationException::withMessages(['discount_reason' => 'Enter the reason for approving this discount.']);
        }
        $gross = $isFollowUp ? 0 : $standard;
        $net = max(0, $gross - $discount);
        $policy = $isFollowUp && !empty($followUp['policy_id'])
            ? \App\Models\ConsultationPolicy::query()->findOrFail($followUp['policy_id'])
            : $this->policies->applicablePolicy($date);
        $payment = null;
        $paymentMessage = 'No payment is required for this zero-charge consultation.';
        try {
            $payment = $this->accounting->prepare($date->toDateString(), Consultation::asMoney($net), $data, $user, $lock);
            if ($net > 0) {
                $paymentMessage = 'The consultation charge will be posted to the configured receivable and revenue accounts.';
                $paymentMessage .= Consultation::asCents($payment['paid_amount']) > 0
                    ? ' The received amount will be posted to the selected receipt account.'
                    : ' The balance will remain on the patient receivable account.';
            }
        } catch (DomainException|AuthorizationException $e) {
            $paymentMessage = $e->getMessage();
        }
        $allowed = (!$isFollowUp || $followUp['eligible']) && $payment !== null;

        return [
            'patient' => $this->patientData($patient), 'doctor' => $this->doctorData($doctor),
            'standard_fee' => Consultation::asMoney($standard), 'consultation_fee' => Consultation::asMoney($gross),
            'discount_amount' => Consultation::asMoney($discount), 'final_charge' => Consultation::asMoney($net),
            'discount_approved_by' => $discount > 0 ? $user->id : null,
            'discount_reason' => $discount > 0 ? trim($data['discount_reason']) : null,
            'follow_up' => $followUp, 'can_register' => $allowed, 'payment_message' => $paymentMessage,
            'payment' => $payment,
            'policy' => $policy->only(['name', 'follow_up_days', 'same_doctor_required', 'same_department_required',
                'allow_expired_follow_up', 'expired_follow_up_requires_approval', 'require_expired_follow_up_reason']),
        ];
    }

    public function save(array $data, User $user): Consultation
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return DB::transaction(function () use ($data, $user, $attempt) {
                    // Serialize numbers and duplicate encounter checks without a new sequence table.
                    DB::table('submenus')->where('route_name', 'patients.index')->lockForUpdate()->firstOrFail();
                    DB::table('submenus')->where('route_name', 'consultation-policies.index')->lockForUpdate()->firstOrFail();
                    $quote = $this->quote($data, $user, true);
                    if ($quote['final_charge'] !== '0.00' && !$this->permissions->can($user, 'accounting.journals.index', 'can_post')) {
                        throw new AuthorizationException('Accounting journal posting permission is required to register a charged consultation.');
                    }
                    if (!$quote['can_register']) {
                        throw ValidationException::withMessages([
                            $data['visit_type'] === 'follow_up' && !$quote['follow_up']['eligible'] ? 'visit_type' : 'payment'
                                => [$data['visit_type'] === 'follow_up' && !$quote['follow_up']['eligible'] ? $quote['follow_up']['message'] : $quote['payment_message']],
                        ]);
                    }
                    $date = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['consultation_date'], config('app.timezone'))->startOfMinute();
                    $duplicate = Consultation::query()->where('patient_id', $data['patient_id'])->where('doctor_id', $data['doctor_id'])
                        ->whereDate('consultation_date', $date->toDateString())
                        ->where(function (Builder $query) use ($date) {
                            $query->whereIn('status', ['pending', 'waiting', 'in_progress'])
                                ->orWhere(function (Builder $sameTime) use ($date) {
                                    $sameTime->where('status', '!=', 'cancelled')->where('consultation_date', $date->format('Y-m-d H:i:s'));
                                });
                        })->exists();
                    if ($duplicate) {
                        throw new DomainException('This patient already has a consultation with this doctor at that time or an open consultation on that date.');
                    }
                    $values = [
                        'patient_id' => $data['patient_id'], 'doctor_id' => $data['doctor_id'],
                        'consultation_date' => $date, 'visit_type' => $data['visit_type'],
                        'consultation_fee' => $quote['consultation_fee'], 'discount_amount' => $quote['discount_amount'],
                        'discount_approved_by' => $quote['discount_approved_by'],
                        'discount_approved_at' => $quote['discount_approved_by'] ? now() : null,
                        'discount_reason' => $quote['discount_reason'],
                    ];
                    $sequence = (int) Consultation::query()->max('id') + $attempt;
                    $number = 'CON' . $date->format('Y') . str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
                    $saved = Consultation::query()->create([
                        ...$values, 'consultation_no' => $number, 'status' => 'waiting', 'registered_by' => $user->id,
                    ]);
                    if ($saved->final_charge !== '0.00') {
                        $this->journals->postConsultation($saved, $quote['payment'], $user->id);
                    }
                    if ($saved->discount_approved_by) {
                        \App\Models\AccountingAuditLog::query()->create([
                            'module' => 'consultation', 'action' => 'discount_approved', 'record_type' => Consultation::class,
                            'record_id' => $saved->id, 'user_id' => $user->id, 'ip_address' => request()->ip(),
                            'after_data' => $saved->only(['consultation_no', 'consultation_fee', 'discount_amount',
                                'discount_approved_by', 'discount_approved_at', 'discount_reason']),
                        ]);
                    }
                    return $saved;
                }, 3);
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) !== 1062) {
                    throw $e;
                }
                if ($attempt === 3) {
                    throw new DomainException('A consultation number conflict occurred. Please try registering again.');
                }
            }
        }

        throw new DomainException('Unable to reserve a consultation number. Please try again.');
    }

}
