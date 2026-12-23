<?php

namespace App\Services\Inpatient;

use App\Models\Bed;
use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class RoomManagementService
{
    public function saveRoom(User $user, array $input, ?Room $existing = null): Room
    {
        InpatientAccess::authorize($user, 'rooms', $existing ? 'can_edit' : 'can_create');
        $input['exclusive_occupancy'] ??= $existing?->exclusive_occupancy ?? (($input['room_type'] ?? '') === 'vip');
        $d = Validator::make($input, [
            'room_code' => ['required', 'string', 'max:40', Rule::unique('rooms')->ignore($existing?->id)],
            'room_number' => ['required', 'string', 'max:40', Rule::unique('rooms')->ignore($existing?->id)],
            'room_name' => 'nullable|string|max:120', 'room_type' => 'required|in:shared,double,vip',
            'maximum_beds' => 'required|integer|min:1|max:1000', 'billing_basis' => 'required|in:per_bed,per_room',
            'base_rate' => 'required|numeric|min:0|max:9999999999.99|decimal:0,2',
            'charging_policy_id' => 'nullable|integer|exists:room_charging_policies,id',
            'exclusive_occupancy' => 'required|boolean', 'status' => 'required|in:active,maintenance,blocked,inactive', 'notes' => 'nullable|string|max:5000',
        ])->validate();

        return DB::transaction(function () use ($user, $d, $existing) {
            $room = $existing ? Room::whereKey($existing->id)->lockForUpdate()->firstOrFail() : new Room(['created_by' => $user->id]);
            if ($room->exists) {
                abort_if($room->beds()->count() > $d['maximum_beds'], 422, "Maximum bed capacity cannot be lower than the room's current number of beds.");
                $occupied = $room->assignments()->whereNull('released_at')->count();
                abort_if($occupied > 0 && $d['status'] !== 'active', 422, 'Transfer current patients before changing the room operational status.');
                abort_if($occupied > 1 && $d['exclusive_occupancy'], 422, 'Exclusive occupancy cannot be enabled while multiple patients occupy the room.');
                abort_if($occupied > 0 && (bool) $d['exclusive_occupancy'] !== $room->exclusive_occupancy, 422, 'Resolve current assignments before changing room exclusivity.');
            }
            $room->fill($d + ['updated_by' => $user->id])->save();
            InpatientAccess::audit($user, 'room_saved', $room, $d);

            return $room;
        }, 3);
    }

    public function saveBed(User $user, Room $hint, array $input, ?Bed $existing = null): Bed
    {
        InpatientAccess::authorize($user, 'rooms', $existing ? 'can_edit' : 'can_create');
        $d = Validator::make($input, [
            'bed_code' => ['required', 'string', 'max:40', Rule::unique('beds')->ignore($existing?->id)],
            'bed_number' => ['required', 'string', 'max:40', Rule::unique('beds')->where('room_id', $hint->id)->ignore($existing?->id)],
            'status' => 'required|in:available,maintenance,blocked,inactive', 'notes' => 'nullable|string|max:5000',
        ])->validate();

        return DB::transaction(function () use ($user, $hint, $d, $existing) {
            $room = Room::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            if ($existing) {
                $bed = Bed::whereKey($existing->id)->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
                abort_if($bed->status === 'occupied' || $bed->currentAssignment()->exists(), 422, 'Occupied beds can only be released through a controlled transfer or future discharge.');
            } else {
                abort_unless($room->status === 'active', 422, 'Activate the room before configuring additional beds.');
                abort_if($room->beds()->count() >= $room->maximum_beds, 422, 'This room has reached its maximum bed capacity of '.$room->maximum_beds.'.');
                $bed = new Bed(['room_id' => $room->id, 'created_by' => $user->id]);
            }
            $bed->fill($d + ['updated_by' => $user->id])->save();
            InpatientAccess::audit($user, 'bed_saved', $bed, $d);

            return $bed;
        }, 3);
    }
}
