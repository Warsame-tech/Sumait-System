<?php

namespace App\Http\Controllers;

use App\Models\AccountingSetting;
use App\Models\Consultation;
use App\Models\Department;
use App\Services\ConsultationEligibilityService;
use App\Services\PermissionService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ConsultationController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
        private readonly ConsultationEligibilityService $eligibility
    ) {}

    public function create(Request $request): View|JsonResponse|\Illuminate\Http\Response
    {
        if (!$this->permissions->can($request->user(), 'patients.index', 'can_create')) {
            abort(403);
        }
        try {
            $data = Validator::make($request->all(), ['patient_id' => ['required', 'integer', 'exists:patients,id']])->validate();
            $patient = \App\Models\Patient::findOrFail($data['patient_id']);
            if (!$request->expectsJson() && ($admission = app(\App\Services\Inpatient\PatientServiceAccess::class)->activeAdmission($patient))) {
                return response()->view('patients.services-unavailable', compact('patient', 'admission'), 409);
            }
            $patient = $this->eligibility->patient((int) $data['patient_id']);
            $receipts = AccountingSetting::query()->active()->mapping('receipts', 'receipt_account')
                ->where('service_area', 'consultation')
                ->whereHas('account', fn (Builder $query) => $query->postable())->with('account')
                ->orderByDesc('is_default')->orderBy('id')->get();

            return view('patients.consultation', [
                'patient' => $this->eligibility->patientData($patient),
                'departments' => Department::query()->consultation()->orderBy('name')->get(['id', 'name']),
                'doctors' => $this->eligibility->eligibleDoctors()->with('employee.department')->get()
                    ->sortBy(fn ($doctor) => $doctor->employee->full_name)->values()
                    ->map(fn ($doctor) => $this->eligibility->doctorData($doctor)),
                'receiptAccounts' => $receipts,
                'canApprove' => $this->permissions->can($request->user(), 'patients.index', 'can_approve'),
                'canPost' => $this->permissions->can($request->user(), 'accounting.journals.index', 'can_post'),
                'today' => now(config('app.timezone'))->format('Y-m-d\TH:i'),
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    private function validated(Request $request): array
    {
        return Validator::make($request->all(), [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'doctor_id' => ['required', 'integer', 'exists:doctors,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'consultation_date' => ['required', 'date_format:Y-m-d\TH:i'],
            'visit_type' => ['required', Rule::in(Consultation::VISIT_TYPES)],
            'discount_amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
            'approve_discount' => ['sometimes', 'boolean'],
            'discount_reason' => ['nullable', 'string', 'max:500'],
            'payment_mode' => ['required', Rule::in(['receipt', 'due'])],
            'receipt_account_id' => ['nullable', 'integer'],
            'paid_amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
        ])->validate();
    }

    public function quote(Request $request): JsonResponse
    {
        if (!$this->permissions->can($request->user(), 'patients.index', 'can_create')) {
            abort(403);
        }
        try {
            return response()->json(['success' => true, 'data' => $this->eligibility->quote($this->validated($request), $request->user())]);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->permissions->can($request->user(), 'patients.index', 'can_create')) {
            abort(403);
        }
        try {
            $saved = $this->eligibility->save($this->validated($request), $request->user());
            return response()->json([
                'success' => true, 'message' => 'Consultation registered successfully.',
                'consultation_id' => $saved->id, 'consultation_no' => $saved->consultation_no,
                'redirect' => route('consultations.transaction', $saved),
                'journals' => \App\Models\JournalEntry::query()->whereIn('source_type', ['consultation', 'consultation_receipt'])
                    ->where('source_id', (string) $saved->id)->get(['journal_number', 'source_type', 'total_debit', 'status']),
            ], 201);
        } catch (Throwable $e) {
            return $this->failure($e, $request);
        }
    }

    public function transaction(Request $request, Consultation $consultation): View
    {
        abort_unless($this->permissions->can($request->user(), 'patients.index', 'can_view'), 403);
        $consultation->load(['patient', 'doctor.employee', 'registeredBy']);
        $journals = \App\Models\JournalEntry::query()
            ->whereIn('source_type', ['consultation', 'consultation_receipt'])
            ->where('source_id', (string) $consultation->id)->where('status', 'posted')
            ->with('lines.account')->orderBy('id')->get();
        $paid = $journals->where('source_type', 'consultation_receipt')
            ->sum(fn ($entry) => Consultation::asCents($entry->total_debit));
        $balance = Consultation::asCents($consultation->final_charge) - $paid;

        return view('patients.consultation-transaction', [
            'consultation' => $consultation, 'journals' => $journals,
            'paid' => Consultation::asMoney($paid), 'balance' => Consultation::asMoney(max(0, $balance)),
            'paymentStatus' => $balance <= 0 ? ($paid > 0 ? 'Collected' : 'No charge') : ($paid > 0 ? 'Partially collected' : 'Unpaid'),
        ]);
    }

    public function receivables(Request $request): View
    {
        abort_unless($this->permissions->can($request->user(), 'patients.index', 'can_view'), 403);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['search'] ?? '');
        $consultations = Consultation::query()
            ->whereHas('journals', fn (Builder $query) => $query->where('source_type', 'consultation')->where('status', 'posted'))
            ->whereRaw("ROUND((consultation_fee - discount_amount) * 100) > COALESCE((SELECT SUM(ROUND(total_debit * 100)) FROM journal_entries WHERE source_type = 'consultation_receipt' AND status = 'posted' AND source_id = consultations.id), 0)")
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $query->where('consultation_no', 'like', '%'.$search.'%')
                    ->orWhereHas('patient', fn (Builder $patient) => $patient->where(function (Builder $patient) use ($search) {
                        foreach (['uhid', 'first_name', 'middle_name', 'last_name', 'mobile_number'] as $field) {
                            $patient->orWhere($field, 'like', '%'.$search.'%');
                        }
                    }));
            }))
            ->with(['patient', 'doctor.employee', 'journals' => fn ($query) => $query->where('status', 'posted')])
            ->orderBy('consultation_date')->orderBy('id')->paginate(25)->withQueryString();
        $consultations->getCollection()->transform(function (Consultation $consultation) {
            $paid = $consultation->journals->where('source_type', 'consultation_receipt')
                ->sum(fn ($journal) => Consultation::asCents($journal->total_debit));
            $consultation->collected_amount = Consultation::asMoney($paid);
            $consultation->amount_due = Consultation::asMoney(max(0, Consultation::asCents($consultation->final_charge) - $paid));
            return $consultation;
        });

        return view('patients.consultation-receivables', compact('consultations', 'search'));
    }

    private function failure(Throwable $e, Request $request): JsonResponse
    {
        if ($e instanceof ValidationException) {
            return response()->json(['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $e->errors()], 422);
        }
        if ($e instanceof AuthorizationException) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 403);
        }
        if ($e instanceof DomainException) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
        Log::error('Patient consultation failed', ['user_id' => $request->user()?->id, 'exception' => $e]);
        return response()->json(['success' => false, 'message' => 'Unable to process this consultation. Please try again.'], 500);
    }
}
