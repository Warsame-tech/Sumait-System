<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money received from (payment) or paid back to (refund) an inpatient, held as a patient advance until Discharge Approval. */
class IpdBillPayment extends Model
{
    protected $fillable = ['request_key', 'inpatient_admission_id', 'kind', 'amount', 'receipt_account_id', 'reference', 'journal_entry_id', 'created_by'];
    protected $casts = ['amount' => 'decimal:2'];

    public function admission() { return $this->belongsTo(InpatientAdmission::class, 'inpatient_admission_id'); }
    public function account() { return $this->belongsTo(Account::class, 'receipt_account_id'); }
    public function journal() { return $this->belongsTo(JournalEntry::class, 'journal_entry_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
