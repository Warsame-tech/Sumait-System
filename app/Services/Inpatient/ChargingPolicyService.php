<?php

namespace App\Services\Inpatient;

use App\Models\RoomChargingPolicy;
use App\Models\User;
use Brick\Math\BigDecimal as D;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChargingPolicyService
{
    public function save(User $user, array $input, ?RoomChargingPolicy $existing = null): RoomChargingPolicy
    {
        InpatientAccess::authorize($user, 'policies', $existing ? 'can_edit' : 'can_create');
        $d = Validator::make($input, [
            'code' => ['required', 'string', 'max:40', Rule::unique('room_charging_policies')->ignore($existing?->id)],
            'name' => 'required|string|max:150', 'description' => 'nullable|string|max:5000',
            'billing_cycle_hours' => 'required|integer|min:1|max:8760', 'cycle_handling' => 'required|in:repeat_rules',
            'status' => 'required|in:active,inactive', 'effective_from' => 'nullable|date_format:Y-m-d',
            'effective_to' => 'nullable|date_format:Y-m-d',
            'rules' => 'required|array|min:1|max:100', 'rules.*.from_hour' => 'required|numeric|min:0|decimal:0,3',
            'rules.*.to_hour' => 'required|numeric|gt:0|decimal:0,3', 'rules.*.charge_percentage' => 'required|numeric|between:0,100|decimal:0,3',
        ])->validate();
        if (! empty($d['effective_from']) && ! empty($d['effective_to']) && $d['effective_to'] < $d['effective_from']) {
            throw ValidationException::withMessages(['effective_to' => 'The effective end must be on or after the start date.']);
        }
        $rules = $d['rules'];
        usort($rules, fn ($a, $b) => D::of($a['from_hour'])->compareTo(D::of($b['from_hour'])));
        $end = D::zero();
        foreach ($rules as $rule) {
            if (! D::of($rule['from_hour'])->isEqualTo($end) || ! D::of($rule['to_hour'])->isGreaterThan($end) || D::of($rule['to_hour'])->isGreaterThan($d['billing_cycle_hours'])) {
                throw ValidationException::withMessages(['rules' => 'Hourly rules must cover the entire cycle from 0 without gaps, overlaps or duplicate ranges.']);
            }
            $end = D::of($rule['to_hour']);
        }
        if (! $end->isEqualTo($d['billing_cycle_hours'])) {
            throw ValidationException::withMessages(['rules' => 'The last rule must end at the billing cycle hour.']);
        }

        return DB::transaction(function () use ($user, $d, $rules, $existing) {
            $policy = $existing ? RoomChargingPolicy::whereKey($existing->id)->lockForUpdate()->firstOrFail() : new RoomChargingPolicy(['created_by' => $user->id]);
            $data = $d;
            unset($data['rules']);
            $policy->fill($data + ['updated_by' => $user->id])->save();
            // Assignments retain the complete policy snapshot; edits affect future assignments only.
            $policy->rules()->delete();
            foreach ($rules as $i => $rule) {
                $policy->rules()->create($rule + ['sort_order' => $i + 1]);
            }
            InpatientAccess::audit($user, 'policy_saved', $policy, ['code' => $policy->code, 'rules' => $rules, 'billing_cycle_hours' => $policy->billing_cycle_hours]);

            return $policy->load('rules');
        }, 3);
    }
}
