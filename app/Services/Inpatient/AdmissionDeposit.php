<?php

namespace App\Services\Inpatient;

use App\Models\Account;
use App\Models\AccountingSetting;
use App\Models\Consultation;
use App\Models\InpatientAdmission;
use App\Models\User;
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use Illuminate\Support\Facades\Validator;

class AdmissionDeposit
{
    private function receiptArea(): string
    {
        // Explicit Inpatient configuration, including disabled mappings, overrides General.
        return AccountingSetting::mapping('receipts', 'receipt_account')->where('service_area', 'inpatient')->exists() ? 'inpatient' : 'general';
    }

    /** Active receipt accounts (cash, bank, mobile money) for inpatient money; also used by IPD Billing. */
    public function receipts()
    {
        return AccountingSetting::active()->mapping('receipts', 'receipt_account')->where('service_area', $this->receiptArea())
            ->whereHas('account', fn ($q) => $q->postable()->where('normal_balance', 'debit')->where('is_contra', false)
                ->whereHas('accountType', fn ($q) => $q->where('category', 'asset')->where('is_active', true)));
    }

    /** The Patient Advances and Deposits liability account, when it is configured correctly. */
    public function liabilityId(bool $lock = false): ?int
    {
        $id = AccountingSetting::resolveAccountId('inpatient', 'deposit_account');
        return $id && Account::postable()->whereKey($id)->where('normal_balance', 'credit')->where('is_contra', false)
            ->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->when($lock, fn ($q) => $q->lockForUpdate())->exists() ? $id : null;
    }

    public function context(User $user): array
    {
        $liability = AccountingSetting::resolveAccountId('inpatient', 'deposit_account');
        $validLiability = $liability && Account::postable()->whereKey($liability)->where('normal_balance', 'credit')->where('is_contra', false)
            ->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->exists();

        return ['can_collect' => app(PermissionService::class)->can($user, 'accounting.journals.index', 'can_post'),
            'deposit_account_configured' => (bool) $validLiability,
            'receipt_accounts' => $this->receipts()->with('account')->orderByDesc('is_default')->get()->map(fn ($m) => ['id' => $m->account_id, 'label' => $m->account->display_name, 'default' => $m->is_default]),
            'receipt_scope' => $this->receiptArea()];
    }

    public function collect(User $user, InpatientAdmission $admission, array $input): void
    {
        $d = Validator::make($input, [
            'deposit_amount' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'receipt_account_id' => 'nullable|integer|min:1', 'deposit_reference' => 'nullable|string|max:150',
        ])->validate();
        $cents = Consultation::asCents($d['deposit_amount'] ?? '0');
        if (! $cents) {
            return;
        }
        abort_unless(app(PermissionService::class)->can($user, 'accounting.journals.index', 'can_post'), 403, 'Accounting posting permission is required to collect a deposit.');
        AccountingSetting::where('setting_group', 'inpatient')->orWhere('setting_group', 'receipts')->lockForUpdate()->get();
        $mapping = $this->receipts()->where('account_id', $d['receipt_account_id'] ?? 0)->lockForUpdate()->first();
        abort_unless($mapping, 422, 'Select a configured active Inpatient or General receipt account.');
        $liability = AccountingSetting::resolveAccountId('inpatient', 'deposit_account');
        abort_unless($liability && Account::postable()->whereKey($liability)->where('normal_balance', 'credit')->where('is_contra', false)
            ->whereHas('accountType', fn ($q) => $q->where('category', 'liability')->where('is_active', true))->lockForUpdate()->first(),
            422, 'Configure Patient Advances and Deposits in Accounting Settings → Inpatient.');
        abort_if((int) $mapping->account_id === $liability, 422, 'Receipt and deposit liability accounts must be different.');
        $amount = Consultation::asMoney($cents);
        $journal = app(JournalWorkflowService::class)->postInpatientDeposit($admission, now(config('app.timezone'))->toDateString(), [
            ['account_id' => $mapping->account_id, 'debit' => $amount, 'credit' => '0.00'],
            ['account_id' => $liability, 'debit' => '0.00', 'credit' => $amount],
        ], $user->id);
        $admission->update(['deposit_amount' => $amount, 'deposit_journal_id' => $journal->id,
            'deposit_snapshot' => ['receipt_account_id' => $mapping->account_id, 'receipt_account' => $mapping->account->display_name,
                'liability_account_id' => $liability, 'receipt_scope' => $mapping->service_area, 'reference' => $d['deposit_reference'] ?? null,
                'collected_at' => now()->toIso8601String(), 'collected_by' => $user->id, 'collected_by_name' => $user->username,
                'journal_number' => $journal->journal_number]]);
    }
}
