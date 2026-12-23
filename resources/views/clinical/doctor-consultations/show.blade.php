@extends('layouts.app')
@section('title', 'Doctor Consultation')
@section('page_title', 'Doctor Consultation')
@section('content')
@php
    $doc = $note?->document ?? [];
    $labels = ['symptom'=>'Symptoms','diagnosis'=>'Diagnoses','physical_examination'=>'Physical Examination','laboratory'=>'Laboratory Tests','radiology'=>'Radiology Tests','procedure'=>'Procedures','prescription'=>'Medicine Prescriptions'];
    $fields = ['chief_complaint'=>'Chief complaint','duration'=>'Symptom duration','symptom_notes'=>'Symptom notes','family_history'=>'Family history','medical_history'=>'Past medical history','surgical_history'=>'Past surgical history','allergies'=>'Known allergies','current_medications'=>'Current medications','additional_history'=>'Additional history','examination'=>'General examination','assessment'=>'Assessment','plan'=>'Treatment plan','follow_up'=>'Follow-up instructions','remarks'=>'Clinical remarks','admission_reason'=>'Admission reason','referral_notes'=>'Referral notes'];
    $vitals = ['temperature'=>'Temperature (°C)','pulse'=>'Pulse (beats/min)','systolic'=>'Systolic BP (mmHg)','diastolic'=>'Diastolic BP (mmHg)','respiratory_rate'=>'Respiratory rate (/min)','spo2'=>'Oxygen saturation (%)','height'=>'Height (cm)','weight'=>'Weight (kg)'];
    $access = app(\App\Services\Clinical\ClinicalAccess::class);
    $editDeadline = $note?->finalized_at?->copy()->addHours(24);
    $clientConfig = ['document'=>$displayDocument,'version'=>$note?->version ?? 0,'editable'=>$editable,'finalized'=>(bool)$note?->finalized_at,'orders'=>$orders->map(fn($o)=>['kind'=>$o->kind,'id'=>$o->selection_key,'reference'=>$o->reference,'status'=>$o->status]),'frequencies'=>config('clinical.frequencies'),'base'=>route('clinical.doctor-consultations.show',$consultation),'csrf'=>csrf_token()];
@endphp
<div class="clinical-workspace {{ $editable ? 'cw-editing' : 'cw-reading' }}" id="clinicalWorkspace">
    <div class="cw-toolbar no-print">
        <div><h1>Doctor Consultation</h1><p>{{ $consultation->consultation_no }} · {{ ucfirst(str_replace('_',' ',$consultation->status)) }}{{ $historical && !$editable ? ' · Historical record — read only' : '' }}</p></div>
        <div class="cw-actions"><a class="cw-button" href="{{ route('dashboards.doctor') }}">Back to Dashboard</a><button class="cw-button" type="button" onclick="window.print()">Print</button>
        @if(!$editable && $canEditVisit)<button type="button" class="cw-button cw-primary" id="cwEdit" data-url="{{ $editUrl }}">Edit</button>@endif
        @if($editable)<button class="cw-button" id="cwReset" type="button">Reset Unsaved Changes</button><button class="cw-button cw-primary" id="cwSave" type="button">{{ $note?->finalized_at ? 'Save Changes' : 'Save Draft' }}</button><button class="cw-button cw-primary" id="cwFinalize" type="button">{{ $note?->finalized_at ? 'Save Amendment' : 'Finalize Consultation' }}</button>@endif</div>
    </div>
    <div id="cwError" class="cw-error no-print" role="alert" hidden></div>
    <div class="cw-layout no-print">
        <aside>
            <section class="cw-card"><div class="cw-patient">
                @if($consultation->patient->photo_path)<img src="{{ $consultation->patient->photo_url }}" alt="Patient photo">@endif
                <div><h2>{{ $consultation->patient->full_name }}</h2><strong>{{ $consultation->patient->uhid }}</strong><p>{{ $consultation->patient->age_display }} · {{ ucfirst($consultation->patient->gender) }}</p></div>
            </div><dl><dt>Contact</dt><dd>{{ $consultation->patient->mobile_number ?: '—' }}</dd><dt>Consultation</dt><dd>{{ $consultation->consultation_no }}</dd><dt>Visit</dt><dd>{{ ucfirst(str_replace('_',' ',$consultation->visit_type)) }}</dd><dt>Doctor</dt><dd>{{ $consultation->doctor->employee->full_name }}</dd><dt>Department</dt><dd>{{ $consultation->doctor->employee->department?->name }}</dd><dt>Date</dt><dd>{{ $consultation->consultation_date->format('d M Y H:i') }}</dd></dl></section>
            <details class="cw-card" open><summary>Previous consultations</summary>
                <table class="cw-visit-history">
                    <thead><tr><th scope="col">Visit</th><th scope="col">Visit Date</th><th scope="col"><span class="sr-only">Open</span></th></tr></thead>
                    <tbody>
                        @foreach($history->reverse()->values() as $visit)
                            <tr @class(['cw-current-visit' => $visit->id === $consultation->id])>
                                <td>{{ $loop->iteration }}</td>
                                <td><time datetime="{{ $visit->consultation_date->toIso8601String() }}">{{ $visit->consultation_date->format('d/m/Y H:i:s') }}</time></td>
                                <td>
                                    <a class="cw-visit-open" href="{{ route('clinical.doctor-consultations.show', ['consultation'=>$active->id, 'history'=>$visit->id]) }}" aria-label="Open visit {{ $loop->iteration }}" @if($visit->id === $consultation->id) aria-current="true" @endif>
                                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none">
                                            <path d="m6 3 5 5-5 5" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                                        </svg>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if($historical)<a class="cw-button" href="{{ route('clinical.doctor-consultations.show',$active) }}">Return to active consultation</a>@endif
            </details>
        </aside>
        <main>
            @if(!$editable)<div class="cw-card">@if($editDeadline && !$editDeadline->isFuture())The 24-hour editing window ended {{ $editDeadline->format('d M Y H:i T') }}. This record is read-only.@elseif($canEditVisit)Use Edit to update this visit within the 24-hour window.@else This record is read-only. {{ !$note ? 'No clinical documentation has been saved for this visit.' : '' }}@endif</div>@endif
            @if($note?->finalized_at)<div class="cw-card">Finalized {{ $note->finalized_at->format('d M Y H:i T') }}. Editing deadline: {{ $editDeadline->format('d M Y H:i T') }}.</div>@endif
            <form id="cwForm"><fieldset class="cw-clinical-grid" @disabled(!$editable)>
                <section class="cw-card cw-section cw-symptoms"><h2>Symptoms</h2><select class="cw-selector" data-kind="symptom" aria-label="Search symptoms"></select><div data-lines="symptom"></div><label>Chief complaint<textarea data-field="chief_complaint" maxlength="10000">{{ $doc['chief_complaint'] ?? '' }}</textarea></label><details><summary>Duration &amp; notes</summary><label>Duration<input data-field="duration" value="{{ $doc['duration'] ?? '' }}"></label><label>Symptom notes<textarea data-field="symptom_notes">{{ $doc['symptom_notes'] ?? '' }}</textarea></label></details></section>
                <section class="cw-card cw-section cw-family"><h2>Family History</h2><label class="cw-fill-label"><span class="sr-only">Family history</span><textarea data-field="family_history" aria-label="Family history" maxlength="10000">{{ $doc['family_history'] ?? '' }}</textarea></label></section>
                <section class="cw-card cw-section cw-past"><h2>Past History</h2><label>Past medical history<textarea data-field="medical_history">{{ $doc['medical_history'] ?? '' }}</textarea></label><details><summary>Surgery, allergies &amp; medications</summary>@foreach(['surgical_history','allergies','current_medications','additional_history'] as $f)<label>{{ $fields[$f] }}<textarea data-field="{{ $f }}" maxlength="10000">{{ $doc[$f] ?? '' }}</textarea></label>@endforeach</details></section>
                <section class="cw-card cw-section cw-examination"><h2>General Examination</h2><div class="cw-grid cw-vitals"><label>Consciousness<input data-field="consciousness" value="{{ $doc['consciousness'] ?? '' }}"></label>@foreach(['temperature','pulse','systolic','diastolic'] as $f)<label>{{ $vitals[$f] }}<input type="number" min="0" step="any" data-field="{{ $f }}" value="{{ $doc[$f] ?? '' }}"></label>@endforeach</div><details><summary>More vitals &amp; examination</summary><div class="cw-grid cw-vitals">@foreach(['respiratory_rate','spo2','height','weight'] as $f)<label>{{ $vitals[$f] }}<input type="number" min="0" step="any" data-field="{{ $f }}" value="{{ $doc[$f] ?? '' }}"></label>@endforeach</div><label>Measurement time<input type="datetime-local" data-field="vitals_time" value="{{ empty($doc['vitals_time']) ? '' : \Carbon\Carbon::parse($doc['vitals_time'])->format('Y-m-d\TH:i') }}"></label><p class="cw-muted">{{ $doc['vitals_recorder'] ?? '' }} {{ $doc['vitals_recorded_at'] ?? '' }}</p><label>General examination<textarea data-field="examination">{{ $doc['examination'] ?? '' }}</textarea></label></details></section>
                <section class="cw-card cw-section cw-physical-examination">
                    <h2>Physical Examination</h2>
                    <label>Category / System<select id="cwExaminationCategory"><option value="">All systems</option>@foreach($examinationCategories as $category)<option>{{ $category }}</option>@endforeach</select></label>
                    <select class="cw-selector" data-kind="physical_examination" aria-label="Search examinations"></select>
                    <div data-lines="physical_examination"></div>
                </section>
                @foreach(['laboratory','radiology','procedure'] as $kind)<section class="cw-card cw-section cw-{{ $kind }}"><h2>{{ $labels[$kind] }}</h2><select class="cw-selector" data-kind="{{ $kind }}" aria-label="Search {{ $labels[$kind] }}"></select><div data-lines="{{ $kind }}"></div></section>@endforeach
                <section class="cw-card cw-section cw-prescription"><h2>Medicine Prescriptions</h2><div class="cw-medicine-search"><select class="cw-selector" data-kind="prescription" aria-label="Search medicines"></select><label><span class="sr-only">Store</span><select id="cwStore" aria-label="Store">@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></label></div><div data-lines="prescription"></div></section>
                <section class="cw-card cw-section cw-diagnosis"><h2>Diagnosis</h2><select class="cw-selector" data-kind="diagnosis" aria-label="Search diagnoses"></select><div data-lines="diagnosis"></div></section>
                <section class="cw-card cw-section cw-remarks"><h2>Clinical Remarks</h2><label>Assessment<textarea data-field="assessment">{{ $doc['assessment'] ?? '' }}</textarea></label><details><summary>Treatment plan, follow-up &amp; remarks</summary>@foreach(['plan','follow_up','remarks'] as $f)<label>{{ $fields[$f] }}<textarea data-field="{{ $f }}">{{ $doc[$f] ?? '' }}</textarea></label>@endforeach</details></section>
                <section class="cw-card cw-section cw-admission"><h2>Admission Referral</h2><label><input type="checkbox" data-field="refer_admission" @checked($doc['refer_admission'] ?? false)> Refer for admission</label><label>Admission reason<textarea data-field="admission_reason">{{ $doc['admission_reason'] ?? '' }}</textarea></label><details @if($doc['refer_admission'] ?? false) open @endif><summary>Referral details</summary><label>Requested department<select data-field="department_id" id="cwDepartment"><option value="">Select department</option>@foreach($departments as $d)<option value="{{ $d->id }}" @selected(($doc['department_id'] ?? '')==$d->id)>{{ $d->name }}</option>@endforeach</select></label><label>Requested doctor<select data-field="referral_doctor_id" id="cwReferralDoctor"><option value="">Optional</option>@foreach($doctors as $d)<option data-department="{{ $d->employee->department_id }}" value="{{ $d->id }}" @selected(($doc['referral_doctor_id'] ?? '')==$d->id)>{{ $d->employee->full_name }}</option>@endforeach</select></label><label>Priority<select data-field="priority">@foreach(['routine','urgent','emergency'] as $p)<option @selected(($doc['priority'] ?? 'routine')===$p)>{{ $p }}</option>@endforeach</select></label><label>Referral notes<textarea data-field="referral_notes">{{ $doc['referral_notes'] ?? '' }}</textarea></label></details></section>
            </fieldset></form>
            <section class="cw-card"><h2>Submitted Orders &amp; Results</h2>@forelse($orders as $o)<div class="cw-history"><strong>{{ $o->reference }} · {{ $o->details['text'] }} · {{ ucfirst($o->status) }}</strong><span>{{ $o->created_at->format('d M Y H:i') }} · {{ ucfirst($o->kind) }}</span>@if($o->result)<p class="cw-pre">{{ $o->result }}</p>@endif</div>@empty<p>No submitted orders.</p>@endforelse</section>
            <details class="cw-card"><summary>Documentation audit &amp; corrections</summary>@foreach($revisions as $r)<div class="cw-history"><strong>{{ $r->created_at }} · {{ $r->username }} · {{ $r->action }}</strong><p>{{ $r->reason }}</p>@if($r->action==='correction')<p class="cw-pre">{{ json_decode($r->after_document,true)['addendum'] ?? '' }}</p>@endif</div>@endforeach</details>
            @if(!$historical && $note?->finalized_at && $access->can(auth()->user(),'can_reverse'))<section class="cw-card"><h2>Append Clinical Correction</h2><label>Reason<textarea id="cwCorrectionReason"></textarea></label><label>Addendum<textarea id="cwCorrection"></textarea></label><button type="button" class="cw-button" id="cwCorrectionSave">Append Correction</button></section>@endif
        </main>
    </div>
    <article class="cw-print" id="cwPrint">
        <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital">
        <div class="cw-print-heading"><strong>DR. SUMAIT HOSPITAL</strong><strong>ISBITAALKA DR. SUMAIT</strong></div>
        <h1>Clinical Consultation Summary {{ $note?->finalized_at ? '— Finalized' : '— DRAFT' }}</h1>
        <p>{{ $consultation->patient->uhid }} · {{ $consultation->patient->full_name }} · {{ $consultation->patient->age_display }} · {{ $consultation->patient->gender }}</p>
        <p>{{ $consultation->consultation_no }} · {{ $consultation->consultation_date->format('d M Y H:i') }} · {{ ucfirst(str_replace('_',' ',$consultation->visit_type)) }}</p>
        <p>Doctor: {{ $consultation->doctor->employee->full_name }} · {{ $consultation->doctor->employee->department?->name }}</p>
        @foreach($fields as $key=>$label)@if(!empty($doc[$key]))<section><h2>{{ $label }}</h2><p class="cw-pre">{{ $doc[$key] }}</p></section>@endif @endforeach
        <section><h2>Vitals &amp; Examination</h2><p>Consciousness: {{ $doc['consciousness'] ?? '—' }}</p><div class="cw-print-vitals">@foreach($vitals as $key=>$label)@if(isset($doc[$key]))<span>{{ $label }}: {{ $doc[$key] }}</span>@endif @endforeach</div><p>Measured: {{ $doc['vitals_time'] ?? '—' }} · {{ $doc['vitals_recorder'] ?? '' }}</p></section>
        @foreach($labels as $kind=>$label)<section><h2>{{ $label }}</h2>@forelse($doc[$kind] ?? [] as $l)@php($o=$orders->first(fn($o)=>$o->kind===$kind && $o->selection_key===(string)($l['id'] ?? '')))<div class="cw-print-line"><strong>{{ $l['text'] }} {{ !empty($l['primary']) ? '(Primary)' : '' }}</strong> — {{ $o ? $o->reference.' · '.ucfirst($o->status) : (in_array($kind,['symptom','diagnosis','physical_examination']) ? 'Recorded' : 'Unsubmitted selection') }}
        @if(!empty($l['code']))<p>{{ $l['code'] }} · {{ $l['classification'] ?? '' }} {{ $l['version'] ?? '' }}</p>@endif
        @if(!empty($l['finding']))<p class="cw-pre">{{ $l['finding'] }}</p>@endif
        @if(!empty($l['notes']))<p class="cw-pre">{{ $l['notes'] }}</p>@endif
        @if(!empty($l['severity']))<p>Severity: {{ $l['severity'] }}</p>@endif
        @if($kind==='prescription')<p>{{ $l['dose'] ?? '' }} {{ $l['dose_unit'] ?? '' }} · {{ $l['route'] ?? '' }} · {{ $l['frequency'] ?? '' }} · {{ $l['days'] ?? '' }} days · Quantity {{ $l['quantity'] ?? '' }} {{ ($l['quantity_basis'] ?? '') === 'administrations' ? 'scheduled doses' : ($l['unit'] ?? '') }} · {{ $l['store'] ?? '' }}</p><p>{{ $l['strength'] ?? '' }} {{ $l['formulation'] ?? '' }} {{ $l['instructions'] ?? '' }}</p>@endif @if($o?->result)<p class="cw-pre">Result: {{ $o->result }}</p>@endif</div>@empty<p>None recorded.</p>@endforelse</section>@endforeach
        @if($doc['refer_admission'] ?? false)<section><h2>Admission Referral — Requested</h2><p>{{ $departments->firstWhere('id',$doc['department_id'] ?? null)?->name }} · {{ $doc['priority'] ?? '' }} · {{ $doctors->firstWhere('id',$doc['referral_doctor_id'] ?? null)?->employee?->full_name }}</p></section>@endif
        @foreach($revisions->whereIn('action',['amendment','correction']) as $r)<section><h2>{{ ucfirst($r->action) }} · {{ $r->created_at }}</h2><p>{{ $r->username }} · {{ $r->reason }}</p>@if($r->action==='correction')<p>{{ json_decode($r->after_document,true)['addendum'] ?? '' }}</p>@endif</section>@endforeach
        <p class="cw-signature">Doctor signature: _____________________________ &nbsp; Date: __________________</p>
    </article>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet" href="{{ asset('css/clinical-workspace.css') . '?v=' . filemtime(public_path('css/clinical-workspace.css')) }}">
@endpush
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>window.clinicalWorkspace = @json($clientConfig);</script>
<script src="{{ asset('js/clinical-workspace.js') . '?v=' . filemtime(public_path('js/clinical-workspace.js')) }}"></script>
@endpush
