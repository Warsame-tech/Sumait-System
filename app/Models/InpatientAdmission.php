<?php

namespace App\Models;

class InpatientAdmission extends InpatientRecord
{
    protected $casts = ['referral_snapshot' => 'array', 'intake_details' => 'array', 'deposit_snapshot' => 'array', 'deposit_amount' => 'decimal:2', 'admission_date' => 'immutable_datetime', 'discharged_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];

    public function depositJournal()
    {
        return $this->belongsTo(JournalEntry::class, 'deposit_journal_id');
    }

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor()
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    public function referringDoctor()
    {
        return $this->belongsTo(Doctor::class, 'referring_doctor_id');
    }

    public function secondaryDoctor()
    {
        return $this->belongsTo(Doctor::class, 'secondary_doctor_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function referral()
    {
        return $this->belongsTo(ClinicalNote::class, 'clinical_note_id');
    }

    public function bedAssignments()
    {
        return $this->hasMany(InpatientBedAssignment::class)->orderBy('assigned_at')->orderBy('id');
    }

    public function currentBedAssignment()
    {
        return $this->hasOne(InpatientBedAssignment::class)->whereNull('released_at');
    }

    public function lastBedAssignment()
    {
        return $this->hasOne(InpatientBedAssignment::class)->latestOfMany();
    }

    /** Requested services (nurse or doctor Service Requests) for this admission. */
    public function serviceItems()
    {
        return $this->hasManyThrough(NursingServiceItem::class, NursingServiceRequest::class, 'inpatient_admission_id', 'nursing_service_request_id');
    }
}
