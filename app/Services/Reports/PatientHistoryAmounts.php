<?php

namespace App\Services\Reports;

use App\Models\ClinicalOrder;
use App\Models\InpatientAdmission;
use App\Models\JournalEntry;
use App\Models\Patient;
use App\Models\PharmacySale;
use Brick\Math\BigDecimal as Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only admission statement. Bed estimates never become posted receivables here. */
class PatientHistoryAmounts
{
    public function forAdmission(InpatientAdmission $admission, array $stay): array
    {
        $ids = Schema::hasColumn('clinical_orders', 'inpatient_admission_id')
            ? ClinicalOrder::where('patient_id', $admission->patient_id)->where('inpatient_admission_id', $admission->id)->pluck('id')->all() : [];
        $lines = Schema::hasTable('opd_bill_lines') ? DB::table('opd_bill_lines')->whereIn('clinical_order_id', $ids)->get() : collect();
        $bills = $lines->isEmpty() ? collect() : \App\Models\OpdBill::where('patient_id', $admission->patient_id)->whereIn('id', $lines->pluck('opd_bill_id'))->get();
        $shared = collect();
        $bills = $bills->filter(function ($bill) use ($lines, &$shared) {
            $scoped = $lines->where('opd_bill_id', $bill->id);
            if (DB::table('opd_bill_lines')->where('opd_bill_id', $bill->id)->count() === $scoped->count()) return true;
            // Never allocate another encounter's bill balance or header discount to this stay.
            $shared->push(['service' => ucfirst($bill->service_area), 'date' => $bill->created_at, 'reference' => $bill->reference(),
                'items' => $scoped->map(fn ($line) => ['name' => $line->service_name, 'amount' => (string) Money::of($line->fee)->minus($line->discount_amount ?? 0)->toScale(2)])->all(),
                'amount' => null, 'paid' => null, 'balance' => null, 'posted' => false, 'status' => 'Shared bill · requires reconciliation']);
            return false;
        });
        $summary = $this->summarize($admission->patient, new \Illuminate\Database\Eloquent\Collection, $bills, $lines, collect([$stay]), $admission->id);
        $summary['rows'] = $summary['rows']->merge($shared)->sortByDesc(fn ($row) => $row['date']?->getTimestamp() ?? 0)->values();
        if ($shared->isNotEmpty()) $summary['estimated_total'] = null;
        return $summary;
    }

    public function summarize(Patient $patient, Collection $visits, Collection $bills, Collection $billLines, Collection $stays, ?int $admissionId = null): array
    {
        $rows = [];
        $visits->loadMissing(['journals.lines', 'journals.reversal.lines']);
        $billJournals = $bills->isEmpty() ? collect() : JournalEntry::whereIn('reference', $bills->map->reference()->all())
            ->whereIn('source_type', ['opd_laboratory_charge', 'opd_laboratory_receipt', 'opd_laboratory_collection', 'opd_radiology_charge', 'opd_radiology_receipt', 'opd_radiology_collection'])
            ->where('status', 'posted')->with(['lines', 'reversal.lines'])->get()->groupBy('reference');
        foreach ($visits as $visit) {
            if ($visit->status === 'cancelled') {
                continue;
            }
            $journals = $visit->journals->where('status', 'posted');
            $charge = $journals->firstWhere('source_type', 'consultation');
            $rows[] = $this->billRow('Consultation', $visit->consultation_date, $visit->consultation_no,
                [['name' => 'Consultation · '.($visit->doctor?->employee?->full_name ?? 'Doctor'), 'amount' => $visit->final_charge]],
                $visit->final_charge, $charge, $journals->where('source_type', 'consultation_receipt'));
        }
        foreach ($bills as $bill) {
            $journals = $billJournals->get($bill->reference(), collect());
            $charge = $journals->firstWhere('source_type', 'opd_'.$bill->service_area.'_charge');
            $items = $billLines->where('opd_bill_id', $bill->id)->map(fn ($line) => ['name' => $line->service_name,
                'amount' => (string) Money::of($line->fee)->minus($line->discount_amount ?? '0.00')->toScale(2)])->all();
            $row = $this->billRow($bill->service_area === 'radiology' ? 'Imaging' : ucfirst($bill->service_area), $bill->created_at,
                $bill->reference(), $items, (string) Money::of($bill->gross_amount)->minus($bill->discount_amount), $charge,
                $journals->reject(fn ($journal) => $journal->source_type === 'opd_'.$bill->service_area.'_charge'));
            $row['discount'] = $bill->discount_amount;
            $rows[] = $row;
        }

        $soldOrderIds = [];
        $admissionOrderIds = $admissionId !== null && Schema::hasColumn('clinical_orders', 'inpatient_admission_id')
            ? ClinicalOrder::where('patient_id', $patient->id)->where('inpatient_admission_id', $admissionId)->pluck('id')->all() : [];
        if (Schema::hasTable('pharmacy_sales')) {
            $sales = PharmacySale::where('patient_id', $patient->id)->where('status', 'finalized')
                ->when($admissionId !== null, fn ($q) => $q->whereHas('items', fn ($item) => $item->whereIn('clinical_order_id', $admissionOrderIds)))
                ->with('items')->get();
            $payments = DB::table('pharmacy_payments')->whereIn('pharmacy_sale_id', $sales->modelKeys())->get()->groupBy('pharmacy_sale_id');
            $returns = DB::table('pharmacy_returns')->whereIn('pharmacy_sale_id', $sales->modelKeys())->get()->groupBy('pharmacy_sale_id');
            $ids = $sales->pluck('journal_entry_id')->merge($payments->flatten(1)->pluck('journal_entry_id'))->merge($returns->flatten(1)->pluck('journal_entry_id'))->filter();
            $journals = JournalEntry::whereIn('id', $ids)->where('status', 'posted')->with(['lines', 'reversal.lines'])->get()->keyBy('id');
            foreach ($sales as $sale) {
                if ($admissionId !== null) {
                    $scopedItems = $sale->items->whereIn('clinical_order_id', $admissionOrderIds);
                    if ($scopedItems->count() !== $sale->items->count()) {
                        $rows[] = ['service' => 'Pharmacy', 'date' => $sale->finalized_at ?? $sale->created_at, 'reference' => $sale->reference(),
                            'items' => $scopedItems->map(fn ($item) => ['name' => $item->item_name.' × '.$item->quantity, 'amount' => $item->net_amount])->all(),
                            'amount' => null, 'paid' => null, 'balance' => null, 'posted' => false, 'status' => 'Shared sale · requires reconciliation'];
                        $soldOrderIds = array_merge($soldOrderIds, $scopedItems->pluck('clinical_order_id')->all());
                        continue;
                    }
                }
                $root = $journals->get($sale->journal_entry_id);
                if (! $root) {
                    continue;
                }
                $saleReturns = $returns->get($sale->id, collect());
                $returned = Money::zero();
                foreach ($saleReturns as $return) {
                    $journal = $journals->get($return->journal_entry_id);
                    if ($journal && $journal->reversal?->status !== 'posted') {
                        $returned = $returned->plus($return->refund_amount);
                    }
                }
                $net = $root->reversal?->status === 'posted' ? Money::zero() : Money::of($sale->net_amount);
                $net = $net->minus($returned);
                $balance = Money::zero();
                if ($accountId = ($sale->account_snapshot['receivable'] ?? null)) {
                    $balance = $this->movement($root, $accountId);
                    foreach ($payments->get($sale->id, collect())->merge($saleReturns) as $event) {
                        if ($journal = $journals->get($event->journal_entry_id)) {
                            $balance = $balance->plus($this->movement($journal, $accountId));
                        }
                    }
                }
                $paid = $net->minus($balance);
                $rows[] = ['service' => 'Pharmacy', 'date' => $sale->finalized_at ?? $sale->created_at, 'reference' => $sale->reference(),
                    'items' => $sale->items->map(fn ($item) => ['name' => $item->item_name.' × '.$item->quantity, 'amount' => $item->net_amount])->all(),
                    'amount' => (string) $net->toScale(2), 'paid' => (string) $paid->toScale(2), 'balance' => (string) $balance->toScale(2),
                    'status' => $this->status($balance, $paid), 'discount' => $sale->discount_amount, 'returns' => (string) $returned->toScale(2), 'posted' => true];
                $soldOrderIds = array_merge($soldOrderIds, $sale->items->pluck('clinical_order_id')->filter()->all());
            }
        }

        $billedOrderIds = $billLines->pluck('clinical_order_id')->filter()->all();
        $requests = ClinicalOrder::where('patient_id', $patient->id)->where('status', '!=', 'cancelled')
            ->when($admissionId !== null, fn ($q) => Schema::hasColumn('clinical_orders', 'inpatient_admission_id') ? $q->where('inpatient_admission_id', $admissionId) : $q->whereRaw('1=0'))
            ->whereIn('kind', array_keys(ClinicalOrder::LABELS))
            ->whereNotIn('id', array_merge($billedOrderIds, $soldOrderIds))->orderBy('created_at')->get();
        foreach ($requests as $order) {
            $rows[] = ['service' => ['radiology' => 'Imaging', 'prescription' => 'Pharmacy', 'laboratory' => 'Laboratory', 'procedure' => 'Procedure'][$order->kind] ?? (ClinicalOrder::LABELS[$order->kind] ?? ucfirst($order->kind)),
                'date' => $order->created_at, 'reference' => $order->reference ?: 'Request '.$order->id,
                'items' => [['name' => $order->details['text'] ?? 'Requested service', 'amount' => null]],
                'amount' => null, 'paid' => null, 'balance' => null, 'status' => 'Not billed · amount pending', 'posted' => false];
        }

        $charged = $paid = $balance = Money::zero();
        foreach ($rows as $row) {
            if ($row['posted']) {
                $charged = $charged->plus($row['amount']);
                $paid = $paid->plus($row['paid']);
                $balance = $balance->plus($row['balance']);
            }
        }
        $bed = Money::zero();
        $bedComplete = true;
        foreach ($stays as $stay) {
            if ($stay['amount'] === null) {
                $bedComplete = false;
            } else {
                $bed = $bed->plus($stay['amount']);
            }
        }

        return ['rows' => collect($rows)->sortByDesc(fn ($row) => $row['date']?->getTimestamp() ?? 0)->values(),
            'charged' => (string) $charged->toScale(2), 'paid' => (string) $paid->toScale(2), 'balance' => (string) $balance->toScale(2),
            'bed_estimate' => $bedComplete ? (string) $bed->toScale(2) : null,
            'estimated_total' => $bedComplete && !collect($rows)->contains(fn ($row) => str_contains($row['status'], 'reconciliation')) ? (string) $balance->plus($bed)->toScale(2) : null,
            'pending_count' => $requests->count()];
    }

    private function billRow(string $service, $date, string $reference, array $items, string $recordedNet, ?JournalEntry $charge, Collection $receipts): array
    {
        $account = $charge?->lines->firstWhere('line_number', 1)?->account_id;
        $posted = (bool) $account || Money::of($recordedNet)->isZero();
        $net = $account ? $this->movement($charge, $account) : Money::of($recordedNet);
        $paid = Money::zero();
        if ($account) {
            foreach ($receipts as $receipt) {
                $paid = $paid->minus($this->movement($receipt, $account));
            }
        }
        $balance = $net->minus($paid);

        return ['service' => $service, 'date' => $date, 'reference' => $reference, 'items' => $items,
            'amount' => (string) $net->toScale(2), 'paid' => $posted ? (string) $paid->toScale(2) : null,
            'balance' => $posted ? (string) $balance->toScale(2) : null, 'posted' => $posted,
            'status' => $posted ? $this->status($balance, $paid) : 'Not posted'];
    }

    private function movement(JournalEntry $root, int $accountId): Money
    {
        $total = Money::zero();
        foreach ([$root, $root->reversal] as $journal) {
            if (! $journal || $journal->status !== 'posted') {
                continue;
            }
            foreach ($journal->lines->where('account_id', $accountId) as $line) {
                $total = $total->plus($line->debit)->minus($line->credit);
            }
        }

        return $total;
    }

    private function status(Money $balance, Money $paid): string
    {
        return $balance->isNegative() ? 'Credit' : ($balance->isPositive() ? ($paid->isPositive() ? 'Partly paid' : 'Unpaid') : 'Settled');
    }
}
