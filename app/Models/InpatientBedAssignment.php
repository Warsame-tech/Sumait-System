<?php

namespace App\Models;

class InpatientBedAssignment extends InpatientRecord
{
    protected $casts = ['assigned_at' => 'immutable_datetime', 'released_at' => 'immutable_datetime', 'room_base_rate' => 'decimal:2', 'charging_policy_snapshot' => 'array', 'accommodation_snapshot' => 'array'];

    public function admission()
    {
        return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id');
    }

    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function bed()
    {
        return $this->belongsTo(Bed::class);
    }

    protected static function booted(): void
    {
        parent::booted();
        static::updating(function ($record) {
            if ($record->getRawOriginal('released_at') !== null || $record->isDirty(['inpatient_admission_id', 'room_id', 'bed_id', 'assigned_at', 'room_base_rate', 'billing_basis', 'charging_policy_id', 'charging_policy_snapshot', 'accommodation_snapshot', 'assignment_type', 'transfer_reason', 'assigned_by', 'request_key'])) {
                throw new \DomainException('Assignment history and charging snapshots are immutable.');
            }
        });
    }
}
