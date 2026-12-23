<?php
namespace App\Models;

class NursingServiceRequest extends InpatientRecord
{
    public function items() { return $this->hasMany(NursingServiceItem::class); }
    public function admission() { return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id'); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function author() { return $this->belongsTo(User::class, 'requested_by'); }
}
