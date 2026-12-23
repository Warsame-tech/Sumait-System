<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiometricEmployeeMapping extends Model
{
    protected $guarded = ['id'];
    public function scopeExactUserId($query, string $pin)
    {
        // MySQL's default text collation is case insensitive; device identities are not.
        return $query->getConnection()->getDriverName() === 'mysql'
            ? $query->whereRaw('BINARY device_user_id = ?', [$pin])
            : $query->whereRaw('device_user_id COLLATE BINARY = ?', [$pin]);
    }
    public function employee() { return $this->belongsTo(Employee::class); }
}
