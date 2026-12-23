<?php

namespace App\Services\Accounting;

use App\Models\AccountingPeriod;
use App\Models\AccountingSetting;
use App\Models\Consultation;
use App\Models\Currency;
use App\Models\FiscalYear;
use App\Models\User;
use App\Services\PermissionService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;

class ConsultationAccountingService
{
    public function __construct(private readonly PermissionService $permissions) {}

    public function prepare(string $date, string $net, array $data, User $user, bool $lock = false): array
    {
        $paid = Consultation::asCents($data['paid_amount'] ?? '0.00');
        $charge = Consultation::asCents($net);
        $mode = $data['payment_mode'] ?? 'due';
        if (($mode === 'due' && $paid !== 0) || $paid > $charge || ($mode === 'receipt' && $charge > 0 && $paid === 0)) {
            throw new DomainException('Enter a receipt amount greater than zero and no greater than the final charge, or select On account with zero received.');
        }
        $result = ['paid_amount' => Consultation::asMoney($paid), 'remaining_amount' => Consultation::asMoney($charge - $paid)];
        if ($charge === 0) {
            return $result;
        }
        if (!$this->permissions->can($user, 'accounting.journals.index', 'can_post')) {
            throw new AuthorizationException('Accounting journal posting permission is required to register a charged consultation.');
        }
        if ($lock) {
            AccountingSetting::query()->whereIn('setting_group', ['billing', 'receipts'])->lockForUpdate()->get();
        }
        $receivable = AccountingSetting::resolveAccountId('billing', 'receivable_account');
        $revenue = AccountingSetting::resolveAccountId('billing', 'consultation_revenue_account');
        $discount = Consultation::asCents($data['discount_amount'] ?? '0.00') > 0
            ? AccountingSetting::resolveAccountId('billing', 'consultation_discount_account') : null;
        if (Consultation::asCents($data['discount_amount'] ?? '0.00') > 0 && !$discount) {
            throw new DomainException('Configure an active default Consultation Discounts account in Account Settings before applying a discount.');
        }
        $receipt = $paid > 0 ? AccountingSetting::resolveAccountId('receipts', 'receipt_account',
            !empty($data['receipt_account_id']) ? (int) $data['receipt_account_id'] : null, 'consultation') : null;
        if (!$receivable || !$revenue || ($paid > 0 && !$receipt)) {
            throw new DomainException('Configure active default Patient Receivables and Consultation Revenue accounts in Account Settings, and a Receipt Account assigned to the Consultation service area when collecting payment.');
        }
        if ($receivable === $revenue || ($receipt && in_array($receipt, [$receivable, $revenue], true))) {
            throw new DomainException('The receivable, consultation revenue and receipt accounts must be different. Correct Account Settings.');
        }
        if ($discount && in_array($discount, [$receivable, $revenue, $receipt], true)) {
            throw new DomainException('The Consultation Discounts account must be different from the receivable, revenue and receipt accounts.');
        }
        $years = FiscalYear::query()->current()->open()->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        if ($years->count() !== 1) {
            throw new DomainException('A single current, open fiscal year must cover the consultation date.');
        }
        $periods = AccountingPeriod::query()->where('fiscal_year_id', $years->first()->id)->where('status', AccountingPeriod::STATUS_OPEN)
            ->whereDate('start_date', '<=', $date)->whereDate('end_date', '>=', $date)
            ->when($lock, fn ($query) => $query->lockForUpdate())->get();
        if ($periods->count() !== 1) {
            throw new DomainException('A single open accounting period must cover the consultation date.');
        }
        if (!Currency::query()->where('code', 'USD')->where('is_active', true)->exists()) {
            throw new DomainException('Active USD currency is required.');
        }
        return [...$result, 'receivable_account_id' => $receivable, 'revenue_account_id' => $revenue, 'discount_account_id' => $discount,
            'receipt_account_id' => $receipt, 'fiscal_year_id' => (int) $years->first()->id,
            'accounting_period_id' => (int) $periods->first()->id];
    }
}
