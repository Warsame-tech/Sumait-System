<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiometricAttendanceLog extends Model
{
    public $timestamps = false;
    protected $guarded = ['id'];
    public function employee() { return $this->belongsTo(Employee::class); }
}
