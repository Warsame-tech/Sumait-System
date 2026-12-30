<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pathology → Injections master, used at Sample Collection. */
class LabInjection extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
}
