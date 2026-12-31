<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ClinicalOrder extends Model
{
    /** Display name of every order kind. */
    public const LABELS = ['laboratory' => 'Pathology', 'radiology' => 'Radiology', 'ot_procedure' => 'OT Procedure', 'procedure' => 'Bed Procedure',
        'ipd_package' => 'Package (IPD)', 'other_charge' => 'Other Charges', 'doctor_visit' => 'Doctors Visit / Consultation', 'prescription' => 'Pharmacy'];
    /** Reference prefix per kind (existing LAB/RAD/PRO/PRE prefixes are preserved). */
    public const PREFIXES = ['laboratory' => 'LAB', 'radiology' => 'RAD', 'procedure' => 'PRO', 'prescription' => 'PRE',
        'ot_procedure' => 'OTP', 'ipd_package' => 'PKG', 'other_charge' => 'OTH', 'doctor_visit' => 'DRV'];
    /** Which order queue (Clinical menu page) handles each kind. Service masters share the Procedure Orders queue. */
    public const QUEUES = ['laboratory' => ['laboratory'], 'radiology' => ['radiology'], 'prescription' => ['prescription'],
        'procedure' => ['procedure', 'ot_procedure', 'ipd_package', 'other_charge', 'doctor_visit']];

    public static function prefix(string $kind): string
    {
        return self::PREFIXES[$kind] ?? strtoupper(substr($kind, 0, 3));
    }

    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'completed_at' => 'datetime', 'version' => 'integer', 'inpatient_admission_id' => 'integer'];
    public function inpatientAdmission() { return $this->belongsTo(InpatientAdmission::class); }
    public function patient() { return $this->belongsTo(Patient::class); }
    public function consultation() { return $this->belongsTo(Consultation::class); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
    public function labTrack() { return $this->hasOne(LabOrderTrack::class); }
    public function radiologyTrack() { return $this->hasOne(RadiologyOrderTrack::class); }
    protected static function booted(): void
    {
        static::creating(function ($order) {
            if (!$order->consultation_id && !$order->inpatient_admission_id) throw new \DomainException('A service order requires its consultation or inpatient admission.');
            if (\Illuminate\Support\Facades\Schema::hasColumn('clinical_orders', 'encounter_key')) {
                $order->encounter_key = $order->inpatient_admission_id ? 'admission:'.$order->inpatient_admission_id : 'outpatient';
            }
        });
        static::updating(function ($order) {
            if ($order->isDirty(['inpatient_admission_id', 'encounter_key'])) throw new \DomainException('The original service encounter cannot be changed.');
        });
    }
}
