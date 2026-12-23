<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

abstract class InpatientRecord extends Model
{
    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \DomainException('Inpatient history cannot be deleted. Use operational status controls.'));
    }
}
