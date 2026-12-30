<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingPeriod;
use App\Models\CostCenter;
use App\Models\Currency;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalSequence;
use DomainException;
use Illuminate\Support\Facades\DB;

class JournalWorkflowService
{
    private function fail(string $message): never
    {
        throw new DomainException($message);
    }

    private function usd(): Currency
    {
        $currency = Currency::query()
            ->where('code', 'USD')
            ->where('is_active', true)
            ->first();

        if (!$currency) {
            $this->fail('Active USD currency is required.');
        }

        return $currency;
    }

    private function asCents(mixed $amount): int
    {
        $value = (string) $amount;

        if (!preg_match('/^\d{1,16}(\.\d{1,2})?$/', $value)) {
            $this->fail('Amounts must have at most two decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');

        $cents = (int) $whole * 100
            + (int) str_pad($fraction, 2, '0');

        if ($cents > 999999999999999999) {
            $this->fail('Journal amount exceeds the supported limit.');
        }

        return $cents;
    }

    private function asMoney(int $cents): string
    {
        return sprintf(
            '%d.%02d',
            intdiv($cents, 100),
            $cents % 100
        );
    }

    private function audit(
        JournalEntry $entry,
        string $action,
        int $userId,
        ?array $before = null
    ): void {
        AccountingAuditLog::query()->create([
            'module' => 'general_ledger',
            'action' => $action,
            'record_type' => JournalEntry::class,
            'record_id' => $entry->id,
            'user_id' => $userId,
            'before_data' => $before,
            'after_data' => [
                'journal_number' => $entry->journal_number,
                'entry_date' => $entry->entry_date->toDateString(),
                'status' => $entry->status,
                'total_debit' => $entry->total_debit,
                'total_credit' => $entry->total_credit,
                'reversal_of_id' => $entry->reversal_of_id,
                'lines' => $entry->lines()
                    ->get([
                        'line_number',
                        'account_id',
                        'cost_center_id',
                        'debit',
                        'credit',
                    ])->toArray(),
            ],
            'ip_address' => request()->ip(),
        ]);
    }

    private function validateLines(array $lines, bool $manual = true): array
    {
        if (count($lines) < 2 || count($lines) > 100) {
            $this->fail('A journal requires 2 to 100 lines.');
        }

        $prepared = [];
        $debitTotal = 0;
        $creditTotal = 0;

        foreach ($lines as $index => $line) {
            $debit = $this->asCents($line['debit']);
            $credit = $this->asCents($line['credit']);

            if (($debit > 0) === ($credit > 0)) {
                $this->fail(
                    'Every line must contain either a debit or a credit.'
                );
            }

            $debitTotal += $debit;
            $creditTotal += $credit;

            if ($debitTotal > 999999999999999999 ||
                $creditTotal > 999999999999999999) {
                $this->fail('Journal total exceeds the supported limit.');
            }

            $account = Account::query()
                ->whereKey($line['account_id'])
                ->lockForUpdate()
                ->first();

            if (!$account ||
                !$account->is_active ||
                !$account->is_postable ||
                ($manual && (!$account->allow_manual_posting || $account->is_control_account)) ||
                $account->children()->exists()) {
                $this->fail(
                    'Journal line ' . ($index + 1) .
                    ' uses an account that is not available for ' . ($manual ? 'manual' : 'operational') . ' posting.'
                );
            }

            if (!empty($line['cost_center_id'])) {
                $center = CostCenter::query()
                    ->whereKey($line['cost_center_id'])
                    ->first();

                if (!$center || !$center->is_active) {
                    $this->fail(
                        'Journal line ' . ($index + 1) .
                        ' has an inactive or missing cost center.'
                    );
                }
            }

            $prepared[] = [
                'line_number' => $index + 1,
                'account_id' => (int) $line['account_id'],
                'cost_center_id' =>
                    $line['cost_center_id'] ?? null,
                'description' => $line['description'] ?? null,
                'debit' => $this->asMoney($debit),
                'credit' => $this->asMoney($credit),
            ];
        }

        if ($debitTotal <= 0 || $debitTotal !== $creditTotal) {
            $this->fail(
                'Total debits and credits must be equal and greater than zero.'
            );
        }

        return [
            'lines' => $prepared,
            'total_debit' => $this->asMoney($debitTotal),
            'total_credit' => $this->asMoney($creditTotal),
        ];
    }

    private function validateDates(
        int $yearId,
        int $periodId,
        string $date,
        bool $requireOpen
    ): array {
        $year = FiscalYear::query()
            ->whereKey($yearId)
            ->lockForUpdate()
            ->firstOrFail();

        $period = AccountingPeriod::query()
            ->whereKey($periodId)
            ->lockForUpdate()
            ->firstOrFail();

        if ((int) $period->fiscal_year_id !== (int) $year->id) {
            $this->fail('Accounting period does not belong to this fiscal year.');
        }

        if (!$year->containsDate($date) ||
            !$period->containsDate($date)) {
            $this->fail(
                'Journal date must fall within its fiscal year and period.'
            );
        }

        if ($year->status === FiscalYear::STATUS_CLOSED ||
            $period->status === AccountingPeriod::STATUS_CLOSED) {
            $this->fail('Closed financial periods cannot be used.');
        }

        if ($requireOpen &&
            (
                $year->status !== FiscalYear::STATUS_OPEN ||
                !$year->is_current ||
                $period->status !== AccountingPeriod::STATUS_OPEN
            )) {
            $this->fail(
                'Posting requires a current, open fiscal year and open accounting period.'
            );
        }

        return [$year, $period];
    }

    public function create(array $data, int $userId): JournalEntry
    {
        return DB::transaction(function () use ($data, $userId) {
            $this->validateDates(
                (int) $data['fiscal_year_id'],
                (int) $data['accounting_period_id'],
                $data['entry_date'],
                false
            );

            $amounts = $this->validateLines($data['lines']);

            $entry = JournalEntry::query()->create([
                'entry_date' => $data['entry_date'],
                'fiscal_year_id' => $data['fiscal_year_id'],
                'accounting_period_id' => $data['accounting_period_id'],
                'currency_id' => $this->usd()->id,
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'],
                'source_type' => 'manual',
                'source_id' => null,
                'status' => JournalEntry::DRAFT,
                'total_debit' => $amounts['total_debit'],
                'total_credit' => $amounts['total_credit'],
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $entry->lines()->createMany($amounts['lines']);
            $this->audit($entry, 'created', $userId);

            return $entry;
        }, 3);
    }

    /** Post a validated consultation source; manual journal approval rules remain separate. */
    public function postConsultation(\App\Models\Consultation $consultation, array $payment, int $userId): array
    {
        return DB::transaction(function () use ($consultation, $payment, $userId) {
            $date = $consultation->consultation_date->toDateString();
            [$year] = $this->validateDates($payment['fiscal_year_id'], $payment['accounting_period_id'], $date, true);
            $currency = $this->usd();
            $net = $consultation->final_charge;
            $paid = $payment['paid_amount'];
            $sources = ['consultation' => [
                ['account_id' => $payment['receivable_account_id'], 'debit' => $net, 'credit' => '0.00'],
                ['account_id' => $payment['revenue_account_id'], 'debit' => '0.00', 'credit' => $consultation->consultation_fee],
            ]];
            if ($this->asCents($consultation->discount_amount) > 0) {
                $sources['consultation'][] = ['account_id' => $payment['discount_account_id'],
                    'debit' => $consultation->discount_amount, 'credit' => '0.00',
                    'description' => 'Approved consultation discount'];
            }
            if ($this->asCents($paid) > 0) {
                $sources['consultation_receipt'] = [
                    ['account_id' => $payment['receipt_account_id'], 'debit' => $paid, 'credit' => '0.00'],
                    ['account_id' => $payment['receivable_account_id'], 'debit' => '0.00', 'credit' => $paid],
                ];
            }
            $entries = [];
            foreach ($sources as $source => $lines) {
                // Source uniqueness prevents a charge or receipt from being posted twice.
                if (JournalEntry::query()->where('source_type', $source)->where('source_id', (string) $consultation->id)->exists()) {
                    $this->fail('This consultation transaction has already been posted.');
                }
                $amounts = $this->validateLines($lines, false);
                $sequence = JournalSequence::query()->firstOrCreate(
                    ['fiscal_year_id' => $year->id, 'journal_type' => 'general'], ['last_number' => 0]
                );
                $sequence = JournalSequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
                $sequence->increment('last_number');
                $entry = JournalEntry::query()->create([
                    'journal_number' => sprintf('GL-%s-%06d', $year->code, $sequence->last_number),
                    'entry_date' => $date, 'fiscal_year_id' => $year->id,
                    'accounting_period_id' => $payment['accounting_period_id'], 'currency_id' => $currency->id,
                    'source_type' => $source, 'source_id' => (string) $consultation->id,
                    'reference' => $consultation->consultation_no,
                    'description' => ($source === 'consultation' ? 'Consultation charge: ' : 'Consultation receipt: ') . $consultation->consultation_no,
                    'status' => JournalEntry::POSTED, 'total_debit' => $amounts['total_debit'], 'total_credit' => $amounts['total_credit'],
                    'created_by' => $userId, 'updated_by' => $userId, 'posted_by' => $userId, 'posted_at' => now(),
                ]);
                $entry->lines()->createMany($amounts['lines']);
                $this->audit($entry, 'posted', $userId);
                $entries[] = $entry;
            }
            return $entries;
        }, 3);
    }

    /** Operational receipt posting reuses the existing period, account, sequence and audit checks. */
    public function postGoodsReceipt(\App\Models\GoodsReceipt $receipt, int $inventoryAccountId, int $grniAccountId, int $userId): ?JournalEntry
    {
        if ($receipt->currency_code !== 'USD') { $this->fail('Goods Receipt posting currently supports USD only; no exchange rate is assumed.'); }
        if ($receipt->accepted_value === '0.00') { return null; }
        return $this->postReceiptJournal($receipt, $receipt->receipt_date->toDateString(), 'goods_receipt', [
            ['account_id'=>$inventoryAccountId,'debit'=>$receipt->accepted_value,'credit'=>'0.00'],
            ['account_id'=>$grniAccountId,'debit'=>'0.00','credit'=>$receipt->accepted_value],
        ], $userId);
    }

    public function reverseGoodsReceipt(\App\Models\GoodsReceipt $receipt, string $date, int $userId): ?JournalEntry
    {
        if (! $receipt->journal_entry_id) {
            if ($receipt->accepted_value !== '0.00') { $this->fail('The original GRN journal is missing.'); }
            return null;
        }
        $original=JournalEntry::lockForUpdate()->findOrFail($receipt->journal_entry_id);
        if ($original->status !== JournalEntry::POSTED || $original->source_type !== 'goods_receipt' || (int)$original->source_id !== $receipt->id || $original->reversal()->exists()) { $this->fail('The original receipt journal cannot be reversed again.'); }
        $lines=$original->lines->map(fn($l)=>['account_id'=>$l->account_id,'debit'=>$l->credit,'credit'=>$l->debit])->all();
        return $this->postReceiptJournal($receipt,$date,'goods_receipt_reversal',$lines,$userId,$original->id);
    }

    public function postStoreTransfer(\App\Models\StoreTransfer $transfer, string $date, bool $receipt, int $userId): ?JournalEntry
    {
        if (DB::transactionLevel() < 1) { $this->fail('Transfer journals require the stock posting transaction.'); }
        if ($transfer->currency_code !== 'USD') { $this->fail('Transfer accounting supports USD only.'); }
        if ($transfer->total_value === '0.00' || $transfer->source_account_id === $transfer->destination_account_id) { return null; }
        return $this->postReceiptJournal($transfer, $date, $receipt ? 'store_transfer_receipt' : 'store_transfer_dispatch', [
            ['account_id' => $receipt ? $transfer->destination_account_id : $transfer->transit_account_id, 'debit' => $transfer->total_value, 'credit' => '0.00'],
            ['account_id' => $receipt ? $transfer->transit_account_id : $transfer->source_account_id, 'debit' => '0.00', 'credit' => $transfer->total_value],
        ], $userId);
    }

    public function postSupplierInvoice(\App\Models\SupplierInvoice $invoice, string $date, array $lines, int $userId, bool $reverse = false): ?JournalEntry
    {
        if(DB::transactionLevel()<1){$this->fail('Supplier invoice posting requires its matching transaction.');}
        if($invoice->currency_code!=='USD'){$this->fail('Supplier invoice accounting currently supports USD only.');}
        if($reverse){
            if(!$invoice->journal_entry_id){if($invoice->total==='0.00'&&$invoice->grni_value==='0.00')return null;$this->fail('The supplier invoice journal is missing.');}
            $original=JournalEntry::with('lines')->lockForUpdate()->findOrFail($invoice->journal_entry_id);
            if($original->status!=='posted'||$original->source_type!=='supplier_invoice'||(int)$original->source_id!==$invoice->id||$original->reversal()->exists()){$this->fail('The original supplier invoice journal cannot be reversed again.');}
            $lines=$original->lines->map(fn($l)=>['account_id'=>$l->account_id,'debit'=>$l->credit,'credit'=>$l->debit])->all();
        }
        $lines=array_values(array_filter($lines,fn($l)=>$l['debit']!=='0.00'||$l['credit']!=='0.00'));
        if(!$lines)return null;
        return $this->postReceiptJournal($invoice,$date,$reverse?'supplier_invoice_reversal':'supplier_invoice',$lines,$userId,$reverse?$invoice->journal_entry_id:null);
    }

    public function postSupplierPayment(\App\Models\SupplierPayment $payment, string $date, array $lines, int $userId, bool $reverse=false): JournalEntry
    {
        if(DB::transactionLevel()<1 || $payment->currency_code!=='USD') $this->fail('Supplier payment posting requires a matching USD transaction.');
        if($reverse){
            $original=JournalEntry::with('lines')->lockForUpdate()->findOrFail($payment->journal_entry_id);
            if($original->status!=='posted'||$original->source_type!=='supplier_payment'||(int)$original->source_id!==$payment->id||$original->reversal()->exists()) $this->fail('The original supplier payment journal cannot be reversed again.');
            $lines=$original->lines->map(fn($l)=>['account_id'=>$l->account_id,'debit'=>$l->credit,'credit'=>$l->debit])->all();
        }
        return $this->postReceiptJournal($payment,$date,$reverse?'supplier_payment_reversal':'supplier_payment',$lines,$userId,$reverse?$payment->journal_entry_id:null);
    }

    public function postOpdBill(\App\Models\OpdBill $bill, array $charge, array $receipt, int $userId, string $patientReference): void
    {
        DB::transaction(function () use ($bill, $charge, $receipt, $userId, $patientReference) {
            $this->postReceiptJournal($bill, $bill->bill_date, 'opd_'.$bill->service_area.'_charge', $charge, $userId, context: $patientReference);
            if ($receipt) {
                $this->postReceiptJournal($bill, $bill->bill_date, 'opd_'.$bill->service_area.'_receipt', $receipt, $userId, context: $patientReference);
            }
        });
    }

    public function postOpdCollection(\App\Models\OpdBill $bill, string $key, array $lines, int $userId, string $patientReference): JournalEntry
    {
        return $this->postReceiptJournal($bill, now('Africa/Mogadishu')->toDateString(),
            'opd_'.$bill->service_area.'_collection', $lines, $userId,
            context: $patientReference, sourceId: $bill->id.':'.$key);
    }

    public function postPharmacy(\App\Models\PharmacySale $sale, string $date, array $lines, int $userId, string $source='pharmacy_sale', ?string $sourceId=null): JournalEntry
    {
        return $this->postReceiptJournal($sale,$date,$source,$lines,$userId,context:$sale->patient?->uhid ?? $sale->customer_name ?? 'Walk-in customer',sourceId:$sourceId);
    }

    public function postInpatientDeposit(\App\Models\InpatientAdmission $admission, string $date, array $lines, int $userId): JournalEntry
    {
        if (DB::transactionLevel() < 1) { $this->fail('Admission deposits require the admission transaction.'); }
        return $this->postReceiptJournal($admission, $date, 'inpatient_admission_deposit', $lines, $userId, context: $admission->patient->uhid);
    }

    /** IPD Billing: payments and refunds (sourceId payment id) and the Discharge Approval charges (sourceId bill id). */
    public function postInpatientBill(\App\Models\InpatientAdmission $admission, string $date, string $source, string $sourceId, array $lines, int $userId): JournalEntry
    {
        if (DB::transactionLevel() < 1) { $this->fail('IPD billing journals require the bill transaction.'); }
        return $this->postReceiptJournal($admission, $date, $source, $lines, $userId, context: $admission->patient->uhid, sourceId: $sourceId);
    }

    private function postReceiptJournal(\App\Models\GoodsReceipt|\App\Models\StoreTransfer|\App\Models\SupplierInvoice|\App\Models\SupplierPayment|\App\Models\OpdBill|\App\Models\PharmacySale|\App\Models\InpatientAdmission $receipt, string $date, string $source, array $lines, int $userId, ?int $reversalId=null, ?string $context = null, ?string $sourceId = null): JournalEntry
    {
        $sourceId ??= (string) $receipt->id;
        return DB::transaction(function()use($receipt,$date,$source,$lines,$userId,$reversalId,$context,$sourceId){
            $periods=AccountingPeriod::where('status',AccountingPeriod::STATUS_OPEN)->whereDate('start_date','<=',$date)->whereDate('end_date','>=',$date)
                ->whereHas('fiscalYear',fn($q)=>$q->where('status',FiscalYear::STATUS_OPEN)->where('is_current',true))->get();
            if($periods->count()!==1){$this->fail('Receipt posting requires exactly one matching open period in the current open fiscal year.');}
            $period=$periods[0];[$year]=$this->validateDates($period->fiscal_year_id,$period->id,$date,true);
            if(JournalEntry::where('source_type',$source)->where('source_id',$sourceId)->exists()){$this->fail('This receipt source already has a journal.');}
            $amounts=$this->validateLines($lines,false);
            $sequence=JournalSequence::firstOrCreate(['fiscal_year_id'=>$year->id,'journal_type'=>'general'],['last_number'=>0]);
            $sequence=JournalSequence::whereKey($sequence->id)->lockForUpdate()->firstOrFail();$sequence->increment('last_number');
            $reference = match (true) {
                $receipt instanceof \App\Models\InpatientAdmission => $receipt->admission_number,
                $receipt instanceof \App\Models\PharmacySale => $receipt->reference(),
                $receipt instanceof \App\Models\OpdBill => $receipt->reference(),
                $receipt instanceof \App\Models\SupplierPayment => $receipt->payment_no,
                $receipt instanceof \App\Models\SupplierInvoice => $receipt->invoice_no,
                $receipt instanceof \App\Models\StoreTransfer => $receipt->transfer_no,
                default => $receipt->grn_no,
            };
            $entry=JournalEntry::create(['journal_number'=>sprintf('GL-%s-%06d',$year->code,$sequence->last_number),'entry_date'=>$date,'fiscal_year_id'=>$year->id,'accounting_period_id'=>$period->id,'currency_id'=>$this->usd()->id,
                'source_type'=>$source,'source_id'=>$sourceId,'reference'=>$reference,'description'=>str_replace('_', ' ', $source).': '.$reference.($context ? ' · '.$context : ''),'reversal_of_id'=>$reversalId,
                'status'=>JournalEntry::POSTED,'total_debit'=>$amounts['total_debit'],'total_credit'=>$amounts['total_credit'],'created_by'=>$userId,'updated_by'=>$userId,'posted_by'=>$userId,'posted_at'=>now()]);
            $entry->lines()->createMany($amounts['lines']);$this->audit($entry,$reversalId?'receipt_reversed':'receipt_posted',$userId);return $entry;
        },3);
    }

    public function update(
        JournalEntry $entry,
        array $data,
        int $userId
    ): void {
        DB::transaction(function () use ($entry, $data, $userId) {
            $entry = JournalEntry::query()
                ->lockForUpdate()->findOrFail($entry->id);

            $this->assertManual($entry);

            if ($entry->status !== JournalEntry::DRAFT ||
                $entry->reversal_of_id !== null) {
                $this->fail('Only ordinary draft journals can be edited.');
            }

            $this->validateDates(
                (int) $data['fiscal_year_id'],
                (int) $data['accounting_period_id'],
                $data['entry_date'],
                false
            );

            $amounts = $this->validateLines($data['lines']);

            $before = [
                'entry_date' => $entry->entry_date->toDateString(),
                'status' => $entry->status,
                'total_debit' => $entry->total_debit,
                'total_credit' => $entry->total_credit,
                'lines' => $entry->lines()->get()->toArray(),
            ];

            $entry->fill([
                'entry_date' => $data['entry_date'],
                'fiscal_year_id' => $data['fiscal_year_id'],
                'accounting_period_id' => $data['accounting_period_id'],
                'reference' => $data['reference'] ?? null,
                'description' => $data['description'],
                'total_debit' => $amounts['total_debit'],
                'total_credit' => $amounts['total_credit'],
                'updated_by' => $userId,
            ])->save();

            $entry->lines()->delete();
            $entry->lines()->createMany($amounts['lines']);

            $this->audit($entry, 'updated', $userId, $before);
        }, 3);
    }

    private function assertManual(JournalEntry $entry): void
    {
        if ($entry->source_type !== 'manual') {
            $this->fail(
                'This journal belongs to an operational module.'
            );
        }
    }

    public function submit(JournalEntry $entry, int $userId): void
    {
        DB::transaction(function () use ($entry, $userId) {
            $entry = JournalEntry::query()
                ->lockForUpdate()->findOrFail($entry->id);

            $this->assertManual($entry);

            if ($entry->status !== JournalEntry::DRAFT) {
                $this->fail('Only draft journals can be submitted.');
            }

            $this->validateDates(
                $entry->fiscal_year_id,
                $entry->accounting_period_id,
                $entry->entry_date->toDateString(),
                false
            );

            $amounts = $this->validateLines(
                $entry->lines()->get()->map(fn ($line) => [
                    'account_id' => $line->account_id,
                    'cost_center_id' => $line->cost_center_id,
                    'description' => $line->description,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ])->all()
            );

            $before = ['status' => $entry->status];

            $entry->status = JournalEntry::SUBMITTED;
            $entry->total_debit = $amounts['total_debit'];
            $entry->total_credit = $amounts['total_credit'];
            $entry->submitted_by = $userId;
            $entry->submitted_at = now();
            $entry->updated_by = $userId;
            $entry->save();

            $this->audit($entry, 'submitted', $userId, $before);
        }, 3);
    }

    public function approve(JournalEntry $entry, int $userId): void
    {
        DB::transaction(function () use ($entry, $userId) {
            $entry = JournalEntry::query()
                ->lockForUpdate()->findOrFail($entry->id);

            $this->assertManual($entry);

            if ($entry->status !== JournalEntry::SUBMITTED) {
                $this->fail('Only submitted journals can be approved.');
            }

            if ((int) $entry->created_by === $userId) {
                $this->fail('The journal creator cannot approve their own journal.');
            }

            $this->validateDates(
                $entry->fiscal_year_id,
                $entry->accounting_period_id,
                $entry->entry_date->toDateString(),
                false
            );

            $this->validateLines(
                $entry->lines()->get()->map(fn ($line) => [
                    'account_id' => $line->account_id,
                    'cost_center_id' => $line->cost_center_id,
                    'description' => $line->description,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ])->all()
            );

            $before = ['status' => $entry->status];

            $entry->status = JournalEntry::APPROVED;
            $entry->approved_by = $userId;
            $entry->approved_at = now();
            $entry->updated_by = $userId;
            $entry->save();

            $this->audit($entry, 'approved', $userId, $before);
        }, 3);
    }

    public function post(JournalEntry $entry, int $userId): void
    {
        DB::transaction(function () use ($entry, $userId) {
            $entry = JournalEntry::query()
                ->lockForUpdate()->findOrFail($entry->id);

            $this->assertManual($entry);

            if ($entry->status !== JournalEntry::APPROVED) {
                $this->fail('Only approved journals can be posted.');
            }

            if ((int) $entry->approved_by === $userId) {
                $this->fail(
                    'The approving user cannot also post this journal.'
                );
            }

            [$year] = $this->validateDates(
                $entry->fiscal_year_id,
                $entry->accounting_period_id,
                $entry->entry_date->toDateString(),
                true
            );

            if ($entry->currency?->code !== 'USD') {
                $this->fail('Only USD journals are supported.');
            }

            $amounts = $this->validateLines(
                $entry->lines()->get()->map(fn ($line) => [
                    'account_id' => $line->account_id,
                    'cost_center_id' => $line->cost_center_id,
                    'description' => $line->description,
                    'debit' => $line->debit,
                    'credit' => $line->credit,
                ])->all()
            );

            if (
                $entry->total_debit !== $amounts['total_debit'] ||
                $entry->total_credit !== $amounts['total_credit']
            ) {
                $this->fail('Stored journal totals do not match its lines.');
            }

            $sequence = JournalSequence::query()->firstOrCreate(
                [
                    'fiscal_year_id' => $year->id,
                    'journal_type' => 'general',
                ],
                ['last_number' => 0]
            );

            $sequence = JournalSequence::query()
                ->whereKey($sequence->id)
                ->lockForUpdate()
                ->firstOrFail();

            $sequence->last_number++;
            $sequence->save();

            $before = ['status' => $entry->status];

            $entry->journal_number = sprintf(
                'GL-%s-%06d',
                $year->code,
                $sequence->last_number
            );
            $entry->status = JournalEntry::POSTED;
            $entry->posted_by = $userId;
            $entry->posted_at = now();
            $entry->updated_by = $userId;
            $entry->save();

            $this->audit($entry, 'posted', $userId, $before);
        }, 3);
    }

    public function cancel(JournalEntry $entry, int $userId): void
    {
        DB::transaction(function () use ($entry, $userId) {
            $entry = JournalEntry::query()
                ->lockForUpdate()->findOrFail($entry->id);

            $this->assertManual($entry);

            if (!in_array(
                $entry->status,
                [JournalEntry::DRAFT, JournalEntry::SUBMITTED],
                true
            )) {
                $this->fail('Only draft or submitted journals can be cancelled.');
            }

            $before = ['status' => $entry->status];

            $entry->status = JournalEntry::CANCELLED;
            $entry->cancelled_by = $userId;
            $entry->cancelled_at = now();
            $entry->updated_by = $userId;
            $entry->save();

            $this->audit($entry, 'cancelled', $userId, $before);
        }, 3);
    }

    public function prepareReversal(
        JournalEntry $original,
        array $data,
        int $userId
    ): JournalEntry {
        return DB::transaction(function () use (
            $original, $data, $userId
        ) {
            $original = JournalEntry::query()
                ->lockForUpdate()
                ->findOrFail($original->id);

            $this->assertManual($original);

            if ($original->status !== JournalEntry::POSTED) {
                $this->fail('Only posted journals can be reversed.');
            }

            if ($original->reversal_of_id !== null) {
                $this->fail('A reversing journal cannot itself be reversed here.');
            }

            if ($original->reversal()->exists()) {
                $this->fail(
                    'A reversing journal has already been created for this entry.'
                );
            }

            $this->validateDates(
                (int) $data['fiscal_year_id'],
                (int) $data['accounting_period_id'],
                $data['entry_date'],
                true
            );

            $reversalLines = $original->lines()->get()
                ->map(fn ($line) => [
                    'account_id' => $line->account_id,
                    'cost_center_id' => $line->cost_center_id,
                    'description' => 'Reversal: ' . (
                            $line->description ?? $original->description
                        ),
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                ])->all();

            $amounts = $this->validateLines($reversalLines);

            $reversal = JournalEntry::query()->create([
                'entry_date' => $data['entry_date'],
                'fiscal_year_id' => $data['fiscal_year_id'],
                'accounting_period_id' => $data['accounting_period_id'],
                'currency_id' => $original->currency_id,
                'source_type' => 'manual',
                'reference' => $original->journal_number,
                'description' => 'Reversal of ' .
                    $original->journal_number . ': ' . $data['reason'],
                'reversal_of_id' => $original->id,
                'status' => JournalEntry::DRAFT,
                'total_debit' => $amounts['total_debit'],
                'total_credit' => $amounts['total_credit'],
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            $reversal->lines()->createMany($amounts['lines']);

            $this->audit($reversal, 'reversal_prepared', $userId);

            return $reversal;
        }, 3);
    }
}
