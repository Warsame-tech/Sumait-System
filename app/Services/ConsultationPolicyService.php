<?php

namespace App\Services;

use App\Models\ConsultationPolicy;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConsultationPolicyService
{
    public function applicablePolicy(DateTimeInterface|string $registrationDate): ConsultationPolicy
    {
        $policy = ConsultationPolicy::query()->active()->applicableOn($registrationDate)->first();

        if (!$policy) {
            throw new DomainException('No active consultation policy applies to the selected date. Contact the administrator.');
        }

        return $policy;
    }

    public function hasConsultations(ConsultationPolicy $policy): bool
    {
        if (!Schema::hasTable('consultations')) {
            return false;
        }

        foreach (['consultation_policy_id', 'policy_id'] as $column) {
            if (Schema::hasColumn('consultations', $column)) {
                return DB::table('consultations')->where($column, $policy->id)->exists();
            }
        }

        // With the minimal consultation schema, conservatively preserve all policies once history exists.
        return DB::table('consultations')->exists();
    }

    /**
     * Use the consultation's stored policy reference for historical decisions.
     * New registrations select their policy through applicablePolicy().
     * Approval must come from trusted, persisted supervisor authorization in the future workflow,
     * never directly from a reception request boolean. This method does not grant approval.
     */
    public function followUpEligibility(
        ConsultationPolicy $policy,
        DateTimeInterface|string $originalDate,
        DateTimeInterface|string $visitDate,
        int $originalDoctorId,
        int $doctorId,
        int $originalDepartmentId,
        int $departmentId,
        ?string $reason = null,
        bool $approvalGranted = false
    ): array {
        $original = ConsultationPolicy::calendarDate($originalDate);
        $visit = ConsultationPolicy::calendarDate($visitDate);
        $expiry = $policy->standardExpiryDate($original);
        $maximum = $policy->maximumExceptionExpiryDate($original);
        $result = [
            'policy_id' => $policy->id,
            'eligible' => false,
            'status' => 'first_visit',
            'standard_expires_on' => $expiry->toDateString(),
            'exception_expires_on' => $maximum?->toDateString(),
            'requires_approval' => false,
            'requires_reason' => false,
            'follow_up_fee' => null,
        ];

        if ($visit->lessThan($original)
            || ($policy->same_doctor_required && $originalDoctorId !== $doctorId)
            || ($policy->same_department_required && $originalDepartmentId !== $departmentId)) {
            return $result;
        }

        if ($visit->lessThanOrEqualTo($expiry)) {
            return [...$result, 'eligible' => true, 'status' => 'standard_follow_up', 'follow_up_fee' => ConsultationPolicy::FOLLOW_UP_FEE];
        }

        if (!$policy->allowsExpiredFollowUp($original, $visit)) {
            return $result;
        }

        $result['requires_approval'] = $policy->expired_follow_up_requires_approval;
        $result['requires_reason'] = $policy->require_expired_follow_up_reason;
        if ($result['requires_reason'] && trim($reason ?? '') === '') {
            return [...$result, 'status' => 'reason_required'];
        }
        if ($result['requires_approval'] && !$approvalGranted) {
            return [...$result, 'status' => 'approval_required'];
        }

        return [...$result, 'eligible' => true, 'status' => 'expired_follow_up', 'follow_up_fee' => ConsultationPolicy::FOLLOW_UP_FEE];
    }
}
