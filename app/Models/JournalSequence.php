<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalSequence extends Model
{
    protected $fillable = [
        'fiscal_year_id',
        'journal_type',
        'last_number',
    ];

    protected $casts = [
        'last_number' => 'integer',
    ];

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }
}
