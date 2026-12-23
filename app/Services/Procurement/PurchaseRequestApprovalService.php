<?php

namespace App\Services\Procurement;

use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class PurchaseRequestApprovalService
{
    public const ROUTE = 'procurement.purchase-request-approvals.index';

    public function can(User $user, string $ability): bool
    {
        return app(PermissionService::class)->can($user, self::ROUTE, $ability);
    }

    public function visibleTo(User $user): Builder
    {
        $query = PurchaseRequest::query()->where('status', '!=', 'draft');
        if (! $this->can($user, 'can_view')) {
            return $query->whereRaw('1 = 0');
        }
        // Explicit can_approve on this submenu authorizes hospital-wide review.
        // No additional department authorization table exists in this ERP.
        if (! $this->can($user, 'can_approve')) {
            $department = $user->employee?->department_id;
            $department ? $query->where('department_id', $department) : $query->where('requested_by', $user->id);
        }

        return $query;
    }

    public function reviewBlockReason(PurchaseRequest $record, User $user, ?bool $canApprove = null): ?string
    {
        if ($record->status !== 'submitted') {
            return 'This request has already been processed.';
        }
        if (! ($canApprove ?? $this->can($user, 'can_approve'))) {
            return 'Approval permission is required to review this request.';
        }

        return null;
    }

    public function approve(User $user, int $id, array $input): string
    {
        abort_unless($this->can($user, 'can_approve'), 403, 'Access denied.');
        $data = Validator::make($input, [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.approved_quantity' => ['required', 'numeric', 'min:0', 'max:99999999999.999', 'decimal:0,3'],
            'items.*.approval_remarks' => ['nullable', 'string', 'max:2000'],
            'approval_remarks' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        $status = DB::transaction(function () use ($user, $id, $data) {
            $record = PurchaseRequest::lockForUpdate()->findOrFail($id);
            $this->assertReviewable($record);
            $lines = $record->items()->orderBy('id')->lockForUpdate()->get();
            $decisions = collect($data['items'])->keyBy('id');
            if ($lines->isEmpty() || $lines->count() !== $decisions->count() || $lines->contains(fn ($line) => ! $decisions->has($line->id))) {
                throw new \DomainException('Every requested item must be reviewed.');
            }
            $positive = false;
            $full = true;
            foreach ($lines as $line) {
                $decision = $decisions[$line->id];
                $approved = $this->units((string) $decision['approved_quantity']);
                $requested = $this->units((string) $line->quantity);
                if ($approved > $requested) {
                    throw new \DomainException('Approved quantity cannot exceed requested quantity.');
                }
                $remarks = trim((string) ($decision['approval_remarks'] ?? ''));
                if ($approved < $requested && $remarks === '') {
                    throw new \DomainException('Approval remarks are required for reduced or rejected items.');
                }
                $line->update(['approved_quantity' => $decision['approved_quantity'], 'approval_remarks' => $remarks ?: null]);
                $positive = $positive || $approved > 0;
                $full = $full && $approved === $requested;
            }
            if (! $positive) {
                throw new \DomainException('Use Reject Request with a rejection reason when all approved quantities are zero.');
            }
            $status = $full ? 'approved' : 'partially_approved';
            $record->update(['status' => $status, 'approved_by' => $user->id, 'approved_at' => now(), 'approval_remarks' => $data['approval_remarks'] ?? null]);

            return $status;
        }, 5);
        Log::info('Purchase request decision recorded', ['purchase_request_id' => $id, 'user_id' => $user->id, 'status' => $status]);

        return $status;
    }

    public function reject(User $user, int $id, array $input): void
    {
        abort_unless($this->can($user, 'can_approve'), 403, 'Access denied.');
        $input['rejection_reason'] = is_string($input['rejection_reason'] ?? null) ? trim($input['rejection_reason']) : null;
        $data = Validator::make($input, ['rejection_reason' => ['required', 'string', 'max:5000']])->validate();
        DB::transaction(function () use ($user, $id, $data) {
            $record = PurchaseRequest::lockForUpdate()->findOrFail($id);
            $this->assertReviewable($record);
            $record->items()->orderBy('id')->lockForUpdate()->get();
            $record->items()->update(['approved_quantity' => 0, 'approval_remarks' => $data['rejection_reason']]);
            $record->update(['status' => 'rejected', 'rejected_by' => $user->id, 'rejected_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
        }, 5);
        Log::info('Purchase request decision recorded', ['purchase_request_id' => $id, 'user_id' => $user->id, 'status' => 'rejected']);
    }

    private function assertReviewable(PurchaseRequest $record): void
    {
        if ($record->status !== 'submitted') {
            throw new \DomainException('Only submitted requests can be reviewed. This request may already have been processed.');
        }
    }

    private function units(string $value): int
    {
        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/', $value)) {
            throw new \DomainException('Invalid approved quantity precision.');
        }
        [$whole,$fraction] = array_pad(explode('.', $value, 2), 2, '');

        return (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
    }
}
