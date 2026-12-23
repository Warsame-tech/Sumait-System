<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\{AccountingSetting, ClinicalOrder, Consultation, Doctor, JournalEntry, OpdBill};
use App\Services\Accounting\OpdBillingService;
use App\Models\State;
use App\Models\City;
use App\Models\Salutation;
use App\Models\MaritalStatus;
use App\Services\PermissionService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class PatientController extends Controller
{
    private const SUBMENU_ROUTE = 'patients.index';

    public function __construct(
        private readonly PermissionService $permissions
    ) {
    }

    public function history(Request $request, Patient $patient): View
    {
        $data = $request->validate(['bill' => 'nullable|integer|min:1', 'print' => 'nullable|boolean']);
        $admissionOrdersInstalled = Schema::hasColumn('clinical_orders', 'inpatient_admission_id');
        $bills = OpdBill::where('patient_id', $patient->id);
        if (!empty($data['bill'])) {
            abort_unless(Schema::hasTable('opd_bills'), 404);
            $bill = $bills->findOrFail($data['bill']);
            $lines = DB::table('opd_bill_lines as line')->leftJoin('clinical_orders as request', 'request.id', '=', 'line.clinical_order_id')
                ->leftJoin('consultations as visit', 'visit.id', '=', 'request.consultation_id')
                ->where('line.opd_bill_id', $bill->id)->orderBy('line.id')
                ->select('line.*', 'visit.consultation_date as visit_date', 'visit.consultation_no')->get();
            $receipts = JournalEntry::where('reference', $bill->reference())->where('status', JournalEntry::POSTED)
                ->whereIn('source_type', ['opd_'.$bill->service_area.'_receipt', 'opd_'.$bill->service_area.'_collection'])
                ->orderBy('id')->get();
            return view('patients.opd-history-bill', compact('patient', 'bill', 'lines', 'receipts'));
        }

        $visits = Consultation::where('patient_id', $patient->id)->with(['doctor.employee', 'journals'])
            ->latest('consultation_date')->latest('id')->get();
        $orders = ClinicalOrder::where('patient_id', $patient->id)->whereIn('consultation_id', $visits->modelKeys())
            ->when($admissionOrdersInstalled, fn ($q) => $q->whereNull('inpatient_admission_id'))
            ->whereIn('kind', array_keys(OpdBillingService::MASTERS))->orderBy('id')->get()->groupBy('consultation_id');
        $postedBills = Schema::hasTable('opd_bills') ? $bills->when($admissionOrdersInstalled, fn ($q) => $q->whereNotExists(function ($line) {
            $line->selectRaw('1')->from('opd_bill_lines')->join('clinical_orders', 'clinical_orders.id', '=', 'opd_bill_lines.clinical_order_id')
                ->whereColumn('opd_bill_lines.opd_bill_id', 'opd_bills.id')->whereNotNull('clinical_orders.inpatient_admission_id');
        }))->latest('bill_date')->latest('id')->get() : collect();
        $lines = $postedBills->isEmpty() ? collect() : DB::table('opd_bill_lines')
            ->whereIn('opd_bill_id', $postedBills->modelKeys())->orderBy('id')->get();
        $linesByOrder = $lines->whereNotNull('clinical_order_id')->keyBy('clinical_order_id');
        $manualByBill = $lines->whereNull('clinical_order_id')->groupBy('opd_bill_id');
        $billsById = $postedBills->keyBy('id');
        $visitsByDate = $visits->groupBy(fn (Consultation $visit) => $visit->consultation_date->copy()->setTimezone('Africa/Mogadishu')->toDateString());
        $ordersById = $orders->flatten(1)->keyBy('id');
        $visitsById = $visits->keyBy('id');
        $billVisitDates = [];
        $billsByDate = collect();
        foreach ($postedBills as $bill) {
            $visitDates = $lines->where('opd_bill_id', $bill->id)->map(function ($line) use ($ordersById, $visitsById) {
                $order = $ordersById->get($line->clinical_order_id);
                $visit = $order ? $visitsById->get($order->consultation_id) : null;
                return $visit?->consultation_date->copy()->timezone('Africa/Mogadishu')->toDateString();
            })->filter()->unique()->sort()->values();
            // Manually added services without a linked visit use their recorded billing date.
            if ($visitDates->isEmpty()) {
                $visitDates->push($bill->bill_date);
            }
            $billVisitDates[$bill->id] = $visitDates;
            foreach ($visitDates as $visitDate) {
                $group = $billsByDate->get($visitDate, collect());
                $group->push($bill);
                $billsByDate->put($visitDate, $group);
            }
        }
        $dates = $visitsByDate->keys()->merge($billsByDate->keys())->unique()->sortDesc();
        $patient->loadMissing('maritalStatus');
        $receiptRows = collect();
        foreach ($visits as $visit) {
            $entries = $visit->journals->where('status', JournalEntry::POSTED)->where('source_type', 'consultation_receipt');
            $paid = $entries->sum(fn ($entry) => Consultation::asCents($entry->total_debit));
            $url = route('consultations.transaction', $visit);
            foreach ($entries as $entry) {
                $receiptRows->push(['date' => $entry->posted_at ?? $entry->entry_date, 'receipt' => $entry->journal_number,
                    'visit_day' => $visit->consultation_date->copy()->timezone('Africa/Mogadishu')->toDateString(),
                    'reference' => $visit->consultation_no, 'amount' => $entry->total_debit, 'type' => 'consultation', 'url' => $url]);
            }
            $balance = max(0, Consultation::asCents($visit->final_charge) - $paid);
            if ($balance > 0 || $entries->isEmpty()) {
                $receiptRows->push(['date' => $visit->consultation_date, 'receipt' => $balance > 0 ? 'Outstanding AR' : 'No charge',
                    'visit_day' => $visit->consultation_date->copy()->timezone('Africa/Mogadishu')->toDateString(),
                    'reference' => $visit->consultation_no, 'amount' => Consultation::asMoney($balance), 'type' => $balance > 0 ? 'due' : 'consultation', 'url' => $url]);
            }
        }
        $billReceipts = $postedBills->isEmpty() ? collect() : JournalEntry::where('status', JournalEntry::POSTED)
            ->whereIn('reference', $postedBills->map->reference()->all())
            ->whereIn('source_type', ['opd_laboratory_receipt', 'opd_laboratory_collection', 'opd_radiology_receipt', 'opd_radiology_collection'])
            ->get()->groupBy('reference');
        foreach ($postedBills as $bill) {
            $url = route('patients.history', ['patient' => $patient, 'bill' => $bill->id]);
            $entries = $billReceipts->get($bill->reference(), collect());
            foreach ($entries as $entry) {
                $receiptRows->push(['date' => $entry->posted_at ?? $entry->entry_date, 'receipt' => $entry->journal_number,
                    'visit_day' => $billVisitDates[$bill->id]->first(),
                    'reference' => $bill->reference(), 'amount' => $entry->total_debit, 'type' => 'investigation', 'url' => $url]);
            }
            if ($bill->balanceCents() > 0 || $entries->isEmpty()) {
                $receiptRows->push(['date' => $bill->created_at, 'receipt' => $bill->balanceCents() > 0 ? 'Outstanding AR' : 'No charge',
                    'visit_day' => $billVisitDates[$bill->id]->first(),
                    'reference' => $bill->reference(), 'amount' => Consultation::asMoney($bill->balanceCents()),
                    'type' => $bill->balanceCents() > 0 ? 'due' : 'investigation', 'url' => $url]);
            }
        }
        $receiptRows = $receiptRows->sortByDesc(fn ($row) => $row['visit_day'].' '.$row['date']->timestamp)->values();

        $inpatientHistory = $this->permissions->can($request->user(), 'inpatient.current.index')
            ? \App\Models\InpatientAdmission::where('patient_id', $patient->id)
                ->with(['doctor.employee', 'secondaryDoctor.employee', 'department', 'currentBedAssignment.room', 'currentBedAssignment.bed', 'lastBedAssignment.room', 'lastBedAssignment.bed', 'bedAssignments'])
                ->latest('admission_date')->get()
            : collect();

        $stayAsOf = \Carbon\CarbonImmutable::now(config('app.timezone'));
        $inpatientStaySummaries = $inpatientHistory->mapWithKeys(fn ($entry) => [$entry->id => app(\App\Services\Inpatient\AdmissionStaySummary::class)->summarize($entry, $stayAsOf)]);
        $inpatientServiceSummaries = $inpatientHistory->mapWithKeys(fn ($entry) => [$entry->id => app(\App\Services\Reports\PatientHistoryAmounts::class)->forAdmission($entry, $inpatientStaySummaries[$entry->id])]);

        return view('patients.history', compact('patient', 'dates', 'visitsByDate', 'billsByDate', 'orders', 'linesByOrder', 'manualByBill', 'billsById', 'receiptRows', 'inpatientHistory', 'inpatientStaySummaries', 'inpatientServiceSummaries'));
    }

    public function opdServices(Request $request, Patient $patient): View|\Illuminate\Http\Response
    {
        abort_unless($patient->is_active, 404);
        if (!$request->expectsJson() && ($admission = app(\App\Services\Inpatient\PatientServiceAccess::class)->activeAdmission($patient))) {
            return response()->view('patients.services-unavailable', compact('patient', 'admission'), 409);
        }
        app(\App\Services\Inpatient\PatientServiceAccess::class)->assertOutpatientAvailable($patient);
        $filters = $request->validate([
            'doctor_id' => 'nullable|integer|min:1',
            'checkout' => 'sometimes|boolean',
            'service_area' => ['nullable', Rule::in(array_keys(OpdBillingService::MASTERS))],
        ]);
        $doctorId = (int) ($filters['doctor_id'] ?? 0);
        $area = $filters['service_area'] ?? null;
        $requests = ClinicalOrder::query()
            ->where('patient_id', $patient->id)
            ->when(Schema::hasColumn('clinical_orders', 'inpatient_admission_id'), fn ($q) => $q->whereNull('inpatient_admission_id'))
            ->whereIn('kind', ['laboratory', 'radiology'])
            ->where('status', '!=', 'cancelled');

        $doctors = Doctor::with('employee')
            ->where(fn ($q) => $q->selectable()->orWhereIn('id', (clone $requests)->select('doctor_id')->distinct()))
            ->get()->sortBy(fn (Doctor $doctor) => $doctor->employee?->full_name);

        $orders = collect();
        $fees = [];
        $catalog = $receipts = $bills = collect();
        $billedIds = [];
        $billingReady = Schema::hasTable('opd_bill_lines');
        $canCreate = $billingReady && $this->allowed($request, 'can_create');
        $combined = $doctorId && $canCreate && $request->boolean('checkout');
        $combinedCatalog = [];
        $canApprove = $this->allowed($request, 'can_approve');
        $canCollect = $canCreate && $this->permissions->can($request->user(), 'accounting.journals.index', 'can_post');
        $receiptOptions = collect();
        if ($billingReady) {
            $bills = OpdBill::where('patient_id', $patient->id)->latest('id')->paginate(10)->withQueryString();
        }
        if ($canCreate) {
            $receiptOptions = AccountingSetting::active()->mapping('receipts', 'receipt_account')
                ->whereIn('service_area', array_keys(OpdBillingService::MASTERS))
                ->whereHas('account', fn ($q) => $q->postable())->with('account')->orderByDesc('is_default')->get()->groupBy('service_area');
        }
        if ($doctorId) {
            abort_unless($doctors->contains('id', $doctorId), 404);
            // Limit this payment screen only; history and payment processing keep
            // their existing queries. Clinical timestamps use the app timezone.
            $today = Carbon::now('Africa/Mogadishu')->startOfDay();
            $orders = $requests->where('doctor_id', $doctorId)
                ->where('clinical_orders.created_at', '>=', $today->copy()->setTimezone(config('app.timezone')))
                ->where('clinical_orders.created_at', '<', $today->copy()->addDay()->setTimezone(config('app.timezone')))
                ->when($billingReady, fn ($q) => $q->whereNotExists(fn ($lines) => $lines
                    ->selectRaw('1')->from('opd_bill_lines')
                    ->whereColumn('opd_bill_lines.clinical_order_id', 'clinical_orders.id')))
                ->when($area && !$combined, fn ($q) => $q->where('kind', $area))->latest('id')->get();
            foreach (OpdBillingService::MASTERS as $kind => $master) {
                $ids = $orders->where('kind', $kind)->pluck('selection_key')->unique();
                $fees[$kind] = $master::whereKey($ids->all())->pluck('standard_price', 'id');
            }
            if ($billingReady) {
                $billedIds = DB::table('opd_bill_lines')->whereIn('clinical_order_id', $orders->modelKeys())->pluck('clinical_order_id')->all();
            }
            if ($combined) {
                foreach (OpdBillingService::MASTERS as $kind => $master) {
                    $requested = $orders->where('kind', $kind)->reject(fn ($order) => in_array($order->id, $billedIds))->pluck('selection_key');
                    $combinedCatalog[$kind] = $master::selectable()->whereNotNull('standard_price')->whereNotIn('id', $requested)
                        ->orderBy('test_name')->get(['id', 'test_name', 'service_code', 'standard_price']);
                }
                $area = null;
            }
            if ($area && $canCreate) {
                $master = OpdBillingService::MASTERS[$area];
                $requested = $orders->reject(fn ($order) => in_array($order->id, $billedIds))->pluck('selection_key');
                $catalog = $master::selectable()->whereNotNull('standard_price')->whereNotIn('id', $requested)
                    ->orderBy('test_name')->get(['id', 'test_name', 'service_code', 'standard_price']);
                $receipts = $receiptOptions->get($area, collect());
            }
        }

        return view('patients.opd-services', compact('patient', 'doctors', 'doctorId', 'orders', 'fees', 'area', 'catalog', 'receipts', 'bills', 'billedIds', 'billingReady', 'canCreate', 'canApprove', 'canCollect', 'receiptOptions', 'combined', 'combinedCatalog'));
    }

    public function collectOpdPayment(Request $request, Patient $patient, OpdBill $bill, OpdBillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'request_key' => 'required|uuid',
            'payment_mode' => 'required|in:full,receipt',
            'receipt_account_id' => 'required|integer|min:1',
            'paid_amount' => ['required_if:payment_mode,receipt', 'nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
        ]);
        $journal = $billing->collectPayment($patient, $bill, $data, $request->user());
        return redirect()->route('patients.opd-services', ['patient' => $patient])
            ->with('opd_success', 'Payment posted for '.$bill->reference().' · Journal '.$journal->journal_number.'.');
    }

    public function billOpdServices(Request $request, Patient $patient, OpdBillingService $billing): RedirectResponse
    {
        app(\App\Services\Inpatient\PatientServiceAccess::class)->assertOutpatientAvailable($patient);
        abort_unless(Schema::hasTable('opd_bill_lines'), 503, 'OPD billing setup is pending.');
        if ($request->has('sections')) {
            return $this->billCombinedOpdServices($request, $patient, $billing);
        }
        $data = $request->validate([
            'request_key' => 'required|uuid',
            'doctor_id' => 'required|integer|exists:doctors,id',
            'service_area' => ['required', Rule::in(array_keys(OpdBillingService::MASTERS))],
            ...$this->opdSectionRules(),
        ]);
        $bill = $billing->save($patient, $data, $request->user());

        return redirect()->route('patients.opd-services', ['patient' => $patient, 'doctor_id' => $bill->doctor_id, 'service_area' => $bill->service_area])
            ->with('opd_success', $bill->reference().' saved. Outstanding balance: USD '.Consultation::asMoney($bill->balanceCents()).'.');
    }

    private function opdSectionRules(): array
    {
        $money = ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'];
        return [
            'order_ids' => 'sometimes|array|max:100',
            'order_ids.*' => 'integer|min:1|distinct',
            'service_ids' => 'sometimes|array|max:100',
            'service_ids.*' => 'integer|min:1|distinct',
            'discount_amount' => $money,
            'approve_discount' => 'sometimes|boolean',
            'discount_reason' => 'nullable|string|max:500',
            'payment_mode' => 'required|in:due,receipt,full',
            'receipt_account_id' => 'nullable|integer|min:1',
            'paid_amount' => $money,
        ];
    }

    private function billCombinedOpdServices(Request $request, Patient $patient, OpdBillingService $billing): RedirectResponse
    {
        $rules = ['request_key' => 'required|uuid', 'doctor_id' => 'required|integer|exists:doctors,id', 'sections' => 'required|array:laboratory,radiology'];
        $sectionRules = $this->opdSectionRules();
        foreach (['payment_mode', 'receipt_account_id', 'paid_amount'] as $field) {
            $rules[$field] = $sectionRules[$field];
            unset($sectionRules[$field]);
        }
        $lineMoney = $sectionRules['discount_amount'];
        unset($sectionRules['discount_amount']);
        foreach (['order_discounts', 'service_discounts'] as $field) {
            $sectionRules[$field] = 'sometimes|array|max:100';
            $sectionRules[$field.'.*'] = $lineMoney;
        }
        foreach (array_keys(OpdBillingService::MASTERS) as $kind) {
            if (!$request->has('sections.'.$kind)) {
                continue;
            }
            $rules['sections.'.$kind] = 'array';
            foreach ($sectionRules as $field => $rule) {
                $rules['sections.'.$kind.'.'.$field] = $rule;
            }
        }
        $data = $request->validate($rules);
        $sections = array_filter($data['sections'], fn ($section) => !empty($section['order_ids']) || !empty($section['service_ids']));
        if (!$sections) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sections' => 'Select or add at least one service.']);
        }
        ksort($sections);
        $bills = DB::transaction(function () use ($billing, $patient, $request, $data, $sections) {
            $bills = [];
            $remaining = Consultation::asCents($data['paid_amount']);
            if ($data['payment_mode'] === 'due' && $remaining !== 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['paid_amount' => 'On-account checkout must have zero received.']);
            }
            foreach ($sections as $kind => $section) {
                $bill = $billing->save($patient, [
                    ...$section, 'doctor_id' => $data['doctor_id'], 'service_area' => $kind,
                    'request_key' => (string) \Ramsey\Uuid\Uuid::uuid5($data['request_key'], $kind),
                    'payment_mode' => $data['payment_mode'], 'receipt_account_id' => $data['receipt_account_id'] ?? null,
                    'paid_amount' => $data['paid_amount'], 'combined_partial_cents' => $remaining,
                ], $request->user());
                $bills[] = $bill;
                $remaining -= Consultation::asCents($bill->paid_amount);
            }
            if ($data['payment_mode'] === 'receipt' && (Consultation::asCents($data['paid_amount']) === 0 || $remaining !== 0
                || array_sum(array_map(fn ($bill) => $bill->balanceCents(), $bills)) === 0)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['paid_amount' => 'Enter an amount below the checkout total, or choose Pay in Full.']);
            }
            return collect($bills);
        }, 3);
        return redirect()->route('patients.opd-services', ['patient' => $patient, 'doctor_id' => $data['doctor_id']])
            ->with('opd_success', $bills->map->reference()->implode(', ').' saved. Outstanding balance: USD '.Consultation::asMoney($bills->sum(fn ($bill) => $bill->balanceCents())).'.');
    }

    /*
    |--------------------------------------------------------------------------
    | PATIENT SEARCH / SERVER-SIDE DATATABLE
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$request->ajax()) {
            try {
                return view('patients.index', [
                    'salutations' => Salutation::query()
                        ->orderBy('name')->get(),
                    'maritalStatuses' => MaritalStatus::query()
                        ->orderBy('name')->get(),
                    'states' => State::query()
                        ->where('is_active', true)
                        ->orderBy('name')->get(),
                    'canCreate' => $this->allowed(
                        $request, 'can_create'
                    ),
                    'canEdit' => $this->allowed(
                        $request, 'can_edit'
                    ),
                ]);
            } catch (Throwable $e) {
                Log::error('Patient page failed', [
                    'user_id' => $request->user()?->id,
                    'exception' => $e,
                ]);

                return view('patients.index', [
                    'salutations' => collect(),
                    'maritalStatuses' => collect(),
                    'states' => collect(),
                    'canCreate' => false,
                    'canEdit' => false,
                    'lookupError' => true,
                ]);
            }
        }

        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $length = (int) $request->input('length', 10);

            $length = in_array($length, [10,25,50,100], true)
                ? $length : 10;

            $start = max(0, (int) $request->input('start', 0));

            $query = Patient::query();

            $total = Patient::query()->count();

            $uhid = trim((string) $request->input('uhid', ''));
            $firstName = trim((string) $request->input('first_name', ''));
            $mobile = trim((string) $request->input('mobile_number', ''));
            $dateFrom = trim((string) $request->input('date_from', ''));
            $dateTo = trim((string) $request->input('date_to', ''));

            if ($uhid !== '') {
                $query->where(
                    'uhid', 'like',
                    '%' . addcslashes($uhid, '%_\\') . '%'
                );
            }

            if ($firstName !== '') {
                $query->where(
                    'first_name', 'like',
                    '%' . addcslashes($firstName, '%_\\') . '%'
                );
            }

            if ($mobile !== '') {
                $query->where(
                    'mobile_number', 'like',
                    '%' . addcslashes($mobile, '%_\\') . '%'
                );
            }

            if ($dateFrom !== '' && $this->validDate($dateFrom)) {
                $query->whereDate('created_at', '>=', $dateFrom);
            }

            if ($dateTo !== '' && $this->validDate($dateTo)) {
                $query->whereDate('created_at', '<=', $dateTo);
            }

            $search = mb_substr(
                trim((string) $request->input('search.value', '')),
                0, 100
            );

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term) {
                    $q->where('uhid', 'like', "%{$term}%")
                        ->orWhere('first_name', 'like', "%{$term}%")
                        ->orWhere('middle_name', 'like', "%{$term}%")
                        ->orWhere('last_name', 'like', "%{$term}%")
                        ->orWhere('mobile_number', 'like', "%{$term}%");
                });
            }

            $filtered = (clone $query)->count();

            $columns = [
                0 => 'id',
                1 => 'uhid',
                2 => 'first_name',
                3 => 'date_of_birth',
                4 => 'gender',
                5 => 'mobile_number',
                6 => 'created_at',
                7 => 'is_active',
            ];

            $column = $columns[
            (int) $request->input('order.0.column', 6)
            ] ?? 'created_at';

            $direction = strtolower(
                (string) $request->input('order.0.dir', 'desc')
            ) === 'asc' ? 'asc' : 'desc';

            $patients = $query
                ->with(['salutation', 'maritalStatus', 'state', 'city'])
                ->when(Schema::hasTable('inpatient_admissions'), fn ($q) => $q->with('activeInpatientAdmission:id,patient_id,admission_number'))
                ->orderBy($column, $direction)
                ->orderBy('id', 'desc')
                ->skip($start)
                ->take($length)
                ->get();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $patients->map(
                    fn (Patient $patient) =>
                    $this->patientData($patient)
                )->values()->all(),
            ]);

        } catch (Throwable $e) {
            Log::error('Patient search failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load patients.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | REGISTER PATIENT
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $validated = $this->validatePatient($request);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $newPhoto = null;

        try {
            $newPhoto = $this->savePhoto($request);

            $patient = DB::transaction(function () use (
                $validated, $newPhoto
            ) {
                $validated['uhid'] = $this->nextUhid();
                $validated['photo_path'] = $newPhoto;
                $validated['is_active'] =
                    $validated['is_active'] ?? true;

                return Patient::query()->create($validated);
            }, 3);

            return response()->json([
                'success' => true,
                'message' => 'Patient registered successfully.',
                'uhid' => $patient->uhid,
                'patient_id' => $patient->id,
            ], 201);

        } catch (Throwable $e) {
            if ($newPhoto) {
                $this->removePhoto($newPhoto);
            }

            return $this->failure($request, $e, 'registration');
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE PATIENT
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        Patient $patient
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        app(\App\Services\Inpatient\PatientServiceAccess::class)->assertUpdateAvailable($patient);
        $validated = $this->validatePatient($request, $patient);

        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        $newPhoto = null;
        $oldPhoto = $patient->photo_path;

        try {
            $patient = DB::transaction(function () use ($request, $patient, $validated, &$newPhoto, &$oldPhoto) {
                $locked = Patient::whereKey($patient->id)->lockForUpdate()->firstOrFail();
                app(\App\Services\Inpatient\PatientServiceAccess::class)->assertUpdateAvailable($locked, true);
                $oldPhoto = $locked->photo_path;
                $newPhoto = $this->savePhoto($request);
                if ($newPhoto !== null) $validated['photo_path'] = $newPhoto;
                $locked->update($validated);

                return $locked;
            });

            if ($newPhoto && $oldPhoto) {
                $this->removePhoto($oldPhoto);
            }

            return response()->json([
                'success' => true,
                'message' => 'Patient updated successfully.',
                'uhid' => $patient->uhid,
            ]);

        } catch (Throwable $e) {
            if ($newPhoto) {
                $this->removePhoto($newPhoto);
            }

            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return response()->json(['success' => false, 'message' => $e->getMessage(), 'errors' => $e->errors()], 422);
            }

            return $this->failure(
                $request,
                $e,
                'update',
                $patient->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | ACTIVATE / DEACTIVATE
    |--------------------------------------------------------------------------
    */

    public function toggleStatus(
        Request $request,
        Patient $patient
    ): JsonResponse {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            $patient->is_active = !$patient->is_active;
            $patient->save();

            return response()->json([
                'success' => true,
                'message' => $patient->is_active
                    ? 'Patient activated successfully.'
                    : 'Patient deactivated successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->failure(
                $request,
                $e,
                'change status',
                $patient->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DEPENDENT CITY DROPDOWN FOR PATIENT REGISTRATION
    |--------------------------------------------------------------------------
    |
    | Uses Patient viewing permission rather than
    | requiring access to Cities Management.
    |
    */

    public function citiesByState(
        Request $request,
        State $state
    ): JsonResponse {
        if (!$this->allowed($request, 'can_view')) {
            return $this->denied();
        }

        try {
            if (!$state->is_active) {
                return response()->json([
                    'success' => true,
                    'data' => [],
                ]);
            }

            $cities = City::query()
                ->where('state_id', $state->id)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']);

            return response()->json([
                'success' => true,
                'data' => $cities,
            ]);

        } catch (Throwable $e) {
            Log::error('Patient city lookup failed', [
                'state_id' => $state->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to load cities.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PATIENT VALIDATION
    |--------------------------------------------------------------------------
    */

    private function validatePatient(
        Request $request,
        ?Patient $patient = null
    ): array|JsonResponse {
        try {
            $input = $request->all();

            foreach ([
                         'first_name',
                         'middle_name',
                         'last_name',
                         'id_type',
                         'id_number',
                         'mobile_number',
                         'alternative_phone',
                         'address',
                         'area',
                         'postal_code',
                         'nationality',
                         'relative_name',
                         'relative_mobile',
                     ] as $field) {
                if (is_string($input[$field] ?? null)) {
                    $input[$field] = trim($input[$field]);
                }
            }

            $validator = Validator::make($input, [
                'first_name' => [
                    'required', 'string', 'max:150',
                ],
                'middle_name' => [
                    'nullable', 'string', 'max:150',
                ],
                'last_name' => [
                    'nullable', 'string', 'max:150',
                ],
                'id_type' => [
                    'nullable', 'string', 'max:50',
                ],
                'id_number' => [
                    'nullable', 'string', 'max:100',
                ],
                'salutation_id' => [
                    'nullable', 'integer',
                    Rule::exists('salutations', 'id'),
                ],
                'date_of_birth' => [
                    'nullable', 'date_format:Y-m-d',
                    'before_or_equal:today',
                ],
                'dob_is_estimated' => [
                    'nullable', 'boolean',
                ],
                'gender' => [
                    'nullable',
                    Rule::in(['male','female','other']),
                ],
                'marital_status_id' => [
                    'nullable', 'integer',
                    Rule::exists('marital_statuses', 'id'),
                ],
                'mobile_number' => [
                    'nullable', 'string', 'max:30',
                ],
                'alternative_phone' => [
                    'nullable', 'string', 'max:30',
                ],
                'address' => [
                    'nullable', 'string', 'max:3000',
                ],
                'area' => [
                    'nullable', 'string', 'max:150',
                ],
                'postal_code' => [
                    'nullable', 'string', 'max:30',
                ],
                'state_id' => [
                    'nullable', 'integer',
                    Rule::exists('states','id'),
                ],
                'city_id' => [
                    'nullable', 'integer',
                    Rule::exists('cities','id'),
                ],
                'nationality' => [
                    'nullable', 'string', 'max:100',
                ],
                'blood_group' => [
                    'nullable',
                    Rule::in([
                        'A+','A-','B+','B-',
                        'AB+','AB-','O+','O-','Unknown',
                    ]),
                ],
                'relation_type' => [
                    'nullable', 'string', 'max:50',
                ],
                'relative_name' => [
                    'nullable', 'string', 'max:150',
                ],
                'relative_mobile' => [
                    'nullable', 'string', 'max:30',
                ],
                'is_active' => [
                    'nullable', 'boolean',
                ],
                'photo' => [
                    'nullable','image','mimes:jpg,jpeg,png,webp',
                    'max:4096',
                ],
                'camera_image' => [
                    'nullable','string',
                    'max:8000000',
                ],
            ], [
                'first_name.required' =>
                    'Patient first name is required.',
                'city_id.exists' =>
                    'The selected city is invalid.',
                'date_of_birth.before_or_equal' =>
                    'Date of birth cannot be in the future.',
                'photo.max' =>
                    'The photo must not exceed 4 MB.',
            ]);

            $validator->after(function ($validator) use (
                $input,
                $patient
            ) {
                $stateId = $input['state_id'] ?? null;
                $cityId = $input['city_id'] ?? null;

                if (
                    !$validator->errors()->has('city_id') &&
                    $cityId &&
                    (!$stateId ||
                        !City::query()
                            ->whereKey($cityId)
                            ->where('state_id', $stateId)
                            ->exists())
                ) {
                    $validator->errors()->add(
                        'city_id',
                        'The selected city does not belong to the selected state.'
                    );
                }

                if (
                    !empty($input['camera_image']) &&
                    !preg_match(
                        '~^data:image/(jpeg|png|webp);base64,~',
                        $input['camera_image']
                    )
                ) {
                    $validator->errors()->add(
                        'camera_image',
                        'Invalid captured image.'
                    );
                }
            });

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please correct the highlighted fields.',
                    'errors' => $validator->errors()->toArray(),
                ], 422);
            }

            $data = $validator->validated();

            unset($data['photo'], $data['camera_image']);

            $data['dob_is_estimated'] = $data['date_of_birth'] ?? null
                ? (bool) ($data['dob_is_estimated'] ?? false)
                : false;

            if (!$patient) {
                $data['is_active'] = true;
            }

            return $data;

        } catch (Throwable $e) {
            Log::error('Patient validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to validate patient information.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE, CONCURRENT UHID GENERATION
    |--------------------------------------------------------------------------
    |
    | Must run inside DB::transaction().
    |
    */

    private function nextUhid(): string
    {
        $year = (int) now()->format('Y');
        $timestamp = now();

        DB::table('patient_uhid_sequences')
            ->insertOrIgnore([
                'year' => $year,
                'last_number' => 0,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

        $sequence = DB::table('patient_uhid_sequences')
            ->where('year', $year)
            ->lockForUpdate()
            ->first();

        if (!$sequence) {
            throw new \RuntimeException(
                'Patient sequence is unavailable.'
            );
        }

        $next = (int) $sequence->last_number + 1;

        if ($next > 99999) {
            throw new \RuntimeException(
                'The yearly UHID sequence has reached its limit.'
            );
        }

        DB::table('patient_uhid_sequences')
            ->where('year', $year)
            ->update([
                'last_number' => $next,
                'updated_at' => now(),
            ]);

        return 'DSH' . $year . str_pad(
                (string) $next,
                5,
                '0',
                STR_PAD_LEFT
            );
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE PHOTO TO PUBLIC DIRECTORY
    |--------------------------------------------------------------------------
    |
    | No storage:link required.
    |
    */

    private function savePhoto(Request $request): ?string
    {
        $directory = public_path('patients/photos');

        if (!$request->hasFile('photo') &&
            !$request->filled('camera_image')) {
            return null;
        }

        if (!is_dir($directory) &&
            !mkdir($directory, 0755, true) &&
            !is_dir($directory)) {
            throw new \RuntimeException(
                'Patient photo directory is unavailable.'
            );
        }

        $filename = bin2hex(random_bytes(16)) . '.jpg';

        if ($request->hasFile('photo')) {
            $uploaded = $request->file('photo');

            $extension = strtolower(
                $uploaded->extension() ?: 'jpg'
            );

            if (!in_array(
                $extension,
                ['jpg','jpeg','png','webp'],
                true
            )) {
                throw new \RuntimeException('Invalid photo format.');
            }

            $filename = bin2hex(random_bytes(16)) .
                '.' . $extension;

            $uploaded->move($directory, $filename);

            return 'patients/photos/' . $filename;
        }

        $encoded = $request->input('camera_image');

        if (!is_string($encoded) ||
            !preg_match(
                '~^data:image/(jpeg|png|webp);base64,(.+)$~s',
                $encoded,
                $matches
            )) {
            throw new \RuntimeException('Invalid camera image.');
        }

        $binary = base64_decode($matches[2], true);

        if ($binary === false ||
            strlen($binary) > 4 * 1024 * 1024 ||
            strlen($binary) === 0) {
            throw new \RuntimeException('Invalid camera image size.');
        }

        $info = @getimagesizefromstring($binary);

        $allowedTypes = [
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
        ];

        $type = $info[2] ?? null;

        if (!isset($allowedTypes[$type])) {
            throw new \RuntimeException('Invalid camera image type.');
        }

        $filename = bin2hex(random_bytes(16)) .
            '.' . $allowedTypes[$type];

        if (file_put_contents(
                $directory . DIRECTORY_SEPARATOR . $filename,
                $binary,
                LOCK_EX
            ) === false) {
            throw new \RuntimeException('Unable to save patient photo.');
        }

        return 'patients/photos/' . $filename;
    }

    private function removePhoto(string $path): void
    {
        $filename = basename($path);

        if ($filename === '' || $filename === '.' ||
            $filename === '..') {
            return;
        }

        $fullPath = public_path('patients/photos/' . $filename);

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | DATATABLE / MODAL RECORD SHAPE
    |--------------------------------------------------------------------------
    */

    private function patientData(Patient $patient): array
    {
        $admission = $patient->relationLoaded('activeInpatientAdmission') ? $patient->activeInpatientAdmission
            : app(\App\Services\Inpatient\PatientServiceAccess::class)->activeAdmission($patient);
        return [
            'id' => $patient->id,
            'uhid' => $patient->uhid,
            'first_name' => $patient->first_name,
            'middle_name' => $patient->middle_name,
            'last_name' => $patient->last_name,
            'full_name' => $patient->full_name,
            'salutation_id' => $patient->salutation_id,
            'salutation_name' =>
                $patient->salutation?->name,
            'id_type' => $patient->id_type,
            'id_number' => $patient->id_number,
            'date_of_birth' =>
                $patient->date_of_birth?->format('Y-m-d'),
            'dob_is_estimated' =>
                (bool) $patient->dob_is_estimated,
            'age_display' => $patient->age_display,
            'age_parts' => $patient->getAgeParts(),
            'gender' => $patient->gender,
            'marital_status_id' => $patient->marital_status_id,
            'mobile_number' => $patient->mobile_number,
            'alternative_phone' => $patient->alternative_phone,
            'address' => $patient->address,
            'area' => $patient->area,
            'postal_code' => $patient->postal_code,
            'state_id' => $patient->state_id,
            'state_name' => $patient->state?->name,
            'city_id' => $patient->city_id,
            'city_name' => $patient->city?->name,
            'nationality' => $patient->nationality,
            'blood_group' => $patient->blood_group,
            'relation_type' => $patient->relation_type,
            'relative_name' => $patient->relative_name,
            'relative_mobile' => $patient->relative_mobile,
            'photo_url' => $patient->photo_url,
            'is_active' => (bool) $patient->is_active,
            'is_admitted' => (bool) $admission,
            'active_admission_number' => $admission?->admission_number,
            'created_at' =>
                $patient->created_at?->format('Y-m-d H:i'),
        ];
    }

    private function validDate(string $date): bool
    {
        $value = \DateTimeImmutable::createFromFormat(
            '!Y-m-d', $date
        );

        return $value !== false &&
            $value->format('Y-m-d') === $date;
    }

    private function allowed(
        Request $request,
        string $permission
    ): bool {
        return $this->permissions->can(
            $request->user(),
            self::SUBMENU_ROUTE,
            $permission
        );
    }

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' =>
                'You do not have permission to perform this action.',
        ], 403);
    }

    private function failure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $patientId = null
    ): JsonResponse {
        Log::error('Patient operation failed', [
            'action' => $action,
            'patient_id' => $patientId,
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        if ($e instanceof QueryException &&
            (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return response()->json([
                'success' => false,
                'message' =>
                    'A duplicate patient identifier was detected. Please try again.',
            ], 409);
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to complete patient ' . $action .
                '. Please try again or contact the administrator.',
        ], 500);
    }
}
