<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where one laboratory order is in the Pathology workflow (sample, results, approval). */
class LabOrderTrack extends Model
{
    public const STAGES = ['pending' => 'Initial', 'collected' => 'Collected', 'accepted' => 'Pending', 'rejected' => 'Rejected',
        'resulted' => 'Result Entered', 'approved' => 'Approved', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];
    protected $casts = ['results' => 'array', 'version' => 'integer', 'collected_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime',
        'rejected_at' => 'immutable_datetime', 'result_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];

    public function order() { return $this->belongsTo(ClinicalOrder::class, 'clinical_order_id'); }
    public function sampleType() { return $this->belongsTo(LabSample::class, 'lab_sample_id'); }
    public function injection() { return $this->belongsTo(LabInjection::class, 'lab_injection_id'); }
    public function container() { return $this->belongsTo(LabContainer::class, 'lab_container_id'); }
    public function technician() { return $this->belongsTo(User::class, 'result_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function collector() { return $this->belongsTo(User::class, 'collected_by'); }
}
