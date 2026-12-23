<?php
namespace App\Models;

class NursingServiceItem extends InpatientRecord
{
    protected $casts = ['details' => 'array', 'reviewed_at' => 'immutable_datetime'];
    public function request() { return $this->belongsTo(NursingServiceRequest::class, 'nursing_service_request_id'); }
    public function order() { return $this->belongsTo(ClinicalOrder::class, 'clinical_order_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
