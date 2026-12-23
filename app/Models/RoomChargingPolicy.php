<?php

namespace App\Models;

class RoomChargingPolicy extends InpatientRecord
{
    protected $casts = ['billing_cycle_hours' => 'integer', 'effective_from' => 'date', 'effective_to' => 'date'];

    public function rules()
    {
        return $this->hasMany(RoomChargingPolicyRule::class)->orderBy('sort_order');
    }
}
