<?php
namespace App\Services\Clinical;

use App\Models\{ClinicalNote, ClinicalOrder, Consultation, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class ClinicalWorkspace
{
    public const KINDS = ['symptom', 'diagnosis', 'laboratory', 'radiology', 'procedure', 'prescription', 'physical_examination'];
    public const TEXT = ['chief_complaint', 'duration', 'symptom_notes', 'family_history', 'medical_history', 'surgical_history', 'allergies', 'current_medications', 'additional_history', 'consciousness', 'examination', 'assessment', 'plan', 'follow_up', 'remarks', 'admission_reason', 'referral_notes'];

    public function editable(User $user, Consultation $visit, ?ClinicalNote $note): bool
    {
        if ($visit->status === 'cancelled' || !app(ClinicalAccess::class)->allows($user, $visit, 'can_edit')) return false;
        if (!$note?->finalized_at) return $visit->status !== 'completed';
        $own = \App\Models\Doctor::whereKey($visit->doctor_id)->where('employee_id', $user->employee_id)->exists();
        return $note->finalized_at->gt(now()->subHours(24))
            && ($own || (app(ClinicalAccess::class)->can($user, 'can_verify') && app(ClinicalAccess::class)->can($user, 'can_approve')));
    }
    public function save(User $user, Consultation $visit, array $input, string $action): ClinicalNote
    {
        app(ClinicalAccess::class)->authorize($user, $visit, 'can_edit');
        $rules = ['version' => 'required|integer|min:0', 'reason' => 'nullable|string|max:2000', 'document' => 'required|array'];
        foreach (self::TEXT as $field) $rules['document.'.$field] = 'nullable|string|max:10000';
        foreach (['temperature', 'pulse', 'systolic', 'diastolic', 'respiratory_rate', 'height', 'weight'] as $field) $rules['document.'.$field] = 'nullable|numeric|min:0|max:10000';
        $rules['document.spo2'] = 'nullable|numeric|between:0,100';
        $rules['document.systolic'] = 'nullable|numeric|min:0|max:10000|required_with:document.diastolic';
        $rules['document.diastolic'] = 'nullable|numeric|min:0|max:10000|required_with:document.systolic';
        $rules['document.vitals_time'] = 'nullable|date|before_or_equal:now';
        $rules['document.refer_admission'] = 'boolean';
        $rules['document.department_id'] = ['nullable', Rule::exists('departments', 'id')->where('is_active', true)->where('has_admission', true)];
        $rules['document.referral_doctor_id'] = ['nullable', Rule::exists('doctors', 'id')->where('is_active', true)];
        $rules['document.priority'] = 'nullable|in:routine,urgent,emergency';
        foreach (self::KINDS as $kind) {
            $rules['document.'.$kind] = ($kind === 'physical_examination' ? 'sometimes' : 'present').'|array|max:100';
            $rules['document.'.$kind.'.*.id'] = 'nullable|integer|min:1';
            $rules['document.'.$kind.'.*.text'] = 'nullable|string|max:500';
            $rules['document.'.$kind.'.*.notes'] = 'nullable|string|max:2000';
            $rules['document.'.$kind.'.*.primary'] = 'boolean';
            $rules['document.'.$kind.'.*.finding'] = 'nullable|string|max:5000';
            $rules['document.'.$kind.'.*.severity'] = 'nullable|in:mild,moderate,severe';
            $rules['document.'.$kind.'.*.diagnosis_type'] = 'nullable|in:primary,secondary,provisional,working';
        }
        foreach (['dose', 'days', 'quantity'] as $f) $rules['document.prescription.*.'.$f] = 'nullable|numeric|gt:0|max:1000000';
        foreach (['dose_unit', 'route', 'instructions', 'strength', 'formulation'] as $f) $rules['document.prescription.*.'.$f] = 'nullable|string|max:1000';
        $rules['document.prescription.*.frequency'] = ['nullable', Rule::in(array_keys(config('clinical.frequencies')))];
        $rules['document.prescription.*.store_id'] = 'required|integer';
        $data = Validator::make($input, $rules)->validate();
        return DB::transaction(function () use ($user, $visit, $data, $action) {
            $contextService = app(\App\Services\Inpatient\AdmissionOrderContext::class);
            $contextService->lockPatient($visit->patient_id);
            $serviceContext = $contextService->capture($visit->patient_id);
            $visit = Consultation::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $note = ClinicalNote::where('consultation_id', $visit->id)->lockForUpdate()->first();
            abort_unless($this->editable($user, $visit, $note), 403, 'This consultation is read-only. Use an authorized correction.');
            abort_if(($note?->version ?? 0) !== (int) $data['version'], 409, 'This consultation changed. Reload before saving.');
            $before = $note?->document;
            $doc = array_intersect_key($data['document'], array_flip(array_merge(self::TEXT, self::KINDS,
                ['temperature','pulse','systolic','diastolic','respiratory_rate','height','weight','spo2','vitals_time','refer_admission','department_id','referral_doctor_id','priority'])));
            // Validate dependent referral, rather than accepting a doctor from another department.
            if ($doc['refer_admission'] ?? false) {
                if (empty($doc['admission_reason']) || empty($doc['department_id'])) throw ValidationException::withMessages(['document.admission_reason' => 'Admission reason and department are required.']);
                if (!empty($doc['referral_doctor_id'])) {
                    $valid = \App\Models\Doctor::whereKey($doc['referral_doctor_id'])->where('is_active', true)->whereHas('employee', fn ($q) => $q->where('employment_status', 'active')->where('department_id', $doc['department_id']))->exists();
                    abort_unless($valid, 422, 'Requested doctor must belong to the requested department.');
                }
            }
            $orders = ClinicalOrder::where('consultation_id', $visit->id)
                ->when($serviceContext, fn ($q) => $q->where('inpatient_admission_id', $serviceContext['inpatient_admission_id']))->lockForUpdate()->get();
            foreach (self::KINDS as $kind) {
                $lines = []; $keys = [];
                foreach ($doc[$kind] ?? [] as $line) {
                    $key = (string) ($line['id'] ?? '');
                    $submitted = $orders->first(fn ($o) => $o->kind === $kind && $o->selection_key === $key && $o->status !== 'cancelled');
                    $amendPrescription = $submitted && $note?->finalized_at && $kind === 'prescription' && $submitted->status === 'pending';
                    $previous = collect($before[$kind] ?? [])->first(fn($old) => !empty($line['id'])
                        ? (int)($old['id'] ?? 0) === (int)$line['id']
                        : empty($old['id']) && ($old['text'] ?? '') === ($line['text'] ?? ''));
                    // Existing snapshots remain authoritative when master names, codes or activation change.
                    if (array_key_exists($kind, \App\Models\ClinicalTerm::KINDS) && $previous) {
                        $resolved = array_merge($previous, array_intersect_key($line,array_flip(['finding','notes','primary','diagnosis_type','severity'])));
                    } else {
                        $resolved = $submitted && !$amendPrescription ? $submitted->details : app(ClinicalCatalog::class)->resolve($user, $kind, $line);
                    }
                    if ($amendPrescription && $resolved != $submitted->details) {
                        foreach (['days','quantity','instructions'] as $field) if (!isset($resolved[$field]) || trim((string)$resolved[$field]) === '') throw ValidationException::withMessages(['prescription'=>'Complete dosage, days and total for the prescription amendment.']);
                        $original = $submitted->details;
                        $submitted->update(['details'=>$resolved,'version'=>$submitted->version+1]);
                        $this->audit($visit->id,$user,'amend_prescription',$original,$resolved,$data['reason'] ?? null);
                    }
                    $resolvedKey = $resolved['id'] ?? 'legacy:'.hash('sha256',$resolved['text']);
                    if (isset($keys[$resolvedKey])) continue;
                    $keys[$resolvedKey] = true; $lines[] = $resolved;
                }
                foreach ($orders->where('kind', $kind) as $order) {
                    if ($order->status === 'cancelled' || isset($keys[$order->selection_key])) continue;
                    if ($note?->finalized_at && in_array($kind, ['laboratory','prescription'], true)) {
                        if ($order->status !== 'pending') throw ValidationException::withMessages([$kind=>'Cannot remove '.$order->details['text'].': the order is already '.$order->status.'.']);
                        if ($kind === 'laboratory' && \Illuminate\Support\Facades\Schema::hasTable('opd_bill_lines')
                            && DB::table('opd_bill_lines')->where('clinical_order_id', $order->id)->exists()) {
                            throw ValidationException::withMessages([$kind => 'This request has already been billed and cannot be removed from the consultation.']);
                        }
                        $original = $order->toArray();
                        $order->update(['status'=>'cancelled','version'=>$order->version+1]);
                        $this->audit($visit->id,$user,'cancel_'.$kind,$original,$order->toArray(),$data['reason'] ?? null);
                    } else $lines[] = $order->details;
                }
                $doc[$kind] = $lines;
            }
            if (collect($doc['diagnosis'])->where('primary', true)->count() > 1) throw ValidationException::withMessages(['document.diagnosis' => 'Select only one primary diagnosis.']);
            $vitalKeys = ['temperature','pulse','systolic','diastolic','respiratory_rate','spo2','height','weight','vitals_time'];
            $oldVitals = array_filter(array_intersect_key($before ?? [], array_flip($vitalKeys)), fn($v) => $v !== null && $v !== '');
            $newVitals = array_filter(array_intersect_key($doc, array_flip($vitalKeys)), fn($v) => $v !== null && $v !== '');
            if ($oldVitals != $newVitals) {
                $doc['vitals_recorded_by'] = $user->id; $doc['vitals_recorder'] = $user->employee?->full_name ?: $user->username; $doc['vitals_recorded_at'] = now()->toIso8601String();
            } else foreach (['vitals_recorded_by','vitals_recorder','vitals_recorded_at'] as $k) $doc[$k] = $before[$k] ?? null;
            $note ??= new ClinicalNote(['consultation_id' => $visit->id, 'version' => 0]);
            $wasFinal = (bool) $note->finalized_at;
            $note->fill(['document' => $doc, 'version' => $note->version + 1, 'updated_by' => $user->id]);
            $note->save();
            foreach (array_keys(\App\Models\ClinicalTerm::KINDS) as $kind) {
                $selected = [];
                foreach ($doc[$kind] ?? [] as $line) {
                    if (empty($line['id'])) continue;
                    $selected[] = $line['id'];
                    DB::table('clinical_selections')->updateOrInsert(
                        ['consultation_id'=>$visit->id,'clinical_term_id'=>$line['id']],
                        ['kind'=>$kind,'snapshot'=>json_encode($line),'finding'=>$line['finding'] ?? null,'notes'=>$line['notes'] ?? null,
                            'is_primary'=>$line['primary'] ?? false,'created_at'=>$note->created_at,'updated_at'=>now()]);
                }
                DB::table('clinical_selections')->where('consultation_id',$visit->id)->where('kind',$kind)->whereNotIn('clinical_term_id',$selected)->delete();
            }
            // Drafts retain editable selections. Finalization submits every service atomically.
            if ($action === 'finalize') {
                foreach (['laboratory','radiology','procedure','prescription'] as $kind) {
                    if (empty($doc[$kind])) continue;
                    $this->submit($user, $visit, $kind, $note->version, $data['reason'] ?? null);
                    $note->refresh();
                }
                if (!$wasFinal) $note->fill(['finalized_at' => now(), 'finalized_by' => $user->id]);
                $note->save();
            }
            $visit->update(['status' => $note->finalized_at ? 'completed' : 'in_progress']);
            $this->audit($visit->id, $user, $wasFinal ? 'amendment' : $action, $before, $doc, $data['reason'] ?? null);
            return $note;
        });
    }
    public function submit(User $user, Consultation $visit, string $kind, int $version, ?string $reason): array
    {
        app(ClinicalAccess::class)->authorize($user, $visit, 'can_edit');
        abort_unless(in_array($kind, ['laboratory','radiology','procedure','prescription']), 422);
        return DB::transaction(function () use ($user, $visit, $kind, $version, $reason) {
            $orderContext = app(\App\Services\Inpatient\AdmissionOrderContext::class);
            $orderContext->lockPatient($visit->patient_id);
            $visit = Consultation::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $note = ClinicalNote::where('consultation_id', $visit->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->editable($user, $visit, $note), 403);
            abort_if($note->version !== $version, 409, 'Reload the current clinical record before submitting.');
            $created = [];
            $admissionContext = $orderContext->capture($visit->patient_id);
            foreach ($note->document[$kind] ?? [] as $line) {
                $existing = ClinicalOrder::where('consultation_id', $visit->id)->where('kind', $kind)->where('selection_key', (string) $line['id'])
                    ->when($admissionContext, fn ($q) => $q->where('inpatient_admission_id', $admissionContext['inpatient_admission_id']))->lockForUpdate()->first();
                if ($existing && $existing->status !== 'cancelled') continue;
                abort_unless(app(ClinicalAccess::class)->allows($user, $visit, 'can_create'), 403,
                    'Creating service orders requires Create permission in the Doctor menu.');
                $line = app(ClinicalCatalog::class)->resolve($user, $kind, $line);
                if ($kind === 'prescription') {
                    foreach (['days','quantity','instructions'] as $f) if (!isset($line[$f]) || trim((string)$line[$f]) === '' || $line[$f] === 0) throw ValidationException::withMessages(['prescription' => 'Enter the complete dosage instructions, number of days and total quantity before signing.']);
                }
                if ($existing) {
                    if ($admissionContext && $existing->inpatient_admission_id !== $admissionContext['inpatient_admission_id']) {
                        throw ValidationException::withMessages([$kind => 'This cancelled request belongs to an earlier encounter and cannot be resubmitted in the current stay.']);
                    }
                    $original = $existing->toArray();
                    $existing->update(['details'=>$line,'status'=>'pending','version'=>$existing->version+1]);
                    $o = $existing;
                    $this->audit($visit->id,$user,'restore_'.$kind,$original,$o->toArray(),$reason);
                } else $o = ClinicalOrder::create(['consultation_id' => $visit->id, 'patient_id' => $visit->patient_id, 'doctor_id' => $visit->doctor_id,
                    'kind' => $kind, 'selection_key' => (string) $line['id'], 'details' => $line, 'submitted_by' => $user->id, 'status' => 'pending', ...$admissionContext]);
                // Globally unique database identity; no existing service order sequence existed to reuse.
                if (!$o->reference) $o->update(['reference' => strtoupper(substr($kind, 0, 3)).'-'.now()->format('Y').'-'.str_pad((string) $o->id, 8, '0', STR_PAD_LEFT)]);
                $created[] = $o->reference;
            }
            if ($created) {
                $note->increment('version');
                $this->audit($visit->id, $user, 'submit_'.$kind, null, ['references' => $created], $reason);
            }
            return ['references' => $created, 'version' => $note->version];
        });
    }
    public function correction(User $user, Consultation $visit, string $reason, string $text): void
    {
        app(ClinicalAccess::class)->authorize($user, $visit, 'can_reverse');
        DB::transaction(function () use ($user, $visit, $reason, $text) {
            Consultation::whereKey($visit->id)->lockForUpdate()->firstOrFail();
            $note = ClinicalNote::where('consultation_id', $visit->id)->lockForUpdate()->firstOrFail();
            abort_unless($note->finalized_at, 422, 'Only finalized documentation accepts a correction.');
            $this->audit($visit->id, $user, 'correction', null, ['addendum' => $text], $reason);
        });
    }
    public function audit(int $visit, User $user, string $action, ?array $before, array $after, ?string $reason): void
    {
        DB::table('clinical_revisions')->insert(['consultation_id' => $visit, 'user_id' => $user->id, 'action' => $action, 'reason' => $reason,
            'before_document' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR), 'after_document' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }
}
