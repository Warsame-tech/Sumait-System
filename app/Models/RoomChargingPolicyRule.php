<?php

namespace App\Models;

class RoomChargingPolicyRule extends InpatientRecord
{
    protected $casts = ['from_hour' => 'decimal:3', 'to_hour' => 'decimal:3', 'charge_percentage' => 'decimal:3'];

    public function policy()
    {
        return $this->belongsTo(RoomChargingPolicy::class, 'room_charging_policy_id');
    }
}
