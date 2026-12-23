<?php

namespace App\Models;

class Bed extends InpatientRecord
{
    public function room()
    {
        return $this->belongsTo(Room::class);
    }

    public function assignments()
    {
        return $this->hasMany(InpatientBedAssignment::class);
    }

    public function currentAssignment()
    {
        return $this->hasOne(InpatientBedAssignment::class)->whereNull('released_at');
    }
}
