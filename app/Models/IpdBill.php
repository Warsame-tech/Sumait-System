<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** IPD bill of one admission: discounts and added services (charges are read live) until Discharge Approval finalizes it. */
class IpdBill extends Model
{
    protected $fillable = ['inpatient_admission_id', 'version', 'status', 'discount_reason', 'finalized_at', 'finalized_by', 'final_journal_id', 'final_snapshot', 'created_by', 'updated_by'];
    protected $casts = ['version' => 'integer', 'finalized_at' => 'immutable_datetime', 'final_snapshot' => 'array'];

    public function admission() { return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id'); }
    public function lines() { return $this->hasMany(IpdBillLine::class); }
    public function editor() { return $this->belongsTo(User::class, 'updated_by'); }
    public function finalizer() { return $this->belongsTo(User::class, 'finalized_by'); }
    public function finalJournal() { return $this->belongsTo(JournalEntry::class, 'final_journal_id'); }
    public function isFinal(): bool { return $this->status === 'finalized'; }
}
