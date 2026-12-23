<?php

namespace App\Services\Reports;

use App\Models\{AccountingSetting, User};
use App\Services\Accounting\AccountingReportService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PatientOutstandingService
{
    public const SERVICES = ['consultation'=>'Consultation','laboratory'=>'Laboratory','radiology'=>'Imaging','pharmacy'=>'Pharmacy'];
    public const COLUMNS = [
        'uhid'=>'UHID','patient_name'=>'Patient Name','mobile'=>'Mobile','last_service_date'=>'Last Service Date',
        'charges'=>'Total Charges','paid'=>'Total Paid','adjustments'=>'Adjustments','balance'=>'Outstanding Balance',
        'oldest_date'=>'Oldest Charge Date','age_days'=>'Age Since Charge','status'=>'Status',
    ];

    public function branch(User $user): ?int
    {
        if ($user->group?->name === 'Super Administrator') return null;
        abort_unless($user->employee?->branch_id, 403, 'An employee branch is required for patient debt reporting.');
        return (int)$user->employee->branch_id;
    }

    private function documents(string $kind): Builder
    {
        if ($kind === 'consultation') {
            return DB::table('consultations as document')
                ->selectRaw("document.id, document.patient_id, document.doctor_id, document.consultation_no as reference, document.consultation_fee as gross, 'consultation' as service");
        }
        return DB::table('opd_bills as document')->where('document.service_area',$kind)
            ->selectRaw('document.id, document.patient_id, document.doctor_id, document.gross_amount as gross')
            ->selectRaw("CONCAT('OPD-', LPAD(document.id, 8, '0')) as reference, ? as service",[$kind]);
    }

    /** Each posted event is matched to the original bill and its original receivable line. */
    private function debtFor(string $kind, string $cutoff): Builder
    {
        $chargeType = $kind === 'consultation' ? 'consultation' : 'opd_'.$kind.'_charge';
        $receiptTypes = $kind === 'consultation' ? ['consultation_receipt'] : ['opd_'.$kind.'_receipt','opd_'.$kind.'_collection'];
        $roots = DB::table('journal_entries as root')->join('currencies as currency','currency.id','=','root.currency_id')
            ->where('currency.code','USD')->where('root.status','posted')->whereDate('root.entry_date','<=',$cutoff)
            ->whereIn('root.source_type',[$chargeType,...$receiptTypes])
            ->select('root.*');
        $events = DB::query()->fromSub($roots,'root')->join('journal_entries as event', function ($join) {
            $join->on('event.id','=','root.id')->orOn('event.reversal_of_id','=','root.id');
        })->join('journal_entry_lines as movement','movement.journal_entry_id','=','event.id')
            ->where('event.status','posted')->whereDate('event.entry_date','<=',$cutoff)
            ->select('root.source_id','root.reference','movement.account_id')
            ->selectRaw('SUM(CASE WHEN root.source_type = ? THEN movement.debit - movement.credit ELSE 0 END) as net_charge',[$chargeType])
            ->selectRaw('SUM(CASE WHEN root.source_type != ? THEN movement.credit - movement.debit ELSE 0 END) as paid',[$chargeType])
            ->groupBy('root.source_id','root.reference','movement.account_id');

        $charges = DB::query()->fromSub($this->documents($kind),'document')
            ->join('journal_entries as charge',function($join) use($chargeType) {
                $join->on('charge.source_id','=','document.id')->where('charge.source_type','=',$chargeType);
            })
            ->join('currencies as currency','currency.id','=','charge.currency_id')
            ->join('journal_entry_lines as ar',function($join) {
                $join->on('ar.journal_entry_id','=','charge.id')->where('ar.line_number','=',1)->where('ar.debit','>',0);
            })->joinSub($events,'events',function($join) use($kind) {
                $join->on('events.account_id','=','ar.account_id');
                if ($kind === 'consultation') $join->on('events.source_id','=','charge.source_id');
                else $join->on('events.reference','=','charge.reference');
            })
            ->where('charge.status','posted')->where('currency.code','USD')->whereDate('charge.entry_date','<=',$cutoff)
            ->select('document.id','document.patient_id','document.doctor_id','document.reference','document.service','ar.account_id')
            ->selectRaw('DATE(charge.entry_date) as charge_date')
            ->selectRaw('ROUND(document.gross * 100,0) as gross_cents, ROUND(SUM(events.net_charge) * 100,0) as net_cents, ROUND(SUM(events.paid) * 100,0) as paid_cents')
            ->groupBy('document.id','document.patient_id','document.doctor_id','document.reference','document.service','document.gross','charge.entry_date','ar.account_id');
        return $charges;
    }

    private function pharmacyDebt(string $cutoff): Builder
    {
        // Pharmacy uses one combined revenue/cost journal. Locate its original
        // AR account explicitly; line 1 may be Cash and must never be treated as AR.
        $roots = DB::table('pharmacy_payments')->select('pharmacy_sale_id','journal_entry_id')->selectRaw("'collection' as kind")
            ->unionAll(DB::table('pharmacy_returns')->select('pharmacy_sale_id','journal_entry_id')->selectRaw("'return' as kind"));
        $events = DB::query()->fromSub($roots,'root')
            ->join('pharmacy_sales as sale','sale.id','=','root.pharmacy_sale_id')
            ->join('journal_entries as journal','journal.id','=','root.journal_entry_id')
            ->join('currencies as currency','currency.id','=','journal.currency_id')
            ->join('journal_entry_lines as movement',function($join){
                $join->on('movement.journal_entry_id','=','journal.id')->on('movement.account_id','=','sale.account_snapshot->receivable');
            })
            ->where('journal.status','posted')->where('currency.code','USD')->whereDate('journal.entry_date','<=',$cutoff)
            ->select('root.pharmacy_sale_id')
            ->selectRaw("SUM(CASE WHEN root.kind='collection' THEN movement.credit-movement.debit ELSE 0 END) as collected")
            ->selectRaw("SUM(CASE WHEN root.kind='return' THEN movement.credit-movement.debit ELSE 0 END) as returned_credit")
            ->groupBy('root.pharmacy_sale_id');

        $prescribers = DB::table('pharmacy_sale_items as item')->join('clinical_orders as request', 'request.id', '=', 'item.clinical_order_id')
            ->groupBy('item.pharmacy_sale_id')->selectRaw('item.pharmacy_sale_id, MIN(request.doctor_id) as doctor_id');
        return DB::table('pharmacy_sales as sale')->leftJoin('consultations as visit','visit.id','=','sale.consultation_id')
            ->leftJoinSub($prescribers, 'prescribers', fn ($join) => $join->on('prescribers.pharmacy_sale_id', '=', 'sale.id'))
            ->where(fn ($q) => $q->whereNotNull('sale.consultation_id')->orWhereNotNull('prescribers.doctor_id'))
            ->join('journal_entries as charge','charge.id','=','sale.journal_entry_id')
            ->join('currencies as currency','currency.id','=','charge.currency_id')
            ->join('journal_entry_lines as ar',function($join){$join->on('ar.journal_entry_id','=','charge.id')->on('ar.account_id','=','sale.account_snapshot->receivable');})
            ->leftJoinSub($events,'events',fn($join)=>$join->on('events.pharmacy_sale_id','=','sale.id'))
            ->where('sale.status','finalized')->where('charge.source_type','pharmacy_sale')->whereColumn('charge.source_id','sale.id')
            ->where('charge.status','posted')->where('currency.code','USD')->whereDate('charge.entry_date','<=',$cutoff)
            ->select('sale.id','sale.patient_id')->selectRaw('COALESCE(visit.doctor_id, prescribers.doctor_id) as doctor_id')->addSelect('sale.sale_number as reference')
            ->selectRaw("'pharmacy' as service, ar.account_id, DATE(charge.entry_date) as charge_date")
            ->selectRaw('ROUND(sale.gross_amount*100,0) as gross_cents, ROUND((ar.debit-ar.credit+sale.paid_amount-COALESCE(events.returned_credit,0))*100,0) as net_cents, ROUND((sale.paid_amount+COALESCE(events.collected,0))*100,0) as paid_cents');
    }

    public function debts(array $filters, ?int $branch): Builder
    {
        $union = $this->debtFor('consultation',$filters['cutoff']);
        foreach (['laboratory','radiology'] as $kind) $union->unionAll($this->debtFor($kind,$filters['cutoff']));
        if (Schema::hasTable('pharmacy_sales')) $union->unionAll($this->pharmacyDebt($filters['cutoff']));
        $q = DB::query()->fromSub($union,'debt')
            ->join('patients as patient','patient.id','=','debt.patient_id')
            ->join('doctors as doctor','doctor.id','=','debt.doctor_id')
            ->join('employees as employee','employee.id','=','doctor.employee_id')
            ->leftJoin('departments as department','department.id','=','employee.department_id')
            ->whereRaw('debt.net_cents - debt.paid_cents > 0')
            ->when($branch,fn($q)=>$q->where('employee.branch_id',$branch))
            ->when(!empty($filters['branch_id']),fn($q)=>$q->where('employee.branch_id',$filters['branch_id']))
            ->when(!empty($filters['doctor_id']),fn($q)=>$q->where('debt.doctor_id',$filters['doctor_id']))
            ->when(!empty($filters['department_id']),fn($q)=>$q->where('employee.department_id',$filters['department_id']))
            ->when(!empty($filters['service']),fn($q)=>$q->where('debt.service',$filters['service']))
            ->when(!empty($filters['date_from']),fn($q)=>$q->where('debt.charge_date','>=',$filters['date_from']))
            ->when(!empty($filters['date_to']),fn($q)=>$q->where('debt.charge_date','<=',$filters['date_to']));
        $search = trim($filters['search']['value'] ?? '');
        if ($search !== '') {
            $pattern = '%'.addcslashes(mb_strtolower($search),'%_\\').'%';
            $q->where(fn($q)=>$q->whereRaw('LOWER(patient.uhid) LIKE ?',[$pattern])
                ->orWhereRaw("LOWER(CONCAT_WS(' ', patient.first_name, patient.middle_name, patient.last_name)) LIKE ?",[$pattern])
                ->orWhere('patient.mobile_number','like',$pattern));
        }
        $q->select('debt.*','patient.uhid','patient.mobile_number as mobile','patient.is_active as patient_active','department.name as department')
            ->selectRaw("CONCAT_WS(' ', patient.first_name, patient.middle_name, patient.last_name) as patient_name")
            ->selectRaw("CONCAT_WS(' ', employee.first_name, employee.middle_name, employee.last_name) as doctor_name");
        return $q;
    }

    public function patients(array $filters, ?int $branch): Builder
    {
        $q = DB::query()->fromSub($this->debts($filters,$branch),'d')
            ->select('patient_id','uhid','patient_name','mobile')
            ->selectRaw('MAX(charge_date) as last_service_date, MIN(charge_date) as oldest_date,
                SUM(gross_cents) as charges_cents, SUM(paid_cents) as paid_cents,
                SUM(gross_cents - net_cents) as adjustments_cents, SUM(net_cents - paid_cents) as balance_cents')
            ->groupBy('patient_id','uhid','patient_name','mobile');
        $filtered = DB::query()->fromSub($q,'p');
        if (($filters['status'] ?? '') === 'unpaid') $filtered->where('paid_cents','<=',0);
        if (($filters['status'] ?? '') === 'partial') $filtered->where('paid_cents','>',0);
        foreach (['min_amount'=>'>=','max_amount'=>'<='] as $key=>$operator) {
            if (isset($filters[$key]) && $filters[$key] !== '') $filtered->where('balance_cents',$operator,\App\Models\Consultation::asCents($filters[$key]));
        }
        if (($filters['aging'] ?? '') !== '') {
            [$min,$max] = ['0'=>[0,0],'1-30'=>[1,30],'31-60'=>[31,60],'61-90'=>[61,90],'90+'=>[91,null]][$filters['aging']];
            $cutoff = CarbonImmutable::parse($filters['cutoff']);
            $filtered->where('oldest_date','<=',$cutoff->subDays($min)->toDateString());
            if ($max !== null) $filtered->where('oldest_date','>=',$cutoff->subDays($max)->toDateString());
        }
        return $filtered;
    }

    public function summary(Builder $patients, array $filters, ?int $branch): array
    {
        $totals = DB::query()->fromSub(clone $patients,'p')->selectRaw('COUNT(*) as patients,
            COALESCE(SUM(balance_cents),0) as balance, COALESCE(SUM(charges_cents),0) as charges,
            COALESCE(SUM(paid_cents),0) as paid, COALESCE(SUM(adjustments_cents),0) as adjustments,
            COALESCE(SUM(CASE WHEN paid_cents <= 0 THEN 1 ELSE 0 END),0) as unpaid,
            COALESCE(SUM(CASE WHEN paid_cents > 0 THEN 1 ELSE 0 END),0) as partial')->first();
        $details = DB::query()->fromSub($this->debts($filters,$branch),'d')
            ->whereIn('patient_id',(clone $patients)->select('patient_id'));
        $buckets = [];
        $cutoff = CarbonImmutable::parse($filters['cutoff']);
        foreach (['Current / 0 days'=>[0,0],'1–30 days'=>[1,30],'31–60 days'=>[31,60],'61–90 days'=>[61,90],'Over 90 days'=>[91,null]] as $label=>[$min,$max]) {
            $query = (clone $details)->where('charge_date','<=',$cutoff->subDays($min)->toDateString());
            if ($max !== null) $query->where('charge_date','>=',$cutoff->subDays($max)->toDateString());
            $buckets[$label] = (int)$query->selectRaw('COALESCE(SUM(net_cents-paid_cents),0) as amount')->value('amount');
        }
        $consultation = (clone $details)->where('service','consultation')->selectRaw('COALESCE(SUM(net_cents-paid_cents),0) as amount')->value('amount');
        return ['outstanding'=>AccountingReportService::money((int)$totals->balance),'patients'=>(int)$totals->patients,
            'unpaid'=>(int)$totals->unpaid,'partial'=>(int)$totals->partial,'consultation'=>AccountingReportService::money((int)$consultation),
            'overdue'=>null,'aging'=>$buckets,'totals'=>['charges'=>AccountingReportService::money((int)$totals->charges),
                'paid'=>AccountingReportService::money((int)$totals->paid),'adjustments'=>AccountingReportService::money((int)$totals->adjustments),
                'balance'=>AccountingReportService::money((int)$totals->balance)]];
    }

    public function reconciliation(array $filters, ?int $branch): array
    {
        $ids = AccountingSetting::mapping('billing','receivable_account')->whereNotNull('account_id')->pluck('account_id')->all();
        $clean = ['cutoff'=>$filters['cutoff']];
        $debts = DB::query()->fromSub($this->debts($clean,$branch),'d');
        $subledger = (int)(clone $debts)->selectRaw('COALESCE(SUM(net_cents-paid_cents),0) as amount')->value('amount');
        $gl = null;
        if ($branch === null && $ids) {
            $gl = (int) DB::table('journal_entry_lines as line')->join('journal_entries as journal','journal.id','=','line.journal_entry_id')
                ->join('currencies as currency','currency.id','=','journal.currency_id')
                ->where('journal.status','posted')->where('currency.code','USD')->whereDate('journal.entry_date','<=',$filters['cutoff'])
                ->whereIn('line.account_id',$ids)->selectRaw('COALESCE(ROUND(SUM(line.debit-line.credit)*100,0),0) as amount')->value('amount');
        }
        return ['name'=>'Patient AR · full authorized scope at cutoff','subledger_total'=>AccountingReportService::money($subledger),
            'gl_total'=>$gl === null ? null : AccountingReportService::money($gl),
            'difference'=>$gl === null ? null : AccountingReportService::money($gl-$subledger),
            'status'=>$gl === null ? 'Not Reconciled — Configuration/Data Required' : ($gl===$subledger?'Reconciled':'Difference requires review'),
            'note'=>$branch === null ? 'Full USD scope, independent of directory filters. Unallocated manual entries and unsupported sources remain visible as differences.' : 'Branch-specific GL allocation is unavailable.'];
    }

    public function format(object $row, string $cutoff): array
    {
        $age = (int)CarbonImmutable::parse($row->oldest_date)->diffInDays(CarbonImmutable::parse($cutoff));
        return ['patient_id'=>$row->patient_id,'uhid'=>$row->uhid,'patient_name'=>$row->patient_name,'mobile'=>$row->mobile,
            'last_service_date'=>$row->last_service_date,'oldest_date'=>$row->oldest_date,'age_days'=>$age,
            'charges'=>AccountingReportService::money((int)$row->charges_cents),'paid'=>AccountingReportService::money((int)$row->paid_cents),
            'adjustments'=>AccountingReportService::money((int)$row->adjustments_cents),'balance'=>AccountingReportService::money((int)$row->balance_cents),
            'status'=>$row->paid_cents>0?'Partially Paid':'Unpaid'];
    }
}

