<?php

namespace App\Services\Pharmacy;

use App\Models\InventoryMovement;
use App\Models\JournalEntry;
use App\Models\PharmacySale;
use Brick\Math\BigDecimal as D;
use Illuminate\Support\Facades\DB;

class Reconciliation
{
    public function check(PharmacySale $sale): array
    {
        if ($sale->status !== 'finalized') {
            return ['status' => 'Draft', 'stock' => false, 'cost' => false, 'revenue' => false, 'journal' => false];
        }
        $stock = true;
        $cost = D::zero();
        $a = $sale->account_snapshot;
        $count = 0;
        foreach ($sale->items()->with('batches')->get() as $line) {
            $qty = D::zero();
            $lineCost = D::zero();
            foreach ($line->batches as $allocation) {
                $count++;
                $m = InventoryMovement::find($allocation->movement_id);
                $stock = $stock && $m && $m->source_type === 'pharmacy_sale' && (int) $m->source_id === $sale->id && (int) $m->source_line_id === $allocation->id && $m->movement_type === 'pharmacy_dispensing_out' && $m->inventory_batch_id === $allocation->inventory_batch_id && $m->journal_entry_id === $sale->journal_entry_id && D::of($m->quantity)->negated()->isEqualTo($allocation->quantity) && D::of($m->total_value)->negated()->isEqualTo($allocation->cost_total);
                $qty = $qty->plus($allocation->quantity);
                $lineCost = $lineCost->plus($allocation->cost_total);
            }
            $stock = $stock && $qty->isEqualTo($line->quantity) && $lineCost->isEqualTo($line->cost_total);
            $cost = $cost->plus($lineCost);
        }
        $stock = $stock && InventoryMovement::where('source_type', 'pharmacy_sale')->where('source_id', $sale->id)->count() === $count;
        $j = JournalEntry::with('lines')->find($sale->journal_entry_id);
        $sum = fn ($account, $side) => $j?->lines->where('account_id', $account)->reduce(fn ($t, $l) => $t->plus($l->$side), D::zero()) ?? D::zero();
        $debit = $j?->lines->reduce(fn ($t, $l) => $t->plus($l->debit), D::zero()) ?? D::zero();
        $credit = $j?->lines->reduce(fn ($t, $l) => $t->plus($l->credit), D::zero()) ?? D::zero();
        $journal = $j && $j->status === 'posted' && $j->source_type === 'pharmacy_sale' && (string) $j->source_id === (string) $sale->id && $debit->isEqualTo($credit) && $debit->isEqualTo($j->total_debit) && $credit->isEqualTo($j->total_credit);
        $costOk = $cost->isEqualTo($sale->cost_total) && $sum($a['inventory'], 'credit')->isEqualTo($cost) && $sum($a['cogs'], 'debit')->isEqualTo($cost);
        $revenue = $sum($a['revenue'], 'credit')->isEqualTo($sale->gross_amount) && $sum($sale->payment_account_id, 'debit')->isEqualTo($sale->paid_amount) && $sum($a['receivable'] ?? null, 'debit')->isEqualTo($sale->outstanding_amount) && $sum($a['discount'] ?? null, 'debit')->isEqualTo($sale->discount_amount);

        return ['status' => $stock && $costOk && $revenue && $journal ? 'Matched' : 'DISCREPANCY', 'stock' => (bool) $stock, 'cost' => $costOk, 'revenue' => $revenue, 'journal' => (bool) $journal];
    }

    public function trialBalance(): array
    {
        $q = DB::table('journal_entry_lines as l')->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')->join('currencies as c', 'c.id', '=', 'j.currency_id')->where('j.status', 'posted')->where('c.code', 'USD');
        $totals = $q->selectRaw('COALESCE(SUM(l.debit),0) debit,COALESCE(SUM(l.credit),0) credit')->first();

        return ['debit' => (string) D::of($totals->debit)->toScale(2), 'credit' => (string) D::of($totals->credit)->toScale(2), 'balanced' => D::of($totals->debit)->isEqualTo($totals->credit)];
    }
}
