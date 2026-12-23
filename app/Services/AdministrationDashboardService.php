<?php

namespace App\Services;

use App\Models\{Account, AccountingSetting, Consultation, JournalEntry, User};
use App\Services\Accounting\AccountingReportService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdministrationDashboardService
{
    public function build(User $user, int $year, int $month): array
    {
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, config('app.timezone'));
        $next = $start->addMonth();
        $operations = [];
        $operations['New Patients Registered'] = DB::table('patients')->where('created_at', '>=', $start)->where('created_at', '<', $next)->count();
        $visits = DB::table('consultations')->where('consultation_date', '>=', $start)->where('consultation_date', '<', $next);
        $counts = (clone $visits)->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN visit_type = 'first_visit' THEN 1 ELSE 0 END) as first_visits")
            ->selectRaw("SUM(CASE WHEN visit_type = 'follow_up' THEN 1 ELSE 0 END) as follow_ups")
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed")
            ->selectRaw("SUM(CASE WHEN status IN ('waiting','pending','in_progress') THEN 1 ELSE 0 END) as pending")->first();
        foreach (['Total OPD Consultations'=>'total', 'First Visits'=>'first_visits', 'Follow-Up Visits'=>'follow_ups', 'Completed Consultations'=>'completed', 'Pending Consultations'=>'pending'] as $label=>$key) {
            $operations[$label] = (int) $counts->$key;
        }
        foreach (['Laboratory Orders'=>'laboratory', 'Pharmacy Prescriptions'=>'prescription'] as $label=>$kind) {
            $operations[$label] = Schema::hasTable('clinical_orders')
                ? DB::table('clinical_orders')->where('kind', $kind)->where('status', '!=', 'cancelled')
                    ->where('created_at', '>=', $start)->where('created_at', '<', $next)->count() : null;
        }
        $result = ['year'=>$year, 'month'=>$month, 'label'=>$start->format('F Y'), 'operations'=>$operations, 'finance'=>null];
        $permissions = app(PermissionService::class);
        // Both reports are needed to disclose monthly activity and cumulative balances.
        if (!$permissions->canView($user, 'accounting.reports.general-ledger')
            || !$permissions->canView($user, 'accounting.reports.trial-balance')) {
            return $result;
        }
        $result['finance'] = $this->financials($year, $month, $permissions->canView($user, 'accounting.journals.index'));
        return $result;
    }

    public function financials(int $year, int $month, bool $journalLinks = false): array
    {
        return DB::transaction(fn () => $this->financialSnapshot($year, $month, $journalLinks));
    }

    private function financialSnapshot(int $year, int $month, bool $journalLinks): array
    {
        $from = sprintf('%04d-%02d-01', $year, $month);
        $end = CarbonImmutable::parse($from)->endOfMonth()->toDateString();
        $yearEnd = sprintf('%04d-12-31', $year);
        $rows = app(AccountingReportService::class)->monthlyAccounts($yearEnd);
        $accounts = Account::with('accountType')->get()->keyBy('id');
        $mappings = AccountingSetting::whereNotNull('account_id')->get();
        $ids = function (string $group, string $key) use ($mappings) {
            return $mappings->where('setting_group', $group)->where('setting_key', $key)->pluck('account_id')->unique()->all();
        };
        $cash = $mappings->whereIn('setting_group', ['receipts','payments'])->pluck('account_id')->unique()->all();
        foreach ($accounts as $account) {
            $parent = $account;
            $seen = [];
            while ($parent && !isset($seen[$parent->id])) {
                $seen[$parent->id] = true;
                if (preg_match('/cash (and|&) (cash equivalents|bank)/i', $parent->account_name)) {
                    $cash[] = $account->id;
                    break;
                }
                $parent = $accounts->get($parent->parent_id);
            }
        }
        $cash = array_values(array_filter(array_unique($cash), fn ($id) => $accounts->get($id)?->accountType?->category === 'asset'));
        $series = ['revenue'=>array_fill(0,12,0), 'expenses'=>array_fill(0,12,0), 'inflow'=>array_fill(0,12,0), 'outflow'=>array_fill(0,12,0)];
        $revenue = $expenses = $difference = 0;
        $balances = [];
        foreach ($rows as $row) {
            $debit = (int) $row->debit_cents;
            $credit = (int) $row->credit_cents;
            $category = $accounts->get($row->account_id)?->accountType?->category;
            if ($row->month <= substr($end,0,7)) {
                $balances[$row->account_id] = ($balances[$row->account_id] ?? 0) + $debit - $credit;
                $difference += $debit - $credit;
            }
            if (substr($row->month,0,4) === (string) $year) {
                $index = (int) substr($row->month,5,2) - 1;
                if ($category === 'revenue') $series['revenue'][$index] += $credit - $debit;
                if ($category === 'expense') $series['expenses'][$index] += $debit - $credit;
            }
            if ($row->month === substr($from,0,7)) {
                if ($category === 'revenue') $revenue += $credit - $debit;
                if ($category === 'expense') $expenses += $debit - $credit;
            }
        }
        $balance = fn (array $accountIds, int $sign = 1) => $accountIds ? array_sum(array_map(fn ($id) => ($balances[$id] ?? 0) * $sign, $accountIds)) : null;
        $receivable = $ids('billing', 'receivable_account');
        $payable = $ids('procurement', 'payable_account');
        $grni = $ids('procurement', 'grni_account');
        $health = ['GRNI Outstanding Balance'=>$balance($grni,-1), 'Ledger debit / credit difference'=>$difference,
            'Unpaid Consultation Balances'=>null, 'Outstanding Supplier Invoices'=>null, 'Overdue Supplier Invoices'=>null];
        if ($receivable) {
            $health['Unpaid Consultation Balances'] = (int) DB::table('journal_entry_lines as line')
                ->join('journal_entries as journal','journal.id','=','line.journal_entry_id')
                ->join('currencies as currency','currency.id','=','journal.currency_id')
                ->where('journal.status','posted')->where('currency.code','USD')->where('journal.entry_date','<=',$end)
                ->whereIn('line.account_id',$receivable)->whereIn('journal.source_type',['consultation','consultation_receipt'])
                ->selectRaw('COALESCE(ROUND(SUM(line.debit - line.credit) * 100, 0),0) as amount')->value('amount');
        }
        if (Schema::hasTable('supplier_invoices') && Schema::hasTable('supplier_payment_allocations')) {
            $payments = DB::table('supplier_payment_allocations as allocation')
                ->join('supplier_payments as payment','payment.id','=','allocation.supplier_payment_id')
                ->join('journal_entries as journal','journal.id','=','payment.journal_entry_id')
                ->where('journal.status','posted')->where('journal.entry_date','<=',$end)
                ->where(fn($q)=>$q->whereNull('payment.reversal_date')->orWhere('payment.reversal_date','>',$end))
                ->select('allocation.supplier_invoice_id')->selectRaw('SUM(allocation.amount) as paid')
                ->groupBy('allocation.supplier_invoice_id');
            $outstanding = DB::table('supplier_invoices as invoice')
                ->join('journal_entries as journal','journal.id','=','invoice.journal_entry_id')
                ->join('journal_entry_lines as liability', function ($join) {
                    $join->on('liability.journal_entry_id','=','journal.id')->on('liability.account_id','=','invoice.payable_account_id');
                })
                ->join('currencies as currency','currency.id','=','journal.currency_id')
                ->leftJoinSub($payments,'payments',fn($join)=>$join->on('payments.supplier_invoice_id','=','invoice.id'))
                ->where('journal.status','posted')->where('currency.code','USD')->where('journal.entry_date','<=',$end)
                ->where(fn($q)=>$q->whereNull('invoice.reversal_date')->orWhere('invoice.reversal_date','>',$end));
            $totals = $outstanding->selectRaw('ROUND(SUM(liability.credit - liability.debit - COALESCE(payments.paid,0)) * 100,0) as outstanding')
                ->selectRaw('ROUND(SUM(CASE WHEN invoice.due_date < ? THEN liability.credit - liability.debit - COALESCE(payments.paid,0) ELSE 0 END) * 100,0) as overdue',[$end])->first();
            $health['Outstanding Supplier Invoices'] = (int)($totals->outstanding ?? 0);
            $health['Overdue Supplier Invoices'] = (int)($totals->overdue ?? 0);
        }
        $serviceRevenue = [];
        $claimed = [];
        foreach (['consultation'=>'Consultation', 'laboratory'=>'Laboratory', 'radiology'=>'Radiology', 'pharmacy'=>'Pharmacy'] as $area=>$label) {
            $revenueIds = $ids($area === 'consultation' ? 'billing' : $area, $area === 'consultation' ? 'consultation_revenue_account' : 'revenue_account');
            $discountIds = $ids($area === 'consultation' ? 'billing' : $area, $area === 'consultation' ? 'consultation_discount_account' : 'discount_account');
            $all = array_unique([...$revenueIds, ...$discountIds]);
            if (array_intersect($all, $claimed)) {
                $serviceRevenue[$label] = null;
                continue;
            }
            $claimed = array_unique([...$claimed, ...$all]);
            $serviceRevenue[$label] = $revenueIds ? $rows->where('month', substr($from,0,7))->whereIn('account_id', $all)
                ->sum(fn ($row) => (int)$row->credit_cents - (int)$row->debit_cents) : null;
        }
        $serviceRevenue['Other hospital services'] = $revenue - array_sum(array_filter($serviceRevenue, fn ($value) => $value !== null));
        // Net cash-side movement per journal excludes transfers between configured cash accounts.
        if ($cash) {
            $cashRows = DB::table('journal_entry_lines as line')->join('journal_entries as journal','journal.id','=','line.journal_entry_id')
                ->join('currencies as currency','currency.id','=','journal.currency_id')
                ->where('journal.status','posted')->where('currency.code','USD')->whereIn('line.account_id',$cash)
                ->whereBetween('journal.entry_date', [sprintf('%04d-01-01',$year), $yearEnd])
                ->select('journal.id','journal.entry_date')->selectRaw('ROUND(SUM(line.debit - line.credit) * 100, 0) as cents')
                ->groupBy('journal.id','journal.entry_date')->get();
            foreach ($cashRows as $row) {
                $index = (int)substr($row->entry_date,5,2)-1;
                $series[$row->cents >= 0 ? 'inflow' : 'outflow'][$index] += abs((int)$row->cents);
            }
        }
        $consultationTrend = ['first'=>array_fill(0,12,0), 'follow'=>array_fill(0,12,0)];
        $trend = DB::table('consultations')->where('status','!=','cancelled')
            ->where('consultation_date','>=', $year.'-01-01 00:00:00')->where('consultation_date','<', ($year+1).'-01-01 00:00:00')
            ->select('visit_type')->selectRaw('SUBSTR(consultation_date, 6, 2) as month, COUNT(*) as total')
            ->groupBy('visit_type')->groupByRaw('SUBSTR(consultation_date, 6, 2)')->get();
        foreach ($trend as $row) $consultationTrend[$row->visit_type === 'first_visit' ? 'first' : 'follow'][(int)$row->month-1] = $row->total;
        $recent = JournalEntry::where('status','posted')->whereHas('currency', fn ($q) => $q->where('code','USD'))
            ->whereBetween('entry_date',[$from,$end])->latest('entry_date')->latest('id')->limit(8)->get();
        $revenueConfigured = $accounts->contains(fn ($account) => $account->accountType?->category === 'revenue');
        $expenseConfigured = $accounts->contains(fn ($account) => $account->accountType?->category === 'expense');
        return [
            'metrics'=>['Total Revenue'=>$revenueConfigured ? $revenue : null, 'Total Expenses'=>$expenseConfigured ? $expenses : null,
                'Net Profit / Loss'=>$revenueConfigured && $expenseConfigured ? $revenue-$expenses : null,
                'Cash & Bank Balance'=>$balance($cash), 'Accounts Receivable'=>$balance($receivable), 'Accounts Payable'=>$balance($payable,-1)],
            'services'=>$serviceRevenue, 'series'=>$series, 'consultations'=>$consultationTrend,
            'health'=>$health,
            'recent'=>$recent, 'journalLinks'=>$journalLinks, 'hasPosted'=>$rows->where('month', substr($from,0,7))->isNotEmpty(),
            'cashConfigured'=>(bool)$cash,
        ];
    }
}
