<?php

namespace App\Services\Inpatient;

use App\Models\InpatientBedAssignment;
use Brick\Math\BigDecimal as D;
use Brick\Math\RoundingMode as R;
use Carbon\CarbonImmutable;

class RoomChargeCalculator
{
    public function calculate(InpatientBedAssignment $assignment, ?CarbonImmutable $until = null): array
    {
        $end = $assignment->released_at ?? $until ?? CarbonImmutable::now(config('app.timezone'));
        $seconds = $end->getTimestamp() - $assignment->assigned_at->getTimestamp();
        abort_if($seconds < 0, 422, 'The calculation end must not precede the bed assignment.');
        $result = ['elapsed_hours' => (string) D::of($seconds)->dividedBy(3600, 3, R::HALF_UP), 'billing_basis' => $assignment->billing_basis,
            'completed_cycles' => 0, 'remaining_hours' => null, 'rule_applied' => null, 'charge_percentage' => null,
            'amount' => null, 'estimate_only' => true, 'message' => 'No charging policy configured for this assignment.'];
        $policy = $assignment->charging_policy_snapshot;
        if (! $policy) {
            return $result;
        }
        $cycleSeconds = $policy['billing_cycle_hours'] * 3600;
        $cycles = intdiv($seconds, $cycleSeconds);
        $remainder = $seconds % $cycleSeconds;
        $rules = $policy['rules'];
        $cycleRule = $rules[count($rules) - 1];
        $applied = null;
        if ($remainder > 0) {
            foreach ($rules as $rule) {
                if (D::of($remainder)->isGreaterThanOrEqualTo(D::of($rule['from_hour'])->multipliedBy(3600))
                    && D::of($remainder)->isLessThan(D::of($rule['to_hour'])->multipliedBy(3600))) {
                    $applied = $rule;
                    break;
                }
            }
            abort_unless($applied, 422, 'The snapshotted charging policy does not cover this duration.');
        }
        $percentage = D::of($cycleRule['charge_percentage'])->multipliedBy($cycles)->plus($applied['charge_percentage'] ?? 0);
        $result['completed_cycles'] = $cycles;
        $result['remaining_hours'] = (string) D::of($remainder)->dividedBy(3600, 3, R::HALF_UP);
        $result['rule_applied'] = $applied ?? ($cycles ? $cycleRule : null);
        $result['charge_percentage'] = (string) $percentage;
        // One accommodation rate per assignment: never multiply a per-room rate by physical bed capacity.
        $result['amount'] = (string) D::of($assignment->room_base_rate)->multipliedBy($percentage)->dividedBy(100, 2, R::HALF_UP);
        $result['message'] = 'Accommodation estimate only; no bill or accounting journal has been posted.';

        return $result;
    }
}
