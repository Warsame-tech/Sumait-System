<?php

namespace App\Services\Inpatient;

use App\Models\InpatientAdmission;
use App\Models\Patient;
use Illuminate\Support\Facades\Schema;

class AdmissionOrderContext
{
    public function installed(): bool
    {
        return Schema::hasColumn('clinical_orders', 'inpatient_admission_id');
    }

    public function lockPatient(int $patientId): void
    {
        if ($this->installed()) Patient::whereKey($patientId)->lockForUpdate()->firstOrFail();
    }

    /** Caller holds the patient lock, shared with admission creation. */
    public function capture(int $patientId): array
    {
        if (!$this->installed()) return [];
        $admission = InpatientAdmission::where('patient_id', $patientId)->where('status', 'active')->lockForUpdate()->first();

        return ['inpatient_admission_id' => $admission?->id];
    }
}
