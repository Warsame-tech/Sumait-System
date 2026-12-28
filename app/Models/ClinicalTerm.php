<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicalTerm extends Model
{
    /** Clinical documentation terms recorded in the doctor's note. */
    public const KINDS = ['symptom'=>'Symptom Master', 'physical_examination'=>'Physical Examination Master', 'diagnosis'=>'Diagnosis Master'];
    /** Priced inpatient/outpatient service masters that can be requested as orders. */
    public const SERVICE_KINDS = ['procedure'=>'Bed Procedure Master', 'ot_procedure'=>'OT Procedure Master', 'ipd_package'=>'IPD Package Master',
        'other_charge'=>'Other Charges Master', 'doctor_visit'=>'Doctor Visit Master'];
    protected $guarded = ['id'];
    protected $casts = ['is_active'=>'boolean', 'sort_order'=>'integer', 'price'=>'decimal:2'];

    /** Every kind managed on the Clinical Masters page. */
    public static function masterKinds(): array
    {
        return self::KINDS + self::SERVICE_KINDS;
    }

    public static function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    }
}
