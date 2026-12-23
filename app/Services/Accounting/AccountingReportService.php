<?php

namespace App\Services\Accounting;

use DomainException;
use Illuminate\Support\Facades\DB;

class AccountingReportService
{
    /** Account/month aggregates for dashboards use the report's posted USD boundary. */
    public function monthlyAccounts(string $to): \Illuminate\Support\Collection
    {
        return DB::table('journal_entry_lines as line')
            ->join('journal_entries as journal', 'journal.id', '=', 'line.journal_entry_id')
            ->join('currencies as currency', 'currency.id', '=', 'journal.currency_id')
            ->where('currency.code', 'USD')->where('journal.status', 'posted')->where('journal.entry_date', '<=', $to)
            ->select('line.account_id')->selectRaw('SUBSTR(journal.entry_date, 1, 7) as month')
            ->selectRaw('ROUND(SUM(line.debit) * 100, 0) as debit_cents, ROUND(SUM(line.credit) * 100, 0) as credit_cents')
            ->groupBy('line.account_id')->groupByRaw('SUBSTR(journal.entry_date, 1, 7)')->get();
    }
    // Accumulate exact integer cents; never calculate financial totals with floats.
    private function cents(string $value): int
    {
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value)) {
            throw new DomainException('A posted journal contains an invalid amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');
        $digits = ltrim($whole.str_pad($fraction, 2, '0'), '0') ?: '0';
        if (strlen($digits) > strlen((string) PHP_INT_MAX) || (strlen($digits) === strlen((string) PHP_INT_MAX) && strcmp($digits, (string) PHP_INT_MAX) > 0)) {
            throw new DomainException('The report amount exceeds the supported reporting limit.');
        }
        return (int) $digits;
    }

    private function add(int $left, int $right): int
    {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < -PHP_INT_MAX - $right)) {
            throw new DomainException('The report total exceeds the supported reporting limit.');
        }
        return $left + $right;
    }

    public function generate(string $from, string $to, ?int $accountId = null, bool $details = false, bool $showZero = false): array
    {
        return DB::transaction(function () use ($from, $to, $accountId, $details, $showZero) {
            $accounts = [];
            $query = DB::table('journal_entry_lines as line')
                ->join('journal_entries as journal', 'journal.id', '=', 'line.journal_entry_id')
                ->join('accounts as account', 'account.id', '=', 'line.account_id')
                ->join('currencies as currency', 'currency.id', '=', 'journal.currency_id')
                ->where('currency.code', 'USD')
                ->where('journal.status', 'posted')->whereDate('journal.entry_date', '<=', $to)
                ->when($accountId, fn ($query) => $query->where('account.id', $accountId))
                ->select(['account.id as account_id', 'account.account_code', 'account.account_name',
                    'journal.id as journal_id', 'journal.entry_date', 'journal.journal_number', 'journal.reference',
                    'journal.source_type', 'journal.source_id', 'journal.description as journal_description',
                    'line.line_number', 'line.description', 'line.debit', 'line.credit'])
                ->orderBy('account.account_code')->orderBy('account.id')->orderBy('journal.entry_date')
                ->orderBy('journal.id')->orderBy('line.line_number');
            foreach ($query->cursor() as $line) {
                $id = $line->account_id;
                $accounts[$id] ??= ['id' => $id, 'code' => $line->account_code, 'name' => $line->account_name,
                    'opening' => 0, 'debit' => 0, 'credit' => 0, 'closing' => 0, 'entries' => []];
                $account = &$accounts[$id];
                $debit = $this->cents((string) $line->debit);
                $credit = $this->cents((string) $line->credit);
                $movement = $debit - $credit;
                $account['closing'] = $this->add($account['closing'], $movement);
                if ($line->entry_date < $from) {
                    $account['opening'] = $this->add($account['opening'], $movement);
                } else {
                    $account['debit'] = $this->add($account['debit'], $debit);
                    $account['credit'] = $this->add($account['credit'], $credit);
                    if ($details) {
                        $account['entries'][] = ['date' => $line->entry_date, 'journal_number' => $line->journal_number,
                            'reference' => $line->reference, 'description' => $line->description ?: $line->journal_description,
                            'source' => ucwords(str_replace('_', ' ', $line->source_type)), 'source_id' => $line->source_id,
                            'debit' => $debit, 'credit' => $credit, 'balance' => $account['closing']];
                    }
                }
                unset($account);
            }
            if ($showZero) {
                foreach (DB::table('accounts')->where('is_postable', true)->when($accountId, fn ($query) => $query->where('id', $accountId))->get() as $account) {
                    $accounts[$account->id] ??= ['id' => $account->id, 'code' => $account->account_code, 'name' => $account->account_name,
                        'opening' => 0, 'debit' => 0, 'credit' => 0, 'closing' => 0, 'entries' => []];
                }
            }
            $accounts = array_values(array_filter($accounts, fn ($account) => $showZero || $account['opening'] !== 0 || $account['debit'] !== 0 || $account['credit'] !== 0));
            usort($accounts, fn ($a, $b) => strcmp($a['code'], $b['code']) ?: $a['id'] <=> $b['id']);
            $totals = array_fill_keys(['opening_debit', 'opening_credit', 'debit', 'credit', 'closing_debit', 'closing_credit'], 0);
            foreach ($accounts as $account) {
                foreach (['debit', 'credit'] as $side) $totals[$side] = $this->add($totals[$side], $account[$side]);
                foreach (['opening', 'closing'] as $stage) {
                    $side = $account[$stage] >= 0 ? 'debit' : 'credit';
                    $totals[$stage.'_'.$side] = $this->add($totals[$stage.'_'.$side], abs($account[$stage]));
                }
            }
            $checks = [];
            foreach (['opening' => ['opening_debit', 'opening_credit'], 'period' => ['debit', 'credit'], 'closing' => ['closing_debit', 'closing_credit']] as $stage => [$debitKey, $creditKey]) {
                $checks[$stage] = ['balanced' => $totals[$debitKey] === $totals[$creditKey],
                    'difference' => $totals[$debitKey] - $totals[$creditKey]];
            }
            return ['accounts' => $accounts, 'totals' => $totals,
                'balanced' => $totals['closing_debit'] === $totals['closing_credit'],
                'difference' => $totals['closing_debit'] - $totals['closing_credit'], 'checks' => $checks];
        });
    }

    public static function money(int $cents): string
    {
        $digits = (string) abs($cents);
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);
        return ($cents < 0 ? '-' : '').$whole.'.'.substr($digits, -2);
    }
}
