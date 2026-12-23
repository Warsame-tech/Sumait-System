<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreTransfer extends Model
{
    public const STATUSES = ['draft', 'submitted', 'approved', 'dispatched', 'received', 'cancelled'];

    protected $guarded = ['id'];

    protected $casts = ['transfer_date' => 'date', 'dispatch_date' => 'date', 'receipt_date' => 'date', 'total_value' => 'decimal:2', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'dispatched_at' => 'datetime', 'received_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function items() { return $this->hasMany(StoreTransferItem::class)->orderBy('id'); }
    public function sourceStore() { return $this->belongsTo(Store::class, 'source_store_id'); }
    public function destinationStore() { return $this->belongsTo(Store::class, 'destination_store_id'); }
    public function dispatchJournal() { return $this->belongsTo(JournalEntry::class, 'dispatch_journal_entry_id'); }
    public function receiptJournal() { return $this->belongsTo(JournalEntry::class, 'receipt_journal_entry_id'); }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \DomainException('Transfer history cannot be deleted.'));
    }
}
