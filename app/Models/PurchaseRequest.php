<?php

namespace App\Models;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    protected $table = 'purchase_requests';

    protected $fillable = [
        'request_no',
        'request_date',
        'department_id',
        'requested_by',
        'required_date',
        'priority',
        'remarks',
        'status',
        'submitted_at',
        'approved_by',
        'approved_at',
        'approval_remarks',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'required_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (PurchaseRequest $record) {
            if (in_array($record->getRawOriginal('status'), ['approved', 'partially_approved', 'rejected', 'cancelled'], true) && $record->isDirty($record->getFillable())) {
                throw new \DomainException('Finalized purchase requests cannot be modified.');
            }
            if ($record->isDirty('request_no')) {
                throw new \DomainException('An assigned purchase request number cannot be changed.');
            }
            if ($record->isDirty('legacy_request_no')) {
                throw new \DomainException('Historical purchase request references cannot be changed through ordinary editing.');
            }
            if ($record->isDirty('request_date') && substr((string) $record->getRawOriginal('request_date'), 0, 4) !== $record->request_date->format('Y')) {
                throw new \DomainException('The numbering year cannot change after a purchase request has been created.');
            }
        });
        static::deleting(function (PurchaseRequest $record) {
            if (! $record->isDraft()) {
                throw new \DomainException('Submitted or finalized purchase requests cannot be deleted.');
            }
        });
    }

    // Relationships

    public static function normalizeAnnualReference(string $reference): string
    {
        if (preg_match('/^PR-(\d{4})0(\d{5})$/', $reference, $match)) {
            return 'PR-'.$match[1].$match[2];
        }

        return $reference;
    }

    public function scopeForReference($query, string $reference)
    {
        $references = array_unique([$reference, static::normalizeAnnualReference($reference)]);

        return $query->where(fn ($q) => $q->whereIn('request_no', $references)->orWhereIn('legacy_request_no', $references));
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(
            PurchaseRequestItem::class,
            'purchase_request_id'
        );
    }

    // Workflow

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isSubmitted(): bool
    {
        return $this->status === 'submitted';
    }

    public function isApproved(): bool
    {
        return in_array($this->status, [
            'approved',
            'partially_approved',
        ], true);
    }

    public function canEdit(): bool
    {
        return $this->isDraft();
    }

    public function canSubmit(): bool
    {
        return $this->isDraft();
    }

    public function canApprove(): bool
    {
        return $this->isSubmitted();
    }

    // Totals

    public function getEstimatedTotalAttribute(): string
    {
        $total = BigDecimal::of('0');
        foreach ($this->items as $item) {
            $total = $total->plus(
                BigDecimal::of($item->quantity)->multipliedBy($item->estimated_unit_cost ?? '0')
            );
        }

        return (string) $total->toScale(4, RoundingMode::HALF_UP);
    }

    public function getTotalItemsAttribute(): int
    {
        return $this->items->count();
    }

    public function getApprovalStatusAttribute(): string
    {
        return match ($this->status) {
            'draft' => 'Draft',
            'submitted' => 'Submitted',
            'approved' => 'Approved',
            'partially_approved' => 'Partially Approved',
            'rejected' => 'Rejected',
            'cancelled' => 'Cancelled',
            default => ucfirst($this->status),
        };
    }
    public function rfqs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Rfq::class);
    }
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'purchase_request_id');
    }
}
