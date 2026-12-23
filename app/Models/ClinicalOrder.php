<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ClinicalOrder extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['details' => 'array', 'completed_at' => 'datetime', 'version' => 'integer', 'inpatient_admission_id' => 'integer'];
    public function inpatientAdmission() { return $this->belongsTo(InpatientAdmission::class); }
    public function patient() { return $this->belongsTo(Patient::class); }
    public function consultation() { return $this->belongsTo(Consultation::class); }
    public function doctor() { return $this->belongsTo(Doctor::class); }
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
