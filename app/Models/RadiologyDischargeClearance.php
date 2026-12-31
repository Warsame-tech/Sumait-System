<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Radiology's answer (approved / cancelled) to an inpatient's Discharge Intimation. */
class RadiologyDischargeClearance extends Model
{
    protected $guarded = ['id'];

    public function admission() { return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id'); }
    public function decider() { return $this->belongsTo(User::class, 'decided_by'); }
}
