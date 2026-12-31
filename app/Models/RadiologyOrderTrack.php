<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Where one radiology order is in the Radiology workflow (confirm, report, approval). */
class RadiologyOrderTrack extends Model
{
    public const STAGES = ['initial' => 'Initial', 'confirmed' => 'Pending', 'resulted' => 'Result Entered', 'approved' => 'Approved', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];
    protected $casts = ['version' => 'integer', 'confirmed_at' => 'immutable_datetime', 'result_at' => 'immutable_datetime',
        'approved_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];

    public function order() { return $this->belongsTo(ClinicalOrder::class, 'clinical_order_id'); }
    public function confirmer() { return $this->belongsTo(User::class, 'confirmed_by'); }
    public function reporter() { return $this->belongsTo(User::class, 'result_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
}
