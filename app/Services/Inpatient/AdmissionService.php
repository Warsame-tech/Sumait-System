<?php

namespace App\Services\Inpatient;

use App\Models\Bed;
use App\Models\ClinicalNote;
use App\Models\Consultation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\InpatientAdmission;
use App\Models\InpatientBedAssignment;
use App\Models\Patient;
use App\Models\Room;
use App\Models\RoomChargingPolicy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class AdmissionService
{
    public function admit(User $user, ?ClinicalNote $hint, array $input, ?int $patientId = null): InpatientAdmission
    {
        InpatientAccess::authorize($user, 'current', 'can_create');
        $d = Validator::make($input, [
            'request_key' => 'required|uuid', 'room_id' => 'required|integer|exists:rooms,id', 'bed_id' => 'required|integer|exists:beds,id',
            'admission_date' => 'required|date|before_or_equal:now', 'attending_doctor_id' => 'required|integer|exists:doctors,id',
            'secondary_doctor_id' => 'nullable|integer|exists:doctors,id|different:attending_doctor_id',
            'department_id' => 'required|integer|exists:departments,id', 'admission_type' => 'required|in:direct,referral,planned,emergency', 'notes' => 'nullable|string|max:5000',
            'admission_reason' => [$hint ? 'nullable' : 'required', 'string', 'max:5000'],
            'priority' => [$hint ? 'nullable' : 'required', 'in:routine,urgent,emergency'],
            'billing_room_id' => 'nullable|integer|exists:rooms,id', 'billing_override_reason' => 'nullable|string|max:1000',
        ], [], ['attending_doctor_id' => 'primary doctor', 'secondary_doctor_id' => 'secondary doctor'])->validate();

        return DB::transaction(function () use ($user, $hint, $d, $patientId, $input) {
            $visit = $hint ? Consultation::findOrFail($hint->consultation_id) : null;
            abort_unless($visit || $patientId, 422, 'Select the patient to admit.');
            $patient = Patient::whereKey($patientId ?? $visit->patient_id)->lockForUpdate()->firstOrFail();
            $visit = $visit ? Consultation::whereKey($visit->id)->lockForUpdate()->firstOrFail() : null;
            $note = $hint ? ClinicalNote::whereKey($hint->id)->lockForUpdate()->firstOrFail() : null;
            if ($note) {
                abort_unless($visit->patient_id === $patient->id && $note->consultation_id === $visit->id, 422, 'Select an admission referral belonging to this patient.');
            }
            $replay = InpatientAdmission::where('request_key', $d['request_key'])->lockForUpdate()->first();
            if ($replay) {
                abort_unless($replay->patient_id === $patient->id && $replay->clinical_note_id === $note?->id && $replay->admitted_by === $user->id, 409);

                return $replay;
            }
            abort_unless($patient->is_active, 422, 'Activate this patient before admission.');
            if ($note) {
                abort_unless($visit->status !== 'cancelled' && $note->finalized_at && ($note->document['refer_admission'] ?? false), 422, 'This finalized doctor referral is no longer available for admission.');
                abort_if(InpatientAdmission::where('clinical_note_id', $note->id)->lockForUpdate()->first(), 422, 'This referral has already been admitted.');
            } else {
                abort_if($d['admission_type'] === 'referral', 422, 'Select a doctor referral or choose a direct admission type.');
            }
            $active = InpatientAdmission::where('patient_id', $patient->id)->where('status', 'active')->lockForUpdate()->first();
            abort_if($active, 422, 'This patient already has an active inpatient admission: '.($active?->admission_number ?? '').'.');
            abort_unless(Department::admission()->whereKey($d['department_id'])->exists(), 422, 'Select an active admission department.');
            abort_unless(Doctor::whereKey($d['attending_doctor_id'])->where('is_active', true)
                ->whereHas('employee', fn ($q) => $q->active()->where('department_id', $d['department_id']))->exists(),
                422, 'Select an active primary doctor assigned to the selected department.');
            if (! empty($d['secondary_doctor_id'])) {
                abort_unless(Doctor::whereKey($d['secondary_doctor_id'])->where('is_active', true)
                    ->whereHas('employee', fn ($q) => $q->active()->where('department_id', $d['department_id']))->exists(),
                    422, 'Select an active secondary doctor assigned to the selected department.');
            }
            $reason = trim($note ? ($note->document['admission_reason'] ?? '') : $d['admission_reason']);
            $priority = $note ? ($note->document['priority'] ?? 'routine') : $d['priority'];
            abort_unless($reason !== '' && in_array($priority, ['routine', 'urgent', 'emergency'], true), 422, 'The doctor referral needs an admission reason and valid priority.');
            $at = CarbonImmutable::parse($d['admission_date'], config('app.timezone'));
            abort_if($note && $at->lt($note->created_at), 422, 'Admission cannot precede the referral creation time.');
            $lockedRooms = Room::whereIn('id', [$d['room_id'], $d['billing_room_id'] ?? $d['room_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $room = $lockedRooms->get((int) $d['room_id']);
            $billingRoom = $lockedRooms->get((int) ($d['billing_room_id'] ?? $d['room_id']));
            abort_unless($room && $billingRoom && $billingRoom->status === 'active', 422, 'Select an active billing room.');
            if ($billingRoom->id !== $room->id) {
                InpatientAccess::authorize($user, 'current', 'can_approve');
                abort_if(trim($d['billing_override_reason'] ?? '') === '', 422, 'Enter the reason for using a different billing room rate.');
            }
            $bed = Bed::whereKey($d['bed_id'])->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
            $this->available($room, $bed);
            $this->policySnapshot($room, $at);
            $snapshot = $this->policySnapshot($billingRoom, $at);
            $details = app(AdmissionDetails::class)->capture($input, (int) $d['department_id'], (int) $d['attending_doctor_id'], ! empty($d['secondary_doctor_id']) ? (int) $d['secondary_doctor_id'] : null);
            $details = ($details ?? []) + ['billing_room' => ['id' => $billingRoom->id, 'number' => $billingRoom->room_number, 'code' => $billingRoom->room_code,
                'base_rate' => $billingRoom->base_rate, 'billing_basis' => $billingRoom->billing_basis, 'override_reason' => $billingRoom->id !== $room->id ? trim($d['billing_override_reason']) : null],
                'authorized_by' => ['id' => $user->id, 'name' => $user->username]];
            // A selected clinical referral remains the authoritative referrer.
            if ($note) {
                $details['referred_by'] = $visit->doctor?->employee?->full_name;
            }
            $admission = InpatientAdmission::create([
                'request_key' => $d['request_key'], 'admission_number' => 'TMP-'.Str::uuid(), 'patient_id' => $patient->id, 'active_patient_id' => $patient->id,
                'clinical_note_id' => $note?->id, 'consultation_id' => $visit?->id, 'referring_doctor_id' => $visit?->doctor_id,
                'department_id' => $d['department_id'], 'attending_doctor_id' => $d['attending_doctor_id'], 'admission_date' => $at,
                'secondary_doctor_id' => $d['secondary_doctor_id'] ?? null,
                'intake_details' => $details,
                'admission_type' => $d['admission_type'], 'priority' => $priority, 'admission_reason' => $reason, 'status' => 'active', 'notes' => $d['notes'] ?? null,
                'referral_snapshot' => $note ? ['clinical_note_id' => $note->id, 'version' => $note->version, 'referral_date' => $note->finalized_at->toIso8601String(),
                    'department_id' => $note->document['department_id'] ?? null, 'referring_doctor_id' => $visit->doctor_id,
                    'requested_doctor_id' => $note->document['referral_doctor_id'] ?? null, 'reason' => $reason, 'priority' => $priority] : null,
                'admitted_by' => $user->id, 'created_by' => $user->id, 'updated_by' => $user->id,
            ]);
            $admission->update(['admission_number' => sprintf('ADM-%04d-%05d', $at->year, $admission->id)]);
            $this->assign($user, $admission, $room, $bed, $at, $snapshot, 'admission', $d['request_key'], billingRoom: $billingRoom);
            app(AdmissionDeposit::class)->collect($user, $admission, $input);
            InpatientAccess::audit($user, 'admitted', $admission, ['admission_number' => $admission->admission_number, 'clinical_note_id' => $note?->id, 'room_id' => $room->id, 'bed_id' => $bed->id]);

            return $admission;
        }, 3);
    }

    public function transfer(User $user, InpatientAdmission $hint, array $input): InpatientBedAssignment
    {
        InpatientAccess::authorize($user, 'current', 'can_edit');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'room_id' => 'required|integer|exists:rooms,id', 'bed_id' => 'required|integer|exists:beds,id',
            'assigned_at' => 'required|date|before_or_equal:now', 'transfer_reason' => 'required|string|min:3|max:2000',
            'billing_room_id' => 'nullable|integer|exists:rooms,id', 'billing_override_reason' => 'nullable|string|max:1000'])->validate();

        return DB::transaction(function () use ($user, $hint, $d) {
            $admission = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $replay = InpatientBedAssignment::where('request_key', $d['request_key'])->lockForUpdate()->first();
            if ($replay) {
                abort_unless($replay->inpatient_admission_id === $admission->id && $replay->assigned_by === $user->id, 409);

                return $replay;
            }
            abort_unless($admission->status === 'active', 422, 'Only active inpatients can be transferred.');
            $old = $admission->currentBedAssignment()->lockForUpdate()->firstOrFail();
            abort_if((int) $d['bed_id'] === $old->bed_id, 422, 'Select a different bed.');
            $at = CarbonImmutable::parse($d['assigned_at'], config('app.timezone'));
            abort_if($at->lt($old->assigned_at), 422, 'Transfer cannot precede the current bed assignment.');
            // Consistent room/bed order serializes capacity and exclusivity, including same-room transfers.
            $billingId = (int) ($d['billing_room_id'] ?? $d['room_id']);
            $rooms = Room::whereIn('id', array_unique([$old->room_id, $d['room_id'], $billingId]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $beds = Bed::whereIn('id', [$old->bed_id, $d['bed_id']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $room = $rooms->get((int) $d['room_id']);
            $bed = $beds->get((int) $d['bed_id']);
            abort_unless($room && $bed && $bed->room_id === $room->id, 422, 'Choose a bed belonging to the selected room.');
            $this->available($room, $bed, $admission->id);
            // Billing Ward: the room rate charged from now on. A rate other than the new room's needs approval and a reason, as at admission.
            $billingRoom = $rooms->get($billingId);
            abort_unless($billingRoom && $billingRoom->status === 'active', 422, 'Select an active billing ward.');
            if ($billingRoom->id !== $room->id) {
                InpatientAccess::authorize($user, 'current', 'can_approve');
                abort_if(trim($d['billing_override_reason'] ?? '') === '', 422, 'Enter the reason for using a different billing ward rate.');
            }
            $this->policySnapshot($room, $at);
            $snapshot = $this->policySnapshot($billingRoom, $at);
            $old->update(['released_at' => $at, 'released_by' => $user->id, 'active_bed_id' => null, 'active_admission_id' => null, 'exclusive_room_id' => null]);
            $beds[$old->bed_id]->update(['status' => 'available', 'updated_by' => $user->id]);
            $reason = $d['transfer_reason'].($billingRoom->id !== $room->id ? ' · Billing ward '.$billingRoom->room_code.': '.trim($d['billing_override_reason']) : '');
            $next = $this->assign($user, $admission, $room, $bed, $at, $snapshot, 'transfer', $d['request_key'], $reason, $billingRoom);
            InpatientAccess::audit($user, 'bed_transferred', $admission, ['old_assignment_id' => $old->id, 'new_assignment_id' => $next->id, 'reason' => $d['transfer_reason'],
                'billing_room_id' => $billingRoom->id, 'billing_override_reason' => $billingRoom->id !== $room->id ? trim($d['billing_override_reason']) : null]);

            return $next;
        }, 3);
    }

    private function available(Room $room, Bed $bed, ?int $admissionId = null): void
    {
        abort_unless($room->status === 'active', 422, 'Selected room is not active.');
        abort_unless($bed->status === 'available' && ! $bed->currentAssignment()->lockForUpdate()->first(), 422, 'Selected bed is no longer available. Please choose another bed.');
        abort_if($room->beds()->count() > $room->maximum_beds, 422, 'Room configuration exceeds maximum bed capacity.');
        abort_if($room->exclusive_occupancy && $room->assignments()->whereNull('released_at')->when($admissionId, fn ($q) => $q->where('inpatient_admission_id', '!=', $admissionId))->lockForUpdate()->first(), 422, 'This room is configured for exclusive occupancy and is currently in use.');
    }

    private function policySnapshot(Room $room, CarbonImmutable $at): ?array
    {
        if (! $room->charging_policy_id) {
            return null;
        }
        $policy = RoomChargingPolicy::whereKey($room->charging_policy_id)->lockForUpdate()->firstOrFail();
        abort_unless($policy->status === 'active' && (! $policy->effective_from || $at->toDateString() >= $policy->effective_from->toDateString())
            && (! $policy->effective_to || $at->toDateString() <= $policy->effective_to->toDateString()), 422, 'The room charging policy is not effective at this assignment time.');
        $rules = $policy->rules()->lockForUpdate()->get(['from_hour', 'to_hour', 'charge_percentage', 'sort_order']);
        abort_if($rules->isEmpty(), 422, 'Configure charging rules before using this room policy.');

        return ['id' => $policy->id, 'code' => $policy->code, 'name' => $policy->name, 'version_at' => $policy->updated_at->toIso8601String(),
            'billing_cycle_hours' => $policy->billing_cycle_hours, 'cycle_handling' => $policy->cycle_handling, 'rules' => $rules->toArray()];
    }

    private function assign(User $user, InpatientAdmission $admission, Room $room, Bed $bed, CarbonImmutable $at, ?array $policy, string $type, string $key, ?string $reason = null, ?Room $billingRoom = null): InpatientBedAssignment
    {
        $billingRoom ??= $room;
        $assignment = InpatientBedAssignment::create(['request_key' => $key, 'inpatient_admission_id' => $admission->id, 'room_id' => $room->id, 'bed_id' => $bed->id,
            'active_bed_id' => $bed->id, 'active_admission_id' => $admission->id, 'exclusive_room_id' => $room->exclusive_occupancy ? $room->id : null,
            'assigned_at' => $at, 'assignment_type' => $type, 'transfer_reason' => $reason, 'room_base_rate' => $billingRoom->base_rate,
            'billing_basis' => $billingRoom->billing_basis, 'charging_policy_id' => $billingRoom->charging_policy_id, 'charging_policy_snapshot' => $policy,
            'accommodation_snapshot' => ['room_code' => $room->room_code, 'room_number' => $room->room_number, 'room_name' => $room->room_name,
                'room_type' => $room->room_type, 'maximum_beds' => $room->maximum_beds, 'exclusive_occupancy' => $room->exclusive_occupancy,
                'bed_code' => $bed->bed_code, 'bed_number' => $bed->bed_number,
                'billing_room_code' => $billingRoom->room_code, 'billing_room_number' => $billingRoom->room_number], 'assigned_by' => $user->id]);
        $bed->update(['status' => 'occupied', 'updated_by' => $user->id]);

        return $assignment;
    }
}
