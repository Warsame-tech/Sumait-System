<?php
namespace App\Services\Nursing;

use App\Models\{AccountingAuditLog, ClinicalOrder, Department, Doctor, InpatientAdmission, NursingEntry, NursingServiceItem, NursingServiceRequest, Patient, User};
use App\Services\Clinical\ClinicalCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

class NursingWorkspace
{
    /** Service Request categories, in the order the request window lists them. */
    public const KINDS = ClinicalOrder::LABELS;
    /** Transfer Patient window reasons; "Other" asks for the details. */
    public const TRANSFER_REASONS = ['Patient / family request', 'Higher level of care needed', 'Step-down: condition improved', 'Isolation / infection control',
        'Change of department or specialty', 'Room or bed maintenance', 'Billing category change', 'Other'];
    /** Discharge Intimation types. */
    public const DISCHARGE_TYPES = ['regular' => 'Regular discharge', 'lama' => 'Patient left hospital on his own will', 'emergency' => 'Emergency discharge',
        'death' => 'Death of patient', 'transferred' => 'Transferred'];
    public const ENTRIES = ['vitals' => 'Vitals', 'assessment' => 'Nursing Assessment', 'note' => 'General Note', 'discharge_summary' => 'Discharge Summary Draft', 'message' => 'Nursing / Doctor Messages'];

    public function __construct(private NursingAccess $access) {}

    public function audit(User $user, string $action, $record, array $after, ?array $before = null): void
    {
        AccountingAuditLog::create(['module' => 'nursing', 'action' => $action, 'record_type' => get_class($record), 'record_id' => $record->id,
            'user_id' => $user->id, 'before_data' => $before, 'after_data' => $after]);
    }

    // Same patient/admission lock order as service submission and admission creation.
    // A doctor is checked by assignment to the admission instead of nursing room access.
    private function locked(User $user, InpatientAdmission $hint, ?Doctor $asDoctor = null): InpatientAdmission
    {
        Patient::whereKey($hint->patient_id)->lockForUpdate()->firstOrFail();
        $admission = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
        if ($asDoctor) app(\App\Services\Clinical\DoctorInpatientAccess::class)->admission($asDoctor, $admission, true);
        else $this->access->admission($user, $admission, true);
        return $admission;
    }

    public function entry(User $user, InpatientAdmission $hint, array $input): NursingEntry
    {
        $this->access->authorize($user, 'chart', 'can_create');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'kind' => 'required|in:'.implode(',', array_keys(self::ENTRIES)),
            'recorded_at' => 'required|date|before_or_equal:now', 'notes' => 'nullable|string|max:20000', 'title' => 'nullable|string|max:180',
            'supersedes_id' => 'nullable|integer', 'correction_reason' => 'required_with:supersedes_id|nullable|string|min:3|max:2000',
            'temperature' => 'nullable|numeric', 'pulse' => 'nullable|numeric|min:0', 'systolic' => 'nullable|numeric|min:0|required_with:diastolic',
            'diastolic' => 'nullable|numeric|min:0|required_with:systolic', 'respiratory_rate' => 'nullable|numeric|min:0', 'spo2' => 'nullable|numeric|between:0,100',
            'weight' => 'nullable|numeric|gt:0', 'height' => 'nullable|numeric|gt:0',
        ])->validate();
        return DB::transaction(function () use ($user, $hint, $d) {
            $a = $this->locked($user, $hint);
            $at = CarbonImmutable::parse($d['recorded_at'], config('app.timezone'));
            abort_if($at->lt($a->admission_date), 422, 'The record time cannot precede admission.');
            $fields = $d['kind'] === 'vitals' ? ['temperature', 'pulse', 'systolic', 'diastolic', 'respiratory_rate', 'spo2', 'weight', 'height', 'notes'] : ['title', 'notes'];
            $content = array_filter(array_intersect_key($d, array_flip($fields)), fn ($v) => $v !== null && $v !== '');
            abort_if(!$content || ($d['kind'] !== 'vitals' && !trim($d['notes'] ?? '')), 422, 'Enter the actual chart information before saving.');
            if (!empty($d['supersedes_id'])) {
                $old = NursingEntry::whereKey($d['supersedes_id'])->where('inpatient_admission_id', $a->id)->where('kind', $d['kind'])->firstOrFail();
                $this->access->authorize($user, 'chart', 'can_edit');
                $content['correction_reason'] = $d['correction_reason'];
            }
            $attributes = ['inpatient_admission_id' => $a->id, 'kind' => $d['kind'], 'recorded_at' => $at, 'content' => $content,
                'supersedes_id' => $d['supersedes_id'] ?? null, 'created_by' => $user->id];
            if ($existing = NursingEntry::where('request_key', $d['request_key'])->first()) {
                abort_unless($existing->inpatient_admission_id === $a->id && $existing->created_by === $user->id && $existing->kind === $d['kind']
                    && $existing->content == $content && $existing->recorded_at->eq($at) && $existing->supersedes_id == ($d['supersedes_id'] ?? null), 409, 'This request key was already used for different chart information.');
                return $existing;
            }
            $entry = NursingEntry::create(['request_key' => $d['request_key']] + $attributes);
            $this->audit($user, 'chart_'.$d['kind'], $entry, $attributes);
            return $entry;
        }, 3);
    }

    /** With $asDoctor the doctor orders for themself: the request names them and is approved and sent at once. */
    public function request(User $user, InpatientAdmission $hint, array $input, ?Doctor $asDoctor = null): NursingServiceRequest
    {
        if ($asDoctor) $input['doctor_id'] = $asDoctor->id;
        else $this->access->authorize($user, 'requests', 'can_create');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'doctor_id' => 'required|integer|exists:doctors,id', 'items' => 'required|array|min:1|max:50',
            'items.*.kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'items.*.id' => 'required|integer|min:1', 'items.*.store_id' => 'nullable|integer',
            'items.*.dose' => 'nullable|numeric|gt:0', 'items.*.dose_unit' => 'nullable|string|max:100', 'items.*.route' => 'nullable|string|max:100',
            'items.*.frequency' => 'nullable|string|max:60', 'items.*.days' => 'nullable|numeric|gt:0|max:1000000', 'items.*.quantity' => 'nullable|numeric|gt:0|max:1000000',
            'items.*.instructions' => 'nullable|string|max:1000', 'items.*.notes' => 'nullable|string|max:2000',
        ])->validate();
        return DB::transaction(function () use ($user, $hint, $d, $asDoctor) {
            $a = $this->locked($user, $hint, $asDoctor);
            $hash = hash('sha256', json_encode([$d['doctor_id'], $d['items']], JSON_THROW_ON_ERROR));
            if ($prior = NursingServiceRequest::where('request_key', $d['request_key'])->first()) {
                abort_unless($prior->inpatient_admission_id === $a->id && $prior->requested_by === $user->id && $prior->payload_hash === $hash, 409, 'This request key was already used.');
                return $prior;
            }
            $this->orderingDoctor($a, (int) $d['doctor_id']);
            $request = NursingServiceRequest::create(['request_key' => $d['request_key'], 'inpatient_admission_id' => $a->id,
                'doctor_id' => $d['doctor_id'], 'payload_hash' => $hash, 'requested_by' => $user->id]);
            $seen = [];
            foreach ($d['items'] as $line) {
                $key = $line['kind'].':'.$line['id'];
                abort_if(isset($seen[$key]), 422, 'Add each service only once per request.'); $seen[$key] = true;
                $details = app(ClinicalCatalog::class)->resolve($user, $line['kind'], $line);
                if ($line['kind'] === 'prescription') {
                    // Only pharmacy-type stores are dispensed by Pharmacy; any other store would leave the order stuck.
                    abort_unless(\App\Models\Store::whereKey((int) ($details['store_id'] ?? 0))->where('store_type', 'pharmacy')->exists(), 422, 'Select the Pharmacy station for medicine requests.');
                    foreach (['days', 'quantity', 'instructions'] as $f) abort_unless(isset($details[$f]) && trim((string) $details[$f]) !== '' && $details[$f] !== 0, 422, 'Complete the prescribed quantity, days and instructions.');
                }
                $details['request_notes'] = $line['notes'] ?? '';
                $request->items()->create(['kind' => $line['kind'], 'service_id' => $line['id'], 'details' => $details]);
            }
            $this->audit($user, 'services_requested', $request, ['admission_id' => $a->id, 'item_count' => count($d['items']), 'doctor_id' => $d['doctor_id'], 'by_doctor' => (bool) $asDoctor]);
            if ($asDoctor) foreach ($request->items()->get() as $item) $this->decide($user, $a, $item, 'approve', null);
            return $request;
        }, 3);
    }

    private function orderingDoctor(InpatientAdmission $a, int $id): Doctor
    {
        abort_unless(in_array($id, array_filter([$a->attending_doctor_id, $a->secondary_doctor_id, $a->intake_details['third_doctor_id'] ?? null])), 422, 'Select a doctor assigned to this admission.');
        return Doctor::whereKey($id)->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->firstOrFail();
    }

    /** With $asDoctor only requests that name that doctor can be reviewed, without the nursing approve permission. */
    public function review(User $user, InpatientAdmission $hint, NursingServiceItem $item, array $input, ?Doctor $asDoctor = null): NursingServiceItem
    {
        if (!$asDoctor) $this->access->authorize($user, 'requests', 'can_approve');
        $d = Validator::make($input, ['version' => 'required|integer|min:1', 'decision' => 'required|in:approve,cancel', 'reason' => 'required_if:decision,cancel|nullable|string|min:3|max:2000'])->validate();
        return DB::transaction(function () use ($user, $hint, $item, $d, $asDoctor) {
            $a = $this->locked($user, $hint, $asDoctor);
            $item = NursingServiceItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            abort_unless($item->request->inpatient_admission_id === $a->id, 404);
            abort_if($asDoctor && (int) $item->request->doctor_id !== $asDoctor->id, 403, 'This request is addressed to another doctor.');
            if ($item->status === 'approved' && $d['decision'] === 'approve') return $item;
            abort_if($item->version !== (int) $d['version'], 409, 'Request changed. Reload before reviewing.');
            return $this->decide($user, $a, $item, $d['decision'], $d['reason'] ?? null);
        }, 3);
    }

    /** Approve (create the clinical order) or cancel one requested item. Runs inside the caller's locked transaction. */
    private function decide(User $user, InpatientAdmission $a, NursingServiceItem $item, string $decision, ?string $reason): NursingServiceItem
    {
        $request = $item->request;
        abort_unless($item->status === 'requested', 422, 'This request has already been reviewed.');
        $order = null;
        if ($decision === 'approve') {
            $doctor = $this->orderingDoctor($a, $request->doctor_id);
            // Medication orders require the assigned prescriber's signed-in account.
            if ($item->kind === 'prescription') {
                abort_unless((int) $user->employee_id === (int) $doctor->employee_id, 403, 'The assigned prescribing doctor must sign in to approve this medication request.');
            }
            // Revalidate availability in existing masters, preserving the requested snapshot.
            app(ClinicalCatalog::class)->resolve($user, $item->kind, ['id' => $item->service_id] + $item->details);
            $order = ClinicalOrder::where('inpatient_admission_id', $a->id)->where('kind', $item->kind)->where('selection_key', (string) $item->service_id)
                ->whereIn('status', ['pending', 'processing'])->lockForUpdate()->first();
            if ($order) {
                abort_unless($order->doctor_id === $request->doctor_id && $order->details == $item->details, 422, 'An outstanding order already exists for this service. Review it before sending another.');
            } else {
                $order = ClinicalOrder::create(['consultation_id' => null, 'inpatient_admission_id' => $a->id, 'patient_id' => $a->patient_id,
                    'doctor_id' => $request->doctor_id, 'kind' => $item->kind, 'selection_key' => (string) $item->service_id,
                    'details' => $item->details, 'submitted_by' => $user->id, 'status' => 'pending']);
                $order->update(['reference' => 'IPD-'.ClinicalOrder::prefix($item->kind).'-'.now()->format('Y').'-'.str_pad($order->id, 8, '0', STR_PAD_LEFT)]);
            }
        }
        $item->update(['status' => $order ? 'approved' : 'cancelled', 'clinical_order_id' => $order?->id, 'reviewed_by' => $user->id,
            'reviewed_at' => now(), 'review_reason' => $reason, 'version' => $item->version + 1]);
        $this->audit($user, 'service_'.$item->status, $item, ['admission_id' => $a->id, 'clinical_order_id' => $order?->id, 'reason' => $reason]);
        return $item;
    }

    public function notice(User $user, InpatientAdmission $hint, array $input): void
    {
        $this->access->authorize($user, 'chart', 'can_edit');
        $d = Validator::make($input, ['version' => 'required|integer|min:0', 'discharge_notice' => 'required|boolean', 'expected_discharge_at' => 'nullable|date',
            'discharge_type' => 'nullable|in:'.implode(',', array_keys(self::DISCHARGE_TYPES)), 'reason' => 'required_without:discharge_type|nullable|string|min:3|max:2000'])->validate();
        $d['reason'] = trim($d['reason'] ?? '') ?: self::DISCHARGE_TYPES[$d['discharge_type']];
        DB::transaction(function () use ($user, $hint, $d) {
            $a = $this->locked($user, $hint);
            $prior = DB::table('nursing_stays')->where('inpatient_admission_id', $a->id)->lockForUpdate()->first();
            abort_unless(($prior->version ?? 0) === (int) $d['version'], 409, 'Discharge notice changed. Reload first.');
            $at = !empty($d['expected_discharge_at']) ? CarbonImmutable::parse($d['expected_discharge_at'], config('app.timezone')) : null;
            abort_if($at?->lt($a->admission_date), 422, 'Expected discharge cannot precede admission.');
            $data = ['discharge_notice' => (bool) $d['discharge_notice'], 'expected_discharge_at' => $d['discharge_notice'] ? $at : null,
                'discharge_type' => $d['discharge_notice'] ? ($d['discharge_type'] ?? null) : null, 'notice_reason' => $d['reason'], 'version' => ($prior->version ?? 0) + 1, 'updated_by' => $user->id, 'updated_at' => now()];
            if ($prior) DB::table('nursing_stays')->where('id', $prior->id)->update($data);
            else DB::table('nursing_stays')->insert(['inpatient_admission_id' => $a->id, 'created_at' => now()] + $data);
            $this->audit($user, 'discharge_notice', $a, $data, $prior ? (array) $prior : null);
        }, 3);
    }

    public function transferDoctor(User $user, InpatientAdmission $hint, array $input): void
    {
        $this->access->authorize($user, 'chart', 'can_edit');
        \App\Services\Inpatient\InpatientAccess::authorize($user, 'current', 'can_edit');
        $d = Validator::make($input, ['request_key' => 'required|uuid', 'department_id' => 'required|integer', 'attending_doctor_id' => 'required|integer',
            'secondary_doctor_id' => 'nullable|integer|different:attending_doctor_id', 'effective_at' => 'required|date|before_or_equal:now', 'reason' => 'required|string|min:3|max:2000'])->validate();
        DB::transaction(function () use ($user, $hint, $d) {
            $a = $this->locked($user, $hint);
            $prior = DB::table('nursing_doctor_transfers')->where('request_key', $d['request_key'])->first();
            if ($prior) {
                $target = ['department_id' => (int) $d['department_id'], 'attending_doctor_id' => (int) $d['attending_doctor_id'], 'secondary_doctor_id' => empty($d['secondary_doctor_id']) ? null : (int) $d['secondary_doctor_id']];
                abort_unless($prior->inpatient_admission_id === $a->id && $prior->created_by === $user->id && json_decode($prior->after_doctors, true) == $target
                    && $prior->reason === $d['reason'] && CarbonImmutable::parse($prior->effective_at, config('app.timezone'))->eq(CarbonImmutable::parse($d['effective_at'], config('app.timezone'))), 409, 'This transfer request key was already used.');
                return;
            }
            abort_unless(Department::admission()->whereKey($d['department_id'])->exists(), 422, 'Select an active admission department.');
            foreach (array_filter([$d['attending_doctor_id'], $d['secondary_doctor_id'] ?? null]) as $id) {
                abort_unless(Doctor::whereKey($id)->where('is_active', true)->whereHas('employee', fn ($e) => $e->active()->where('department_id', $d['department_id']))->exists(), 422, 'Doctors must be active and belong to the selected department.');
            }
            $at = CarbonImmutable::parse($d['effective_at'], config('app.timezone'));
            $last = DB::table('nursing_doctor_transfers')->where('inpatient_admission_id', $a->id)->max('effective_at');
            abort_if($at->lt($a->admission_date) || ($last && $at->lt(CarbonImmutable::parse($last, config('app.timezone')))), 422, 'Doctor transfer cannot precede admission or the last doctor transfer.');
            $before = $a->only(['department_id', 'attending_doctor_id', 'secondary_doctor_id']);
            $after = ['department_id' => (int) $d['department_id'], 'attending_doctor_id' => (int) $d['attending_doctor_id'], 'secondary_doctor_id' => empty($d['secondary_doctor_id']) ? null : (int) $d['secondary_doctor_id']];
            abort_if($before == $after, 422, 'Select a different doctor assignment.');
            $a->update($after);
            DB::table('nursing_doctor_transfers')->insert(['request_key' => $d['request_key'], 'inpatient_admission_id' => $a->id, 'before_doctors' => json_encode($before),
                'after_doctors' => json_encode($after), 'effective_at' => $at, 'reason' => $d['reason'], 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($user, 'doctor_transferred', $a, $after + ['reason' => $d['reason'], 'effective_at' => $at->toIso8601String()], $before);
        }, 3);
    }
}
