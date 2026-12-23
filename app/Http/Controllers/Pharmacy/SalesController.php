<?php

namespace App\Http\Controllers\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\AccountingAuditLog;
use App\Models\ClinicalOrder;
use App\Models\Doctor;
use App\Models\Item;
use App\Models\Patient;
use App\Models\PharmacySale;
use App\Services\PermissionService;
use App\Services\Pharmacy\Dispensing;
use App\Services\Pharmacy\Reconciliation;
use App\Services\Procurement\InventoryLedgerService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SalesController extends Controller
{
    public function __construct(private Dispensing $engine) {}

    private function operation(Request $r, callable $work)
    {
        try {
            return $work();
        } catch (\DomainException $error) {
            return $r->expectsJson() ? response()->json(['message' => $error->getMessage()], 422) : back()->withInput()->withErrors(['pharmacy' => $error->getMessage()]);
        } catch (HttpException $error) {
            if ($error->getStatusCode() !== 422) {
                throw $error;
            }

            return $r->expectsJson() ? response()->json(['message' => $error->getMessage()], 422) : back()->withInput()->withErrors(['pharmacy' => $error->getMessage()]);
        }
    }

    private function access(Request $r, string $ability = 'can_view'): void
    {
        $this->engine->authorize($r->user(), $ability);
    }

    public function requests(Request $r)
    {
        $this->access($r);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'doctor_id' => 'nullable|integer', 'medicine_id' => 'nullable|integer', 'store_id' => 'nullable|integer', 'uhid' => 'nullable|string|max:100', 'patient' => 'nullable|string|max:100', 'search' => 'nullable|string|max:100', 'status' => 'nullable|in:Pending,Partially Dispensed,Fully Dispensed,Cancelled', 'per_page' => 'nullable|in:10,25,50,100']);
        $stores = $this->engine->stores($r->user())->get();
        $issued = DB::table('pharmacy_sale_items as i')->join('pharmacy_sales as s', 's.id', '=', 'i.pharmacy_sale_id')->where('s.status', 'finalized')->whereNotNull('i.clinical_order_id')->groupBy('i.clinical_order_id')->selectRaw('i.clinical_order_id,SUM(i.quantity) as dispensed');
        $q = ClinicalOrder::with(['patient', 'consultation.doctor.employee'])->where('kind', 'prescription')->leftJoinSub($issued, 'issued', fn ($j) => $j->on('issued.clinical_order_id', '=', 'clinical_orders.id'))->leftJoin('pharmacy_fulfillments as f', 'f.clinical_order_id', '=', 'clinical_orders.id')->select('clinical_orders.*');
        // Destination is part of the signed doctor's snapshot; enforce location scope.
        $q->whereIn('details->store_id', $stores->pluck('id')->all());
        if ($r->filled('store_id')) {
            $q->where('details->store_id', (int) $d['store_id']);
        }
        foreach (['from' => '>=', 'to' => '<='] as $field => $op) {
            if ($r->filled($field)) {
                $q->whereDate('clinical_orders.created_at', $op, $d[$field]);
            }
        }
        if ($r->filled('doctor_id')) {
            $q->where('clinical_orders.doctor_id', $d['doctor_id']);
        }
        if ($r->filled('medicine_id')) {
            $q->where('selection_key', (string) $d['medicine_id']);
        }
        if ($r->filled('uhid')) {
            $q->whereHas('patient', fn ($p) => $p->where('uhid', 'like', '%'.$d['uhid'].'%'));
        }
        if ($r->filled('patient')) {
            $q->whereHas('patient', fn ($p) => $p->whereRaw("CONCAT_WS(' ',first_name,middle_name,last_name) like ?", ['%'.$d['patient'].'%']));
        }
        if ($r->filled('search')) {
            $q->where(fn ($p) => $p->where('reference', 'like', '%'.$d['search'].'%')->orWhere('details', 'like', '%'.$d['search'].'%'));
        }
        $status = $d['status'] ?? null;
        if (! $status) {
            $q->where('clinical_orders.status', '!=', 'cancelled')->where(function ($x) {
                $x->whereNull('f.physical_quantity')->orWhereRaw('COALESCE(issued.dispensed,0)<f.physical_quantity');
            });
        } elseif ($status === 'Cancelled') {
            $q->where('clinical_orders.status', 'cancelled');
        } else {
            $q->where('clinical_orders.status', '!=', 'cancelled');
            if ($status === 'Pending') {
                $q->whereRaw('COALESCE(issued.dispensed,0)=0');
            } elseif ($status === 'Fully Dispensed') {
                $q->whereRaw('issued.dispensed>=f.physical_quantity');
            } else {
                $q->whereRaw('issued.dispensed>0 AND (f.physical_quantity IS NULL OR issued.dispensed<f.physical_quantity)');
            }
        }
        // Paginate prescription groups, rather than paginating medicine lines
        // and grouping only the current page (which splits large prescriptions).
        $destination = DB::connection()->getQueryGrammar()->wrap('details->store_id');
        $contextInstalled = Schema::hasColumn('clinical_orders', 'inpatient_admission_id');
        $requests = DB::query()->fromSub($q->toBase(), 'request_lines')
            ->selectRaw('MIN(id) AS id, consultation_id, patient_id, doctor_id, DATE(created_at) AS request_date, '.$destination.' AS destination_id, MAX(created_at) AS latest_at'.($contextInstalled ? ', inpatient_admission_id' : ''))
            ->groupBy('consultation_id', 'patient_id', 'doctor_id', DB::raw('DATE(created_at)'), DB::raw($destination))
            ->when($contextInstalled, fn ($q) => $q->groupBy('inpatient_admission_id'))
            ->orderByDesc('latest_at')->orderByDesc('id')
            ->paginate((int) ($d['per_page'] ?? 25))->withQueryString();
        foreach ($requests as $group) {
            $representative = ClinicalOrder::findOrFail($group->id);
            $orders = $this->requestGroup($representative);
            $group->patient = $orders->first()->patient;
            $group->doctor = $orders->first()->doctor;
            $group->consultation_no = $orders->first()->consultation?->consultation_no ?? $orders->first()->inpatientAdmission?->admission_number;
            $group->medicine_count = $orders->count();
            $group->destination = $stores->firstWhere('id', (int) $group->destination_id)?->name;
            $active = $orders->where('status', '!=', 'cancelled');
            $states = $active->map(fn ($order) => $this->engine->fulfillment($order)['fulfillment_status']);
            $group->status = $active->isEmpty() ? 'Cancelled' : ($states->every(fn ($state) => $state === 'Fully Dispensed') ? 'Fully Dispensed' : ($states->contains(fn ($state) => $state !== 'Pending') ? 'Partially Dispensed' : 'Pending'));
        }

        return view('pharmacy.requests', ['requests' => $requests, 'stores' => $stores, 'doctors' => Doctor::with('employee')->get(), 'medicines' => Item::where('item_type', 'medicine')->orderBy('name')->get()]);
    }

    private function requestGroup(ClinicalOrder $order)
    {
        return ClinicalOrder::with(['patient', 'doctor.employee', 'consultation.doctor.employee'])
            ->where('kind', 'prescription')->where('consultation_id', $order->consultation_id)
            ->when(Schema::hasColumn('clinical_orders', 'inpatient_admission_id'), fn ($q) => $q->where('inpatient_admission_id', $order->inpatient_admission_id))
            ->where('patient_id', $order->patient_id)->where('doctor_id', $order->doctor_id)
            ->whereDate('created_at', $order->created_at->toDateString())
            ->where('details->store_id', (int) ($order->details['store_id'] ?? 0))
            ->orderBy('id')->get();
    }

    public function requestDetails(Request $r, ClinicalOrder $order)
    {
        $this->access($r);
        abort_unless($order->kind === 'prescription', 404);
        abort_unless($this->engine->stores($r->user())->whereKey((int) ($order->details['store_id'] ?? 0))->exists(), 403);
        $orders = $this->requestGroup($order);
        foreach ($orders as $line) {
            $line->fulfillment = $this->engine->fulfillment($line);
        }

        return view('pharmacy.request-details', compact('order', 'orders'));
    }

    public function create(Request $r)
    {
        $this->access($r, 'can_create');
        $r->validate(['consultation_id' => 'nullable|integer|exists:consultations,id', 'order_id' => 'nullable|integer|exists:clinical_orders,id', 'store_id' => 'nullable|integer', 'request_date' => 'nullable|date_format:Y-m-d']);

        return $this->editor($r, null);
    }

    public function patients(Request $r)
    {
        $this->access($r, 'can_create');
        $d = $r->validate(['search' => 'required|string|min:2|max:100']);

        return response()->json(Patient::where('is_active', true)->where(fn ($p) => $p->where('uhid', 'like', '%'.$d['search'].'%')->orWhere('first_name', 'like', '%'.$d['search'].'%')->orWhere('last_name', 'like', '%'.$d['search'].'%'))->orderBy('uhid')->limit(25)->get()->map(fn ($p) => ['id' => $p->id, 'label' => $p->uhid.' — '.$p->full_name]));
    }

    public function edit(Request $r, PharmacySale $sale)
    {
        $this->access($r, 'can_edit');
        abort_unless($sale->status === 'draft', 422, 'Only drafts can be edited.');

        return $this->editor($r, $sale);
    }

    private function editor(Request $r, ?PharmacySale $sale)
    {
        $stores = $this->engine->stores($r->user())->get();
        if ($sale) {
            abort_unless($stores->contains('id', $sale->store_id), 403);
        }
        $consultation = $sale?->consultation_id ?? $r->integer('consultation_id');
        $anchorId = $r->integer('order_id') ?: ($sale?->source === 'prescription' && !$consultation ? $sale->items->first()?->clinical_order_id : null);
        $anchor = $anchorId ? ClinicalOrder::where('kind', 'prescription')->findOrFail($anchorId) : null;
        if ($anchor) abort_unless($stores->contains('id', (int) ($anchor->details['store_id'] ?? 0)), 403);
        $orders = $anchor ? $this->requestGroup($anchor)->where('status', '!=', 'cancelled')->values() : ($consultation ? ClinicalOrder::with(['patient', 'consultation.doctor.employee'])->where('consultation_id', $consultation)->where('kind', 'prescription')->where('status', '!=', 'cancelled')
            ->when(! $sale && $r->filled('request_date'), fn ($q) => $q->whereDate('created_at', $r->request_date))->get() : collect());
        $storeId = $sale?->store_id ?: ($r->integer('store_id') ?: ($orders->first()?->details['store_id'] ?? $stores->first()?->id));
        abort_unless($stores->contains('id', $storeId), 403, 'Select an authorized Pharmacy store.');
        $orders = $orders->filter(fn ($o) => (int) ($o->details['store_id'] ?? 0) === (int) $storeId);
        if ($consultation) {
            abort_if($orders->isEmpty(), 404);
        }
        $medicines = Item::selectable()->where('item_type', 'medicine')->orderBy('name')->get();
        $saved = $sale?->items->keyBy('item_id') ?? collect();
        $lines = $orders->isNotEmpty() ? $orders->map(function ($o) use ($saved) {
            $item = Item::findOrFail($o->selection_key);

            return ['item' => $item, 'order' => $o, 'fulfillment' => $this->engine->fulfillment($o), 'saved' => $saved->get($item->id)];
        }) : $medicines->map(fn ($m) => ['item' => $m, 'order' => null, 'fulfillment' => null, 'saved' => $saved->get($m->id)]);
        $stock = app(InventoryLedgerService::class)->balancesQuery()->where('b.store_id', $storeId)->where('b.availability_status', 'available')->where(fn ($q) => $q->whereNull('b.expiry_date')->orWhere('b.expiry_date', '>', today()->toDateString()))->get()->filter(fn ($b) => ! Item::find($b->item_id)?->track_expiry || $b->expiry_date)->groupBy('item_id');

        return view('pharmacy.edit', compact('sale', 'stores', 'storeId', 'orders', 'lines', 'stock') + [
            'receipts' => $this->engine->receipts(),
            'accountingIssues' => $this->engine->accountingIssues((int) $storeId),
            'canComplete' => app(PermissionService::class)->can($r->user(), Dispensing::PERMISSION, 'can_post'),
        ]);
    }

    public function save(Request $r, ?PharmacySale $sale = null)
    {
        $r->validate(['intent' => 'nullable|in:draft,complete']);
        $input = $r->all();
        abort_unless(is_array($input['items'] ?? null), 422, 'Select medicine lines.');
        $input['items'] = array_values(array_filter($input['items'], fn ($row) => is_array($row) && isset($row['include'])));

        return $this->operation($r, function () use ($r, $input, $sale) {
            if (($input['intent'] ?? 'draft') === 'complete') {
                $sale = $this->engine->complete($r->user(), $input, $sale);

                return redirect()->route('pharmacy.sales.show', $sale)->with('success', 'Sale completed; medicines dispensed and accounting posted.');
            }
            $sale = $this->engine->save($r->user(), $input, $sale);

            return redirect()->route('pharmacy.sales.show', $sale)->with('success', 'Draft saved. No stock or accounting posted.');
        });
    }

    public function finalize(Request $r, PharmacySale $sale)
    {
        return $this->operation($r, function () use ($r, $sale) {
            $sale = $this->engine->finalize($r->user(), $sale);

            return redirect()->route('pharmacy.sales.show', $sale)->with('success', 'Sale finalized; stock and accounting posted.');
        });
    }

    public function cancel(Request $r, PharmacySale $sale)
    {
        return $this->operation($r, function () use ($r, $sale) {
            $this->engine->cancel($r->user(), $sale);

            return redirect()->route('pharmacy.sales.index')->with('success', 'Draft cancelled. No stock or accounting changed.');
        });
    }

    public function index(Request $r)
    {
        $this->access($r);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'source' => 'nullable|in:prescription,walk_in', 'status' => 'nullable|in:draft,finalized', 'patient' => 'nullable|string|max:100', 'doctor_id' => 'nullable|integer', 'medicine_id' => 'nullable|integer', 'category_id' => 'nullable|integer', 'payment_account_id' => 'nullable|integer', 'per_page' => 'nullable|in:10,25,50,100']);
        $q = PharmacySale::with(['patient', 'consultation.doctor.employee', 'cashier'])->whereIn('store_id', $this->engine->stores($r->user())->pluck('id'));
        foreach (['from' => '>=', 'to' => '<='] as $f => $op) {
            if ($r->filled($f)) {
                $q->whereDate('sale_date', $op, $d[$f]);
            }
        }
        foreach (['source', 'status', 'payment_account_id'] as $f) {
            if ($r->filled($f)) {
                $q->where($f, $d[$f]);
            }
        }
        if ($r->filled('doctor_id')) {
            $q->where(fn ($x) => $x->whereHas('consultation', fn ($v) => $v->where('doctor_id', $d['doctor_id']))->orWhereHas('items.order', fn ($o) => $o->where('doctor_id', $d['doctor_id'])));
        }
        if ($r->filled('patient')) {
            $q->whereHas('patient', fn ($p) => $p->where('uhid', 'like', '%'.$d['patient'].'%'));
        }
        if ($r->filled('medicine_id')) {
            $q->whereHas('items', fn ($i) => $i->where('item_id', $d['medicine_id']));
        }
        if ($r->filled('category_id')) {
            $q->whereHas('items.item', fn ($i) => $i->where('item_category_id', $d['category_id']));
        }
        $summary = (clone $q)->where('status', 'finalized')->selectRaw('COALESCE(SUM(gross_amount),0) gross,COALESCE(SUM(discount_amount),0) discount,COALESCE(SUM(net_amount),0) net,COALESCE(SUM(cost_total),0) cost')->first();
        $sales = $q->latest('id')->paginate((int) ($d['per_page'] ?? 25))->withQueryString();
        foreach ($sales as $sale) {
            $sale->balances = $this->engine->totals($sale);
        }

        return view('pharmacy.history', compact('sales', 'summary'));
    }

    public function show(Request $r, PharmacySale $sale)
    {
        $this->access($r);
        abort_unless($this->engine->stores($r->user())->whereKey($sale->store_id)->exists(), 403);
        $sale->load(['patient', 'consultation.doctor.employee', 'cashier', 'items.batches.batch', 'store']);
        foreach ($sale->items as $line) {
            foreach ($line->batches as $allocation) {
                $allocation->previously_returned = DB::table('pharmacy_return_items')->where('allocation_id', $allocation->id)->sum('quantity');
            }
        }
        $print = $r->boolean('print');
        if ($print) {
            abort_unless($sale->status === 'finalized', 422, 'Drafts cannot produce receipts.');
        }

        return view('pharmacy.show', ['sale' => $sale, 'print' => $print, 'reconciliation' => app(Reconciliation::class)->check($sale), 'balances' => $this->engine->totals($sale), 'receipts' => $this->engine->receipts(), 'accountingIssues' => $sale->status === 'draft' ? $this->engine->accountingIssues($sale->store_id) : [], 'returns' => DB::table('pharmacy_returns')->where('pharmacy_sale_id', $sale->id)->get()]);
    }

    public function collect(Request $r, PharmacySale $sale)
    {
        return $this->operation($r, function () use ($r, $sale) {
            $this->engine->collect($r->user(), $sale, $r->all());

            return back()->with('success', 'Payment posted.');
        });
    }

    public function returnSale(Request $r, PharmacySale $sale)
    {
        $d = $r->all();
        abort_unless(is_array($d['items'] ?? null), 422, 'Select return lines.');
        $d['items'] = array_values(array_filter($d['items'], fn ($row) => is_array($row) && isset($row['include'])));

        return $this->operation($r, function () use ($r, $sale, $d) {
            $this->engine->returnSale($r->user(), $sale, $d);

            return back()->with('success', 'Controlled return posted.');
        });
    }

    public function medicines(Request $r)
    {
        $this->access($r);
        $r->validate(['search' => 'nullable|string|max:100']);
        $medicines = Item::with('category')->where('item_type', 'medicine')->when($r->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$r->search.'%'))->orderBy('name')->paginate(25)->withQueryString();

        return view('pharmacy.medicines', compact('medicines'));
    }

    public function medicine(Request $r, Item $item)
    {
        $this->access($r, 'can_approve');
        abort_unless($item->item_type === 'medicine', 404);
        $d = $r->validate(['selling_price' => 'required|numeric|gt:0|max:9999999999|decimal:0,4', 'requires_prescription' => 'required|boolean']);
        $before = $item->toArray();
        DB::transaction(function () use ($item, $d, $before, $r) {
            $item->update($d);
            AccountingAuditLog::create(['module' => 'pharmacy', 'action' => 'medicine_price_control', 'record_type' => Item::class, 'record_id' => $item->id, 'user_id' => $r->user()->id, 'before_data' => $before, 'after_data' => $item->toArray()]);
        });

        return back()->with('success', 'Medicine price and prescription control updated.');
    }

    public function reports(Request $r)
    {
        $this->access($r);
        $d = $r->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from', 'source' => 'nullable|in:prescription,walk_in', 'patient_id' => 'nullable|integer', 'doctor_id' => 'nullable|integer', 'medicine_id' => 'nullable|integer', 'category_id' => 'nullable|integer', 'payment_account_id' => 'nullable|integer', 'per_page' => 'nullable|in:10,25,50,100']);
        $from = $d['from'] ?? today()->startOfMonth()->toDateString();
        $to = $d['to'] ?? today()->toDateString();
        abort_if(CarbonImmutable::parse($from)->diffInDays($to) > 366 || $from > $to, 422, 'Select a valid range up to 367 days.');
        $q = PharmacySale::with(['items.batches', 'patient', 'consultation.doctor.employee'])->where('status', 'finalized')->whereIn('store_id', $this->engine->stores($r->user())->pluck('id'))->whereDate('sale_date', '>=', $from)->whereDate('sale_date', '<=', $to);
        foreach (['source', 'patient_id', 'payment_account_id'] as $field) {
            if ($r->filled($field)) {
                $q->where($field, $d[$field]);
            }
        }
        if ($r->filled('doctor_id')) {
            $q->where(fn ($x) => $x->whereHas('consultation', fn ($v) => $v->where('doctor_id', $d['doctor_id']))->orWhereHas('items.order', fn ($o) => $o->where('doctor_id', $d['doctor_id'])));
        }
        if ($r->filled('medicine_id')) {
            $q->whereHas('items', fn ($i) => $i->where('item_id', $d['medicine_id']));
        }
        if ($r->filled('category_id')) {
            $q->whereHas('items.item', fn ($i) => $i->where('item_category_id', $d['category_id']));
        }
        $summary = array_fill_keys(['gross', 'discount', 'net', 'paid', 'outstanding', 'cost', 'profit', 'returned'], BigDecimal::zero());
        $doctors = [];
        $recon = app(Reconciliation::class);
        foreach ((clone $q)->orderBy('id')->lazy(100) as $sale) {
            foreach (['gross' => 'gross_amount', 'discount' => 'discount_amount', 'net' => 'net_amount', 'cost' => 'cost_total'] as $key => $field) {
                $summary[$key] = $summary[$key]->plus($sale->$field);
            }
            $balances = $this->engine->totals($sale);
            $summary['paid'] = $summary['paid']->plus($sale->paid_amount)->plus($balances['collected']);
            $summary['outstanding'] = $summary['outstanding']->plus($balances['due']);
            $summary['returned'] = $summary['returned']->plus($balances['returned']);
            $prescriber = $sale->consultation?->doctor ?? $sale->items->first()?->order?->doctor;
            if ($prescriber) {
                $key = $prescriber->id;
                $doctors[$key] ??= ['name' => $prescriber->employee?->full_name, 'consultations' => [], 'quantity' => BigDecimal::zero(), 'net' => BigDecimal::zero()];
                $doctors[$key]['consultations'][$sale->consultation_id ? 'consultation:'.$sale->consultation_id : 'admission:'.$sale->items->first()?->order?->inpatient_admission_id] = true;
                $doctors[$key]['net'] = $doctors[$key]['net']->plus($sale->net_amount);
                foreach ($sale->items as $line) {
                    $doctors[$key]['quantity'] = $doctors[$key]['quantity']->plus($line->quantity);
                }
            }
        }
        $summary['profit'] = $summary['net']->minus($summary['cost']);
        $sales = $q->orderByDesc('id')->paginate((int) ($d['per_page'] ?? 25))->withQueryString();
        foreach ($sales as $sale) {
            $sale->checks = $recon->check($sale);
        }
        $trial = app(PermissionService::class)->can($r->user(), 'accounting.journals.index', 'can_view') ? $recon->trialBalance() : null;

        return view('pharmacy.reports', compact('from', 'to', 'summary', 'sales', 'doctors', 'trial'));
    }

    public function returns(Request $r)
    {
        $this->access($r);
        $returns = DB::table('pharmacy_returns as r')->join('pharmacy_sales as s', 's.id', '=', 'r.pharmacy_sale_id')->whereIn('s.store_id', $this->engine->stores($r->user())->pluck('id'))->select('r.*', 's.sale_number')->orderByDesc('r.id')->paginate(25)->withQueryString();

        return view('pharmacy.returns', compact('returns'));
    }
}
