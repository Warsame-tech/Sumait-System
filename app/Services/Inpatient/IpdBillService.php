<?php
namespace App\Services\Inpatient;

use App\Models\{Account, AccountingSetting, Bed, ClinicalOrder, ClinicalTerm, Consultation, DiagnosticTest, InpatientAdmission, IpdBill, IpdBillLine, IpdBillPayment, JournalEntry, PathologyTest, PharmacySaleItem, User};
use App\Services\Accounting\JournalWorkflowService;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

/**
 * IPD Billing. The bill is built live from the admission: bed stay (room charge rules), the service orders
 * sent to the queues, and medicines sold by Pharmacy. Billing adds discounts and extra services
 * (ipd_bills / ipd_bill_lines).
 *
 * Accounting:
 * - Deposit and payments: Dr receipt account / Cr Patient Advances and Deposits (refunds the other way).
 * - Discharge Approval: Dr Patient Advances + Dr Inpatient Discounts / Cr revenue of each section; the bill
 *   becomes final and the patient is discharged. Pharmacy medicines are posted and collected by Pharmacy.
 */
class IpdBillService
{
    /** Bill sections in display order. */
    public const CATEGORIES = ['bed' => 'Bed Charges', 'nursing_care' => 'Nursing Care', 'laboratory' => 'Pathology', 'radiology' => 'Radiology',
        'ot_procedure' => 'OT Procedure', 'procedure' => 'Bed Procedure', 'ipd_package' => 'Package (IPD)', 'other_charge' => 'Other Charges',
        'doctor_visit' => 'Doctors Visit / Consultation', 'prescription' => 'Pharmacy', 'medical_records' => 'Medical Records', 'diet' => 'Diet Charges'];
    /** Sections where Add Service picks a priced service master. */
    public const MASTER_CATEGORIES = ['ot_procedure', 'procedure', 'ipd_package', 'other_charge', 'doctor_visit'];
    /** Sections where Add Service takes a description and price. */
    public const FREE_CATEGORIES = ['nursing_care', 'medical_records', 'diet', 'other_charge'];

    /** Revenue account (Accounting Settings group, key) of each section. Pharmacy posts its own sales. */
    public const REVENUE = ['bed' => ['inpatient', 'bed_revenue_account'], 'nursing_care' => ['inpatient', 'nursing_revenue_account'],
        'laboratory' => ['laboratory', 'revenue_account'], 'radiology' => ['radiology', 'revenue_account'],
        'ot_procedure' => ['inpatient', 'procedure_revenue_account'], 'procedure' => ['inpatient', 'procedure_revenue_account'],
        'ipd_package' => ['inpatient', 'package_revenue_account'], 'doctor_visit' => ['inpatient', 'doctor_visit_revenue_account'],
        'other_charge' => ['inpatient', 'service_revenue_account'], 'medical_records' => ['inpatient', 'service_revenue_account'], 'diet' => ['inpatient', 'service_revenue_account']];

    /** Paid or not. */
    public const STATUS = ['unpaid' => 'Unpaid', 'partly' => 'Partly paid', 'paid' => 'Paid', 'refund' => 'Refund due', 'none' => 'No charges', 'final' => 'Paid · Discharged'];

    public function __construct(private AdmissionStaySummary $stay, private AdmissionDeposit $deposits) {}

    public static function can(User $user, string $ability = 'can_view'): bool
    {
        return app(PermissionService::class)->can($user, 'inpatient.billing.index', $ability);
    }

    public static function authorize(User $user, string $ability = 'can_view'): void
    {
        abort_unless(self::can($user, $ability), 403, 'IPD Billing permission is required for this action.');
    }

    public function bill(InpatientAdmission $admission): ?IpdBill
    {
        return IpdBill::with('lines', 'editor')->where('inpatient_admission_id', $admission->id)->first();
    }

    /** The full bill: sections with items, and the summary amounts (all money as strings with 2 decimals). */
    public function build(InpatientAdmission $admission, ?CarbonImmutable $asOf = null): array
    {
        $admission->loadMissing(['patient', 'department', 'doctor.employee', 'currentBedAssignment.room', 'currentBedAssignment.bed', 'lastBedAssignment.room', 'lastBedAssignment.bed', 'bedAssignments.room', 'bedAssignments.bed']);
        $bill = $this->bill($admission);
        $payments = IpdBillPayment::with('account', 'creator', 'journal')->where('inpatient_admission_id', $admission->id)->orderBy('id')->get();
        if ($bill?->isFinal() && $bill->final_snapshot) {
            // A final bill shows what was approved and posted.
            $snap = $bill->final_snapshot;
            return ['admission' => $admission, 'bill' => $bill, 'sections' => $snap['sections'], 'notes' => [],
                'as_of' => CarbonImmutable::parse($snap['as_of'])->timezone(config('app.timezone')), 'summary' => $snap['summary'], 'payments' => $payments];
        }
        $saved = $bill?->lines->keyBy('line_key') ?? collect();
        $items = array_fill_keys(array_keys(self::CATEGORIES), []);
        $notes = [];
        $add = function (string $category, string $key, string $date, string $text, int $qty, int $unit, int $amount, array $extra = []) use (&$items, $saved) {
            $discount = min($amount, (int) round(((float) ($saved[$key]->discount_amount ?? 0)) * 100));
            $items[$category][] = ['key' => $key, 'date' => $date, 'description' => $text, 'quantity' => $qty, 'unit' => $unit, 'amount' => $amount,
                'discount' => ($extra['discountable'] ?? true) ? $discount : ($extra['discount'] ?? 0), 'discountable' => $extra['discountable'] ?? true,
                'status' => $extra['status'] ?? null, 'manual_id' => $extra['manual_id'] ?? null];
        };

        // Bed charges, one line per bed assignment, using the room charging rules.
        $stay = $this->stay->summarize($admission, $asOf);
        foreach ($stay['assignments'] as $row) {
            $a = $row['assignment'];
            $text = 'Room '.($a->room?->room_number ?? '—').' · Bed '.($a->bed?->bed_number ?? '—').' ('.($a->accommodation_snapshot['billing_room_code'] ?? $a->room?->room_code).')'
                .' · '.($row['duration']['label'] ?? '—');
            if ($row['amount'] === null) $notes[] = 'Bed charge for Room '.($a->room?->room_number ?? '—').' could not be calculated. Check the charging policy.';
            $add('bed', 'bed:'.$a->id, $a->assigned_at->format('Y-m-d H:i'), $text, 1, $this->cents($row['amount'] ?? '0'), $this->cents($row['amount'] ?? '0'),
                ['status' => $row['until'] ? 'until '.$row['until']->format('d M Y H:i') : null]);
        }

        // Services sent to the queues (cancelled orders are not charged). Medicines are charged when Pharmacy sells them.
        $orders = ClinicalOrder::where('inpatient_admission_id', $admission->id)->where('patient_id', $admission->patient_id)
            ->where('status', '!=', 'cancelled')->orderBy('id')->get();
        $sold = PharmacySaleItem::with('sale')->whereIn('clinical_order_id', $orders->where('kind', 'prescription')->modelKeys())
            ->whereHas('sale', fn ($q) => $q->where('status', 'finalized'))->get()->groupBy('clinical_order_id');
        $pharmacyPaid = 0; $pharmacyDue = 0;
        foreach ($orders as $order) {
            $date = $order->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i');
            $text = ($order->details['text'] ?? 'Service').(!empty($order->details['code']) ? ' ('.$order->details['code'].')' : '');
            if ($order->kind === 'prescription') {
                if (!isset($sold[$order->id])) {
                    $add('prescription', 'order:'.$order->id, $date, $text.' × '.($order->details['quantity'] ?? '—'), (int) ($order->details['quantity'] ?? 0), 0, 0,
                        ['discountable' => false, 'status' => 'Not sold by Pharmacy yet']);
                    continue;
                }
                foreach ($sold[$order->id] as $line) {
                    $add('prescription', 'sale-item:'.$line->id, $line->sale->sale_date?->format('Y-m-d') ?? $date, $line->item_name.' · '.$line->sale->sale_number,
                        (int) $line->quantity, $this->cents($line->unit_selling_price), $this->cents($line->gross_amount),
                        ['discountable' => false, 'discount' => $this->cents($line->discount_amount), 'status' => 'Billed by Pharmacy']);
                }
                continue;
            }
            $price = $this->price($order);
            if ($price === null) $notes[] = $text.' has no price in its master. It is shown as 0.00.';
            if (!array_key_exists($order->kind, $items)) $order->kind = 'other_charge';
            $add($order->kind, 'order:'.$order->id, $date, $text.' · '.$order->reference, 1, $price ?? 0, $price ?? 0, ['status' => ucfirst($order->status)]);
        }
        // Pharmacy payments already collected for these sales.
        foreach ($sold->flatten()->pluck('sale')->unique('id') as $sale) {
            // Paid at the sale plus later collections at Pharmacy (Pharmacy → sale → Collect outstanding).
            $totals = app(\App\Services\Pharmacy\Dispensing::class)->totals($sale);
            $pharmacyPaid += min($this->cents($sale->paid_amount) + $this->cents($totals['collected']), $this->cents($sale->net_amount));
            $pharmacyDue += $this->cents($totals['due']);
        }

        // Services added on the bill.
        foreach ($saved->where('manual', true) as $line) {
            $add($line->category, $line->line_key, $line->created_at->timezone(config('app.timezone'))->format('Y-m-d H:i'), $line->description,
                $line->quantity, $this->cents($line->unit_price), $this->cents($line->amount), ['status' => 'Added on bill', 'manual_id' => $line->id]);
        }

        $sections = [];
        $total = ['amount' => 0, 'discount' => 0];
        foreach (self::CATEGORIES as $key => $label) {
            $amount = array_sum(array_column($items[$key], 'amount'));
            $discount = array_sum(array_column($items[$key], 'discount'));
            $sections[$key] = ['label' => $label, 'items' => $items[$key], 'amount' => $amount, 'discount' => $discount, 'net' => $amount - $discount];
            $total['amount'] += $amount; $total['discount'] += $discount;
        }
        $net = $total['amount'] - $total['discount'];
        $deposit = $admission->deposit_journal_id ? $this->cents($admission->deposit_amount ?? '0') : 0;
        $paid = $payments->where('kind', 'payment')->sum(fn ($p) => $this->cents($p->amount));
        $refunded = $payments->where('kind', 'refund')->sum(fn ($p) => $this->cents($p->amount));
        // Reception collects the hospital charges; Pharmacy collects its own medicines.
        $hospital = $net - $sections['prescription']['net'];
        $advances = $deposit + $paid - $refunded;
        $balance = $hospital - $advances;
        $summary = ['bill' => $total['amount'], 'discount' => $total['discount'], 'company' => 0, 'patient' => $net, 'hospital' => $hospital, 'deposit' => $deposit,
            'pharmacy_paid' => $pharmacyPaid, 'pharmacy_due' => $pharmacyDue, 'settlement' => $paid, 'refund' => $refunded, 'advances' => $advances,
            'balance' => max(0, $balance), 'refund_due' => max(0, -$balance)];
        $summary['status'] = self::status($summary);

        return ['admission' => $admission, 'bill' => $bill, 'sections' => $sections, 'notes' => array_values(array_unique($notes)), 'as_of' => $stay['as_of'],
            'summary' => $summary, 'payments' => $payments];
    }

    /** Paid or not: a key of STATUS. */
    public static function status(array $s, bool $final = false): string
    {
        if ($final) return 'final';
        if ($s['refund_due'] > 0) return 'refund';
        if ($s['balance'] === 0 && $s['pharmacy_due'] === 0) return $s['patient'] > 0 ? 'paid' : 'none';
        return $s['advances'] + $s['pharmacy_paid'] > 0 ? 'partly' : 'unpaid';
    }

    /** Take a payment (up to the balance due) or pay back a refund (up to the refund due). */
    public function pay(User $user, InpatientAdmission $hint, array $input): IpdBillPayment
    {
        self::authorize($user, 'can_post');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'kind' => 'required|in:payment,refund', 'amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'receipt_account_id' => 'required|integer|min:1', 'reference' => 'nullable|string|max:150'], ['amount.regex' => 'Enter the amount with at most two decimals.'])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $admission = $this->locked($hint);
            $replay = IpdBillPayment::where('request_key', $d['request_key'])->lockForUpdate()->first();
            if ($replay) {
                abort_unless($replay->inpatient_admission_id === $admission->id && $replay->created_by === $user->id, 409);
                return $replay;
            }
            abort_unless($admission->status === 'active', 422, 'This patient is already discharged.');
            abort_if(IpdBill::where('inpatient_admission_id', $admission->id)->lockForUpdate()->first()?->isFinal(), 422, 'This bill is final.');
            $cents = Consultation::asCents($d['amount']);
            abort_unless($cents > 0, 422, 'The amount must be more than zero.');
            $s = $this->build($admission)['summary'];
            if ($d['kind'] === 'payment') {
                abort_if($s['balance'] === 0, 422, 'Nothing is due on this bill.');
                abort_if($cents > $s['balance'], 422, 'The payment is more than the balance due ($ '.self::money($s['balance']).').');
            } else {
                abort_if($cents > $s['refund_due'], 422, 'The refund is more than the refund due ($ '.self::money($s['refund_due']).').');
            }
            AccountingSetting::where('setting_group', 'inpatient')->orWhere('setting_group', 'receipts')->lockForUpdate()->get();
            $mapping = $this->deposits->receipts()->where('account_id', $d['receipt_account_id'])->lockForUpdate()->first();
            abort_unless($mapping, 422, 'Select a receipt account (Cash, Bank or Mobile Money) set in Accounting Settings.');
            $liability = $this->deposits->liabilityId(true);
            abort_unless($liability, 422, 'Configure Patient Advances and Deposits in Accounting Settings → Inpatient.');
            abort_if((int) $mapping->account_id === $liability, 422, 'Receipt and patient advance accounts must be different.');
            $amount = Consultation::asMoney($cents);
            $payment = IpdBillPayment::create(['request_key' => $d['request_key'], 'inpatient_admission_id' => $admission->id, 'kind' => $d['kind'], 'amount' => $amount,
                'receipt_account_id' => $mapping->account_id, 'reference' => $d['reference'] ?? null, 'created_by' => $user->id]);
            $text = $d['kind'] === 'payment' ? 'IPD bill payment' : 'IPD bill refund';
            [$debit, $credit] = $d['kind'] === 'payment' ? [$mapping->account_id, $liability] : [$liability, $mapping->account_id];
            $journal = app(JournalWorkflowService::class)->postInpatientBill($admission, now(config('app.timezone'))->toDateString(), 'inpatient_bill_'.$d['kind'], (string) $payment->id, [
                ['account_id' => $debit, 'debit' => $amount, 'credit' => '0.00', 'description' => $text],
                ['account_id' => $credit, 'debit' => '0.00', 'credit' => $amount, 'description' => $text],
            ], $user->id);
            $payment->update(['journal_entry_id' => $journal->id]);
            InpatientAccess::audit($user, 'ipd_bill_'.$d['kind'], $payment, ['amount' => $amount, 'account_id' => $mapping->account_id, 'journal' => $journal->journal_number]);
            return $payment;
        }, 3);
    }

    /**
     * Discharge Approval: the bill must be fully paid (Pharmacy too) with no refund due. Posts the hospital
     * charges, makes the bill final, releases the bed and discharges the patient.
     */
    public function approveDischarge(User $user, InpatientAdmission $hint, array $input): IpdBill
    {
        self::authorize($user, 'can_approve');
        $d = Validator::make($input, ['version' => 'required|integer|min:0'])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $admission = $this->locked($hint);
            abort_unless($admission->status === 'active', 422, 'This patient is already discharged.');
            // Only patients the doctor or nurse has sent a Discharge Intimation for can be discharged.
            abort_unless(self::hasDischargeIntimation($admission, true), 422, 'No Discharge Intimation yet. The doctor or nurse must send the Discharge Intimation first.');
            $bill = $this->lockedBill($user, $admission, (int) $d['version']);
            $now = CarbonImmutable::now(config('app.timezone'));
            $built = $this->build($admission, $now);
            $s = $built['summary'];
            abort_if($s['pharmacy_due'] > 0, 422, 'Pharmacy balance of $ '.self::money($s['pharmacy_due']).' is not paid. Collect it at Pharmacy first.');
            abort_if($s['balance'] > 0, 422, 'Balance due $ '.self::money($s['balance']).'. Take the payment first.');
            abort_if($s['refund_due'] > 0, 422, 'Refund due $ '.self::money($s['refund_due']).'. Pay the refund first.');
            $journal = $this->postCharges($user, $admission, $bill, $built['sections'], $now);
            // Discharge: release the bed.
            $assignment = $admission->currentBedAssignment()->lockForUpdate()->first();
            if ($assignment) {
                $assignment->update(['released_at' => $now, 'released_by' => $user->id, 'active_bed_id' => null, 'active_admission_id' => null, 'exclusive_room_id' => null]);
                Bed::whereKey($assignment->bed_id)->lockForUpdate()->first()?->update(['status' => 'available', 'updated_by' => $user->id]);
            }
            $admission->update(['status' => 'discharged', 'discharged_at' => $now, 'discharged_by' => $user->id, 'active_patient_id' => null, 'updated_by' => $user->id]);
            $summary = ['status' => self::status($s, true)] + $s;
            $bill->update(['status' => 'finalized', 'finalized_at' => $now, 'finalized_by' => $user->id, 'final_journal_id' => $journal?->id,
                'final_snapshot' => ['as_of' => $now->toIso8601String(), 'sections' => $built['sections'], 'summary' => $summary],
                'version' => $bill->version + 1, 'updated_by' => $user->id]);
            InpatientAccess::audit($user, 'ipd_discharge_approved', $bill, ['summary' => $summary, 'journal' => $journal?->journal_number]);
            return $bill->fresh();
        }, 3);
    }

    /** True when the doctor or nurse has sent a Discharge Intimation (Nursing → Discharge Intimation) for this admission. */
    public static function hasDischargeIntimation(InpatientAdmission $admission, bool $lock = false): bool
    {
        return DB::table('nursing_stays')->where('inpatient_admission_id', $admission->id)->where('discharge_notice', true)
            ->when($lock, fn ($q) => $q->lockForUpdate())->exists();
    }

    /** The accounts IPD Billing posts to, from Accounting Settings (null when not set correctly). */
    public function accounts(): array
    {
        $name = fn (?int $id) => $id ? Account::find($id)?->display_name : null;
        $rows = [];
        foreach (self::REVENUE as $category => [$group, $key]) {
            $id = AccountingSetting::resolveAccountId($group, $key);
            $ok = $id && Account::postable()->whereKey($id)->where('normal_balance', 'credit')->where('is_contra', false)
                ->whereHas('accountType', fn ($q) => $q->where('category', 'revenue'))->exists();
            $rows[$category] = ['label' => self::CATEGORIES[$category], 'group' => $group, 'account_id' => $ok ? $id : null, 'account' => $ok ? $name($id) : null];
        }
        $discount = AccountingSetting::resolveAccountId('inpatient', 'discount_account');
        $discount = $discount && Account::postable()->whereKey($discount)->where('normal_balance', 'debit')->where('is_contra', true)->exists() ? $discount : null;
        $liability = $this->deposits->liabilityId();
        return ['revenue' => $rows, 'discount_id' => $discount, 'discount' => $name($discount), 'advances_id' => $liability, 'advances' => $name($liability),
            'receipts' => $this->deposits->receipts()->with('account')->orderByDesc('is_default')->get()
                ->map(fn ($m) => ['id' => $m->account_id, 'label' => $m->account->display_name, 'default' => (bool) $m->is_default])->all()];
    }

    private function postCharges(User $user, InpatientAdmission $admission, IpdBill $bill, array $sections, CarbonImmutable $now): ?JournalEntry
    {
        $accounts = $this->accounts();
        $credits = []; $discount = 0; $net = 0;
        foreach ($sections as $category => $section) {
            if ($category === 'prescription' || $section['amount'] === 0) continue;
            $id = $accounts['revenue'][$category]['account_id'] ?? null;
            abort_unless($id, 422, 'Set the '.$section['label'].' revenue account in Accounting Settings → '.ucfirst(self::REVENUE[$category][0] ?? 'inpatient').'.');
            $credits[$id] = ($credits[$id] ?? 0) + $section['amount'];
            $discount += $section['discount']; $net += $section['net'];
        }
        if (!$credits) return null;
        $lines = [];
        if ($net > 0) {
            abort_unless($accounts['advances_id'], 422, 'Configure Patient Advances and Deposits in Accounting Settings → Inpatient.');
            $lines[] = ['account_id' => $accounts['advances_id'], 'debit' => Consultation::asMoney($net), 'credit' => '0.00', 'description' => 'Patient advances applied to the IPD bill'];
        }
        if ($discount > 0) {
            abort_unless($accounts['discount_id'], 422, 'Set Inpatient Discounts in Accounting Settings → Inpatient.');
            $lines[] = ['account_id' => $accounts['discount_id'], 'debit' => Consultation::asMoney($discount), 'credit' => '0.00', 'description' => 'IPD bill discount'];
        }
        foreach ($credits as $id => $cents) $lines[] = ['account_id' => $id, 'debit' => '0.00', 'credit' => Consultation::asMoney($cents), 'description' => 'IPD charges'];
        return app(JournalWorkflowService::class)->postInpatientBill($admission, $now->toDateString(), 'inpatient_bill_final', (string) $bill->id, $lines, $user->id);
    }

    /** Save discounts (cents per line key) and the discount reason. */
    public function save(User $user, InpatientAdmission $hint, array $input): IpdBill
    {
        self::authorize($user, 'can_edit');
        $d = Validator::make($input, ['version' => 'required|integer|min:0', 'discounts' => 'nullable|array|max:500', 'discounts.*' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'discount_reason' => 'nullable|string|max:500'], ['discounts.*.regex' => 'Discounts must be amounts with at most two decimals.'])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $admission = $this->locked($hint);
            $bill = $this->lockedBill($user, $admission, (int) $d['version']);
            $built = $this->build($admission);
            $byKey = collect($built['sections'])->flatMap(fn ($s, $category) => collect($s['items'])->map(fn ($i) => $i + ['category' => $category]))->keyBy('key');
            $total = 0; $before = $bill->lines->where('discount_amount', '>', 0)->pluck('discount_amount', 'line_key')->all();
            foreach ($d['discounts'] ?? [] as $key => $value) {
                $cents = $value === null || $value === '' ? 0 : Consultation::asCents($value);
                $item = $byKey[$key] ?? null;
                abort_unless($item, 422, 'A bill line changed. Reload the bill and try again.');
                abort_if($cents > 0 && !$item['discountable'], 422, $item['description'].' is billed by Pharmacy; give its discount there.');
                abort_if($cents > $item['amount'], 422, 'The discount on '.$item['description'].' is more than its amount.');
                $total += $cents;
                $line = $bill->lines->firstWhere('line_key', $key);
                if ($line) { $line->update(['discount_amount' => Consultation::asMoney($cents), 'updated_by' => $user->id]); continue; }
                if ($cents === 0) continue;
                IpdBillLine::create(['ipd_bill_id' => $bill->id, 'line_key' => $key, 'category' => $item['category'], 'description' => Str::limit($item['description'], 250),
                    'quantity' => max(1, $item['quantity']), 'unit_price' => Consultation::asMoney($item['unit']), 'amount' => Consultation::asMoney($item['amount']),
                    'discount_amount' => Consultation::asMoney($cents), 'created_by' => $user->id]);
            }
            // Lines no longer on the bill keep no discount.
            $kept = $bill->lines()->where('manual', false)->get();
            foreach ($kept as $line) if (!$byKey->has($line->line_key)) $line->delete();
            $reason = trim((string) ($d['discount_reason'] ?? ''));
            $any = $bill->lines()->where('discount_amount', '>', 0)->exists();
            abort_if($any && mb_strlen($reason) < 3, 422, 'Enter the reason for the discount.');
            $bill->update(['discount_reason' => $any ? $reason : null, 'version' => $bill->version + 1, 'updated_by' => $user->id]);
            InpatientAccess::audit($user, 'ipd_bill_saved', $bill, ['discounts' => $bill->lines()->where('discount_amount', '>', 0)->pluck('discount_amount', 'line_key')->all(),
                'reason' => $bill->discount_reason, 'before' => $before]);
            return $bill->fresh('lines');
        }, 3);
    }

    /** Add Service: a priced service master, or a description and price for sections without masters. */
    public function addService(User $user, InpatientAdmission $hint, array $input): IpdBillLine
    {
        self::authorize($user, 'can_create');
        $categories = array_unique(array_merge(self::MASTER_CATEGORIES, self::FREE_CATEGORIES));
        $d = Validator::make($input, ['version' => 'required|integer|min:0', 'category' => 'required|in:'.implode(',', $categories),
            'service_id' => 'nullable|integer|min:1', 'description' => 'nullable|string|max:200', 'unit_price' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'quantity' => 'required|integer|min:1|max:999'])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $admission = $this->locked($hint);
            $bill = $this->lockedBill($user, $admission, (int) $d['version']);
            if (!empty($d['service_id'])) {
                abort_unless(in_array($d['category'], self::MASTER_CATEGORIES, true), 422, 'Choose a service for this section.');
                $term = ClinicalTerm::where('kind', $d['category'])->where('is_active', true)->find($d['service_id']);
                abort_unless($term && $term->price !== null, 422, 'Select an active service with a price.');
                [$text, $unit, $serviceId] = [$term->name.($term->code ? ' ('.$term->code.')' : ''), Consultation::asCents($term->price), $term->id];
            } else {
                abort_unless(in_array($d['category'], self::FREE_CATEGORIES, true), 422, 'Select the service from the list.');
                abort_if(mb_strlen(trim((string) ($d['description'] ?? ''))) < 2 || ($d['unit_price'] ?? '') === '', 422, 'Enter the service description and price.');
                [$text, $unit, $serviceId] = [trim($d['description']), Consultation::asCents($d['unit_price']), null];
            }
            abort_unless($unit > 0, 422, 'The price must be more than zero.');
            $line = IpdBillLine::create(['ipd_bill_id' => $bill->id, 'line_key' => 'manual:'.Str::uuid(), 'category' => $d['category'], 'manual' => true, 'service_id' => $serviceId,
                'description' => $text, 'quantity' => (int) $d['quantity'], 'unit_price' => Consultation::asMoney($unit), 'amount' => Consultation::asMoney($unit * (int) $d['quantity']),
                'created_by' => $user->id]);
            $bill->update(['version' => $bill->version + 1, 'updated_by' => $user->id]);
            InpatientAccess::audit($user, 'ipd_bill_service_added', $bill, $line->only(['category', 'description', 'quantity', 'unit_price', 'amount']));
            return $line;
        }, 3);
    }

    public function removeService(User $user, InpatientAdmission $hint, int $lineId, int $version): void
    {
        self::authorize($user, 'can_edit');
        DB::transaction(function () use ($user, $hint, $lineId, $version) {
            $admission = $this->locked($hint);
            $bill = $this->lockedBill($user, $admission, $version);
            $line = $bill->lines()->where('manual', true)->findOrFail($lineId);
            $line->delete();
            $bill->update(['version' => $bill->version + 1, 'updated_by' => $user->id]);
            InpatientAccess::audit($user, 'ipd_bill_service_removed', $bill, $line->only(['category', 'description', 'quantity', 'unit_price', 'amount']));
        }, 3);
    }

    /** Service masters offered by Add Service, by section. */
    public function masters(): array
    {
        return ClinicalTerm::whereIn('kind', self::MASTER_CATEGORIES)->where('is_active', true)->whereNotNull('price')->orderBy('name')->get(['id', 'kind', 'name', 'code', 'price'])
            ->groupBy('kind')->map(fn ($rows) => $rows->map(fn ($t) => ['id' => $t->id, 'text' => $t->name.($t->code ? ' ('.$t->code.')' : ''), 'price' => (string) $t->price])->values())->all();
    }

    public static function money(int $cents): string
    {
        return number_format($cents / 100, 2);
    }

    private function price(ClinicalOrder $order): ?int
    {
        $price = match ($order->kind) {
            'laboratory' => PathologyTest::find($order->details['id'] ?? 0)?->standard_price,
            'radiology' => DiagnosticTest::find($order->details['id'] ?? 0)?->standard_price,
            default => $order->details['price'] ?? null,
        };
        return $price === null || $price === '' ? null : $this->cents($price);
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function locked(InpatientAdmission $hint): InpatientAdmission
    {
        \App\Models\Patient::whereKey($hint->patient_id)->lockForUpdate()->firstOrFail();
        $admission = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
        abort_if($admission->status === 'cancelled', 422, 'This admission was cancelled.');
        return $admission;
    }

    private function lockedBill(User $user, InpatientAdmission $admission, int $version): IpdBill
    {
        $bill = IpdBill::where('inpatient_admission_id', $admission->id)->lockForUpdate()->first()
            ?? IpdBill::create(['inpatient_admission_id' => $admission->id, 'version' => 0, 'created_by' => $user->id]);
        abort_if($bill->isFinal(), 422, 'This bill is final. The patient was discharged.');
        abort_unless($bill->version === $version, 422, 'Someone else changed this bill. Reload it and try again.');
        return $bill->load('lines');
    }
}
