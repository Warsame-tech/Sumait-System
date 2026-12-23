<?php

namespace App\Services\Inpatient;

use App\Models\InpatientAdmission;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AdmissionStaySummary
{
    public function __construct(private RoomChargeCalculator $calculator) {}

    public function summarize(InpatientAdmission $admission, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now(config('app.timezone'));
        $admission->loadMissing('bedAssignments');
        $lastRelease = $admission->bedAssignments->isNotEmpty() && $admission->bedAssignments->every(fn ($assignment) => $assignment->released_at !== null)
            ? $admission->bedAssignments->max('released_at') : null;
        $end = $admission->status === 'active' ? $asOf : ($admission->discharged_at ?? $admission->cancelled_at ?? $lastRelease);
        if ($end && $end->gt($asOf)) {
            $end = $asOf;
        }
        $seconds = $end ? $end->getTimestamp() - $admission->admission_date->getTimestamp() : null;
        $complete = $seconds !== null && $seconds >= 0 && $admission->bedAssignments->isNotEmpty();
        $total = BigDecimal::zero();
        $rows = [];
        foreach ($admission->bedAssignments as $assignment) {
            $assignmentEnd = $assignment->released_at ?? $end;
            if ($end && $assignmentEnd && $assignmentEnd->gt($end)) {
                $assignmentEnd = $end;
            }
            $elapsed = $assignmentEnd ? $assignmentEnd->getTimestamp() - $assignment->assigned_at->getTimestamp() : null;
            $estimate = null;
            if ($elapsed !== null && $elapsed >= 0) {
                // Clamp a closed stay/as-of calculation without changing immutable saved history.
                $calculation = clone $assignment;
                $calculation->released_at = $assignmentEnd;
                try {
                    $estimate = $this->calculator->calculate($calculation, $assignmentEnd);
                } catch (HttpException $error) {
                    if ($error->getStatusCode() !== 422) {
                        throw $error;
                    }
                }
            }
            $amount = $estimate['amount'] ?? null;
            if ($amount === null) {
                $complete = false;
            } else {
                $total = $total->plus($amount);
            }
            $rows[] = ['assignment' => $assignment, 'until' => $assignmentEnd, 'duration' => $this->duration($elapsed),
                'amount' => $amount, 'estimate' => $estimate];
        }

        return ['until' => $end, 'as_of' => $asOf, 'duration' => $this->duration($seconds), 'assignments' => $rows,
            'amount' => $complete ? (string) $total->toScale(2, RoundingMode::HALF_UP) : null];
    }

    private function duration(?int $seconds): ?array
    {
        if ($seconds === null || $seconds < 0) {
            return null;
        }

        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $parts = [];
        if ($days) {
            $parts[] = $days.' '.($days === 1 ? 'day' : 'days');
        }
        if ($hours) {
            $parts[] = $hours.' '.($hours === 1 ? 'hour' : 'hours');
        }
        if ($minutes) {
            $parts[] = $minutes.' '.($minutes === 1 ? 'minute' : 'minutes');
        }

        return ['days' => (string) BigDecimal::of($seconds)->dividedBy(86400, 3, RoundingMode::HALF_UP),
            'label' => $parts ? implode(' ', $parts) : 'Less than 1 minute'];
    }
}
