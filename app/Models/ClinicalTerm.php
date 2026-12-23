<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicalTerm extends Model
{
    public const KINDS = ['symptom'=>'Symptom Master', 'physical_examination'=>'Physical Examination Master', 'diagnosis'=>'Diagnosis Master'];
    protected $guarded = ['id'];
    protected $casts = ['is_active'=>'boolean', 'sort_order'=>'integer'];

    public static function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)));
    }
}
