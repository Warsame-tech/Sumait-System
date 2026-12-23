<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ClinicalNote extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['document' => 'array', 'finalized_at' => 'datetime', 'version' => 'integer'];
    public function consultation() { return $this->belongsTo(Consultation::class); }
    public function inpatientAdmission() { return $this->hasOne(InpatientAdmission::class, 'clinical_note_id'); }
}
