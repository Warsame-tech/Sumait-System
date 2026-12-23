<?php

namespace App\Services\Inpatient;

use App\Models\InpatientAdmission;
use App\Models\Patient;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PatientServiceAccess
{
    public function activeAdmission(Patient $patient, bool $lock = false): ?InpatientAdmission
    {
        // Consultation/OPD also run on installations without the optional inpatient module.
        if (!Schema::hasTable('inpatient_admissions')) return null;

        return $patient->activeInpatientAdmission()->when($lock, fn ($q) => $q->lockForUpdate())->first();
    }

    public function assertOutpatientAvailable(Patient $patient, bool $lock = false): void
    {
        $admission = $this->activeAdmission($patient, $lock);
        if ($admission) {
            throw ValidationException::withMessages(['patient_id' => 'This patient is currently admitted ('.$admission->admission_number.'). Consultation and OPD Services are unavailable until the inpatient admission ends.']);
        }
    }

    public function assertUpdateAvailable(Patient $patient, bool $lock = false): void
    {
        $admission = $this->activeAdmission($patient, $lock);
        if ($admission) {
            throw ValidationException::withMessages(['patient_id' => 'Patient Update is unavailable while this patient is admitted ('.$admission->admission_number.').']);
        }
    }
}
