<?php

namespace App\Services\Inpatient;

use App\Models\ClinicalTerm;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Employee;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Validated intake snapshots; these never create clinical masters or financial postings. */
class AdmissionDetails
{
    public function capture(array $input, int $departmentId, int $primaryId, ?int $secondaryId): ?array
    {
        if (! array_key_exists('details', $input)) {
            return null;
        }
        $d = Validator::make($input, [
            'details' => 'required|array:classification,third_doctor_id,rmo_doctor_id,supervisor_employee_id,nurse_employee_id,diagnosis_ids,emergency_enabled,emergency_name,emergency_phone,emergency_address,consent_taken,mlc_enabled,mlc_number,mlc_type,billing_category,company_enabled,company_name,company_designation,company_employee_name,company_employee_code,patient_percentage,company_percentage,referred_by,order_of',
            'details.classification' => 'nullable|in:medical,surgical',
            'details.third_doctor_id' => ['nullable', 'integer', 'min:1', Rule::notIn(array_filter([$primaryId, $secondaryId]))],
            'details.rmo_doctor_id' => 'nullable|integer|min:1',
            'details.supervisor_employee_id' => 'nullable|integer|min:1', 'details.nurse_employee_id' => 'nullable|integer|min:1',
            'details.diagnosis_ids' => 'nullable|array|max:30', 'details.diagnosis_ids.*' => 'required|integer|min:1|distinct',
            'details.emergency_enabled' => 'required|boolean',
            'details.emergency_name' => 'exclude_unless:details.emergency_enabled,1|required|string|max:180',
            'details.emergency_phone' => 'exclude_unless:details.emergency_enabled,1|required|string|max:40',
            'details.emergency_address' => 'exclude_unless:details.emergency_enabled,1|nullable|string|max:500',
            'details.consent_taken' => 'nullable|boolean',
            'details.mlc_enabled' => 'required|boolean',
            'details.mlc_number' => 'exclude_unless:details.mlc_enabled,1|required|string|max:100',
            'details.mlc_type' => 'exclude_unless:details.mlc_enabled,1|required|string|max:180',
            'details.billing_category' => 'nullable|in:self_pay,company',
            'details.company_enabled' => 'nullable|boolean',
            'details.company_name' => 'exclude_unless:details.company_enabled,1|required|string|max:180',
            'details.company_designation' => 'exclude_unless:details.company_enabled,1|nullable|string|max:180',
            'details.company_employee_name' => 'exclude_unless:details.company_enabled,1|required|string|max:180',
            'details.company_employee_code' => 'exclude_unless:details.company_enabled,1|required|string|max:100',
            'details.patient_percentage' => ['exclude_unless:details.company_enabled,1', 'required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'details.company_percentage' => ['exclude_unless:details.company_enabled,1', 'required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            'details.referred_by' => 'nullable|string|max:180', 'details.order_of' => 'nullable|string|max:180',
        ])->validate()['details'];

        $company = (bool) ($d['company_enabled'] ?? false);
        abort_if(($d['billing_category'] ?? ($company ? 'company' : 'self_pay')) !== ($company ? 'company' : 'self_pay'), 422, 'Company coverage must match the billing category.');
        abort_if($company && Consultation::asCents($d['patient_percentage']) + Consultation::asCents($d['company_percentage']) !== 10000, 422, 'Patient and company contributions must total exactly 100%.');

        $doctor = function ($id, bool $sameDepartment = false) use ($departmentId): ?array {
            if (! $id) {
                return null;
            }
            $record = Doctor::with('employee')->whereKey($id)->where('is_active', true)
                ->whereHas('employee', fn ($q) => $q->active()->when($sameDepartment, fn ($q) => $q->where('department_id', $departmentId)))->first();
            abort_unless($record, 422, $sameDepartment ? 'Select an active third doctor in the selected department.' : 'Select an active RMO doctor.');

            return ['id' => $record->id, 'name' => $record->employee->full_name];
        };
        $employee = function ($id): ?array {
            if (! $id) {
                return null;
            }
            $record = Employee::active()->whereKey($id)->first();
            abort_unless($record, 422, 'Select an active employee for the assigned staff.');

            return ['id' => $record->id, 'name' => $record->full_name, 'employee_no' => $record->employee_no];
        };
        $ids = $d['diagnosis_ids'] ?? [];
        $diagnoses = ClinicalTerm::where('kind', 'diagnosis')->where('is_active', true)->whereIn('id', $ids)->get();
        abort_unless($diagnoses->count() === count($ids), 422, 'Select active entries from the existing Diagnosis Master.');

        return [
            'classification' => $d['classification'] ?? null,
            'third_doctor' => $doctor($d['third_doctor_id'] ?? null, true), 'rmo' => $doctor($d['rmo_doctor_id'] ?? null),
            'supervisor' => $employee($d['supervisor_employee_id'] ?? null), 'nurse' => $employee($d['nurse_employee_id'] ?? null),
            'diagnoses' => $diagnoses->map(fn ($term) => ['id' => $term->id, 'name' => $term->name, 'code' => $term->code])->values()->all(),
            'consent_taken' => isset($d['consent_taken']) ? (bool) $d['consent_taken'] : null,
            'emergency_contact' => $d['emergency_enabled'] ? ['name' => $d['emergency_name'], 'phone' => $d['emergency_phone'], 'address' => $d['emergency_address'] ?? null] : null,
            'mlc' => $d['mlc_enabled'] ? ['number' => $d['mlc_number'], 'type' => $d['mlc_type']] : null,
            'billing_category' => $company ? 'company' : 'self_pay',
            'company' => $company ? ['name' => $d['company_name'], 'designation' => $d['company_designation'] ?? null,
                'employee_name' => $d['company_employee_name'], 'employee_code' => $d['company_employee_code'],
                'patient_percentage' => Consultation::asMoney(Consultation::asCents($d['patient_percentage'])),
                'company_percentage' => Consultation::asMoney(Consultation::asCents($d['company_percentage']))] : null,
            'referred_by' => $d['referred_by'] ?? null, 'order_of' => $d['order_of'] ?? null,
        ];
    }
}
