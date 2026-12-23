<?php

namespace App\Services\Accounting;

use App\Models\{AccountingSetting, ClinicalOrder, Consultation, DiagnosticTest, Doctor, JournalEntry, OpdBill, PathologyTest, Patient, User};
use App\Services\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OpdBillingService
{
    public const MASTERS = ['laboratory' => PathologyTest::class, 'radiology' => DiagnosticTest::class];

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly JournalWorkflowService $journals,
    ) {}

    public function save(Patient $patient, array $data, User $user): OpdBill
    {
        return DB::transaction(function () use ($patient, $data, $user) {
            $patient = Patient::lockForUpdate()->findOrFail($patient->id);
            abort_unless($patient->is_active, 404);
            $existing = OpdBill::where('request_key', $data['request_key'])->first();
            if ($existing) {
                abort_unless((int) $existing->patient_id === $patient->id && (int) $existing->created_by === $user->id, 409);
                return $existing;
            }

            app(\App\Services\Inpatient\PatientServiceAccess::class)->assertOutpatientAvailable($patient, true);

            $area = $data['service_area'];
            $master = self::MASTERS[$area];
            $orderIds = $data['order_ids'] ?? [];
            $addedIds = $data['service_ids'] ?? [];
            $orders = ClinicalOrder::where('patient_id', $patient->id)->where('doctor_id', $data['doctor_id'])
                ->when(\Illuminate\Support\Facades\Schema::hasColumn('clinical_orders', 'inpatient_admission_id'), fn ($q) => $q->whereNull('inpatient_admission_id'))
                ->where('kind', $area)->where('status', '!=', 'cancelled')->whereKey($orderIds)->lockForUpdate()->get();
            if ($orders->count() !== count($orderIds) ||
                DB::table('opd_bill_lines')->whereIn('clinical_order_id', $orderIds)->exists()) {
                $this->fail('order_ids', 'One or more selected requests are unavailable or have already been billed.');
            }
            if ($addedIds && !Doctor::selectable()->whereKey($data['doctor_id'])->exists()) {
                $this->fail('doctor_id', 'Select an active consultation doctor to add services.');
            }
            $selected = $orders->pluck('selection_key')->map(fn ($id) => (int) $id)->all();
            if ($addedIds && ClinicalOrder::where('patient_id', $patient->id)->where('doctor_id', $data['doctor_id'])
                ->where('kind', $area)->where('status', '!=', 'cancelled')
                ->whereIn('selection_key', array_map('strval', $addedIds))
                ->whereNotIn('id', DB::table('opd_bill_lines')->whereNotNull('clinical_order_id')->select('clinical_order_id'))
                ->exists()) {
                $this->fail('service_ids', 'Select this service from the doctor’s requests instead of adding it again.');
            }
            $catalog = $master::whereKey($selected)->lockForUpdate()->get()->keyBy('id');
            $added = $master::selectable()->whereKey($addedIds)->lockForUpdate()->get();
            if ($added->count() !== count($addedIds)) {
                $this->fail('service_ids', 'One or more added services are no longer available.');
            }
            $lines = [];
            $lineDiscount = 0;
            foreach ($orders as $order) {
                $line = $this->line($catalog->get($order->selection_key), $order, $data['order_discounts'][$order->id] ?? '0.00');
                $lines[] = $line;
                $lineDiscount += Consultation::asCents($line['discount_amount']);
            }
            foreach ($added as $service) {
                $line = $this->line($service, null, $data['service_discounts'][$service->id] ?? '0.00');
                $lines[] = $line;
                $lineDiscount += Consultation::asCents($line['discount_amount']);
            }
            if (!$lines) {
                $this->fail('order_ids', 'Select at least one requested or additional service.');
            }

            $gross = array_sum(array_map(fn ($line) => Consultation::asCents($line['fee']), $lines));
            if ($gross > 999999999999) {
                $this->fail('order_ids', 'The selected services exceed the maximum bill amount.');
            }
            $discount = Consultation::asCents($data['discount_amount'] ?? '0.00') + $lineDiscount;
            $net = $gross - $discount;
            if ($discount > 0) {
                abort_unless($this->permissions->can($user, 'patients.index', 'can_approve'), 403, 'Discount approval permission is required.');
                $label = $area === 'radiology' ? 'Imaging' : 'Laboratory';
                if ($discount >= $gross) {
                    $this->fail('discount_amount', $label.' discount must be less than its total charge.');
                }
                if (empty($data['approve_discount'])) {
                    $this->fail('approve_discount', 'Tick Approve discount in the '.$label.' section to authorize its USD '.Consultation::asMoney($discount).' discount.');
                }
                if (trim($data['discount_reason'] ?? '') === '') {
                    $this->fail('discount_reason', 'Enter a discount reason in the '.$label.' section.');
                }
            }
            $mode = $data['payment_mode'];
            $paid = $mode === 'full' ? $net : Consultation::asCents($data['paid_amount']);
            if ($mode === 'receipt' && isset($data['combined_partial_cents'])) {
                $paid = min($net, max(0, $data['combined_partial_cents']));
                $mode = $paid > 0 ? 'receipt' : 'due';
            }
            if ($paid > $net || ($mode === 'due' && $paid > 0)
                || ($mode === 'receipt' && $net > 0 && $paid === 0)) {
                $this->fail('paid_amount', 'Enter a receipt amount greater than zero and no greater than the net charge, or choose On account with zero received.');
            }

            $bill = OpdBill::create([
                'request_key' => $data['request_key'], 'patient_id' => $patient->id, 'doctor_id' => $data['doctor_id'],
                'created_by' => $user->id, 'service_area' => $area, 'bill_date' => now('Africa/Mogadishu')->toDateString(),
                'gross_amount' => Consultation::asMoney($gross), 'discount_amount' => Consultation::asMoney($discount),
                'paid_amount' => Consultation::asMoney($paid), 'discount_approved_by' => $discount ? $user->id : null,
                'discount_reason' => $discount ? trim($data['discount_reason']) : null,
            ]);
            DB::table('opd_bill_lines')->insert(array_map(fn ($line) => [...$line, 'opd_bill_id' => $bill->id], $lines));
            if ($net > 0) {
                $this->post($bill, $patient, $user, $gross, $discount, $paid, $data);
            }
            return $bill;
        }, 3);
    }

    private function line(mixed $service, ?ClinicalOrder $order = null, string $discount = '0.00'): array
    {
        if ($service?->standard_price === null) {
            $this->fail('service_ids', 'A selected service has no configured fee.');
        }
        $name = $order?->details['text'] ?? $service->test_name;
        $cents = Consultation::asCents($discount);
        if ($cents > 0 && $cents >= Consultation::asCents($service->standard_price)) {
            $this->fail('discount_amount', 'The discount for '.$name.' must be less than its fee.');
        }
        return [
            'clinical_order_id' => $order?->id,
            'service_id' => $service->id,
            'service_name' => $name,
            'fee' => $service->standard_price,
            'discount_amount' => Consultation::asMoney($cents),
        ];
    }

    public function collectPayment(Patient $patient, OpdBill $bill, array $data, User $user): JournalEntry
    {
        abort_unless($this->permissions->can($user, 'accounting.journals.index', 'can_post'), 403, 'Accounting journal posting permission is required.');

        return DB::transaction(function () use ($patient, $bill, $data, $user) {
            $bill = OpdBill::where('patient_id', $patient->id)->lockForUpdate()->findOrFail($bill->id);
            $source = 'opd_'.$bill->service_area.'_collection';
            $existing = JournalEntry::where('source_type', $source)->where('source_id', $bill->id.':'.$data['request_key'])->first();
            if ($existing) {
                return $existing;
            }

            $balance = $bill->balanceCents();
            $amount = $data['payment_mode'] === 'full' ? $balance : Consultation::asCents($data['paid_amount']);
            if ($amount <= 0 || $amount > $balance || ($data['payment_mode'] === 'receipt' && $amount === $balance)) {
                $this->fail('paid_amount', 'Choose Pay in full or enter a partial amount below the outstanding balance.');
            }
            $charge = JournalEntry::where('source_type', 'opd_'.$bill->service_area.'_charge')
                ->where('source_id', (string) $bill->id)->where('status', JournalEntry::POSTED)->first();
            $receivable = $charge?->lines()->where('debit', '>', 0)->orderBy('id')->value('account_id');
            AccountingSetting::active()->mapping('receipts', 'receipt_account')->where('service_area', $bill->service_area)->lockForUpdate()->get();
            $receipt = AccountingSetting::resolveAccountId('receipts', 'receipt_account', (int) $data['receipt_account_id'], $bill->service_area);
            if (!$receivable || !$receipt || (int) $receivable === $receipt) {
                $this->fail('receipt_account_id', 'Select a configured receipt account for this service and verify the original charge journal.');
            }
            $status = $amount === $balance ? 'Paid in full' : 'Partially paid';
            $journal = $this->journals->postOpdCollection($bill, $data['request_key'],
                [$this->entry($receipt, $amount, 0), $this->entry((int) $receivable, 0, $amount)],
                $user->id, "Patient {$patient->uhid} · {$patient->full_name} · {$status}");
            $bill->update(['paid_amount' => Consultation::asMoney(Consultation::asCents($bill->paid_amount) + $amount)]);
            return $journal;
        }, 3);
    }

    private function post(OpdBill $bill, Patient $patient, User $user, int $gross, int $discount, int $paid, array $data): void
    {
        abort_unless($this->permissions->can($user, 'accounting.journals.index', 'can_post'), 403, 'Accounting journal posting permission is required.');
        $area = $bill->service_area;
        AccountingSetting::whereIn('setting_group', ['billing', 'receipts', $area])->lockForUpdate()->get();
        $receivable = AccountingSetting::resolveAccountId('billing', 'receivable_account');
        $revenue = AccountingSetting::resolveAccountId($area, 'revenue_account');
        $accounts = [$receivable, $revenue];
        if ($discount) {
            $discountAccount = AccountingSetting::resolveAccountId($area, 'discount_account');
            $accounts[] = $discountAccount;
        }
        if ($paid) {
            $receiptAccount = isset($data['receipt_account_id'])
                ? AccountingSetting::resolveAccountId('receipts', 'receipt_account', (int) $data['receipt_account_id'], $area)
                : null;
            $accounts[] = $receiptAccount;
        }
        if (in_array(null, $accounts, true) || count(array_unique($accounts)) !== count($accounts)) {
            $this->fail('accounts', 'Configure distinct Patient Receivables and '.ucfirst($area).' Revenue accounts in Accounting Settings, plus the service discount and receipt mappings when used.');
        }
        $charge = [$this->entry($receivable, $gross - $discount, 0), $this->entry($revenue, 0, $gross)];
        if ($discount) {
            $charge[] = $this->entry($discountAccount, $discount, 0);
        }
        $receipt = $paid ? [$this->entry($receiptAccount, $paid, 0), $this->entry($receivable, 0, $paid)] : [];
        $payment = $paid === 0 ? 'Accounts receivable' : ($paid === $gross - $discount ? 'Paid in full' : 'Partially paid');
        $this->journals->postOpdBill($bill, $charge, $receipt, $user->id, "Patient {$patient->uhid} · {$patient->full_name} · {$payment}");
    }

    private function entry(int $account, int $debit, int $credit): array
    {
        return ['account_id' => $account, 'debit' => Consultation::asMoney($debit), 'credit' => Consultation::asMoney($credit)];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
