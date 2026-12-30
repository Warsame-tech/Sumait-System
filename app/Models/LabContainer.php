<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Pathology → Containers master, used at Sample Collection. */
class LabContainer extends Model
{
    protected $fillable = ['name', 'description', 'is_active'];
    protected $casts = ['is_active' => 'boolean'];
}
