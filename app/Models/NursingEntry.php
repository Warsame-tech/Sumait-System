<?php
namespace App\Models;

class NursingEntry extends InpatientRecord
{
    protected $casts = ['content' => 'array', 'recorded_at' => 'immutable_datetime'];
    public function author() { return $this->belongsTo(User::class, 'created_by'); }
    protected static function booted(): void
    {
        parent::booted();
        static::updating(fn () => throw new \DomainException('Signed nursing entries cannot be changed. Add a correction.'));
    }
}
