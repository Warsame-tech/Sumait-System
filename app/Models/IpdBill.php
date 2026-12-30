<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Working IPD bill of one admission (discounts and added services; charges are read live). */
class IpdBill extends Model
{
    protected $fillable = ['inpatient_admission_id', 'version', 'discount_reason', 'created_by', 'updated_by'];
    protected $casts = ['version' => 'integer'];

    public function admission() { return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id'); }
    public function lines() { return $this->hasMany(IpdBillLine::class); }
    public function editor() { return $this->belongsTo(User::class, 'updated_by'); }
}
