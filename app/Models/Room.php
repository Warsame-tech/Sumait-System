<?php

namespace App\Models;

class Room extends InpatientRecord
{
    protected $casts = ['maximum_beds' => 'integer', 'base_rate' => 'decimal:2', 'exclusive_occupancy' => 'boolean'];

    public function beds()
    {
        return $this->hasMany(Bed::class);
    }

    public function policy()
    {
        return $this->belongsTo(RoomChargingPolicy::class, 'charging_policy_id');
    }

    public function assignments()
    {
        return $this->hasMany(InpatientBedAssignment::class);
    }
}
