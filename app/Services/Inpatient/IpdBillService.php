<?php
namespace App\Services\Inpatient;

use App\Models\{ClinicalOrder, ClinicalTerm, Consultation, DiagnosticTest, InpatientAdmission, IpdBill, IpdBillLine, PathologyTest, PharmacySaleItem, User};
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

/**
 * IPD Billing (step 1). The bill is built live from the admission: bed stay (room charge rules), the
 * service orders sent to the queues, and medicines sold by Pharmacy. Billing adds discounts and extra
 * services (saved on ipd_bills / ipd_bill_lines). Nothing is posted to accounting here.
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

    public function __construct(private AdmissionStaySummary $stay) {}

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
        $pharmacyPaid = 0;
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
            $pharmacyPaid += min($this->cents($sale->paid_amount), $this->cents($sale->net_amount));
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
        $balance = $net - $deposit - $pharmacyPaid;

        return ['admission' => $admission, 'bill' => $bill, 'sections' => $sections, 'notes' => array_values(array_unique($notes)), 'as_of' => $stay['as_of'],
            'summary' => ['bill' => $total['amount'], 'discount' => $total['discount'], 'company' => 0, 'patient' => $net, 'deposit' => $deposit,
                'pharmacy_paid' => $pharmacyPaid, 'settlement' => 0, 'refund' => 0, 'balance' => max(0, $balance), 'refund_due' => max(0, -$balance)]];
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
        abort_unless($bill->version === $version, 422, 'Someone else changed this bill. Reload it and try again.');
        return $bill->load('lines');
    }
}
