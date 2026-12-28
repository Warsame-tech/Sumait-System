{{-- Nursing Dashboard windows: Change Doctor, Discharge Intimation, Discharge Summary / General Template, Nursing Assessment Form. --}}
@php($A = \App\Services\Nursing\NursingAssessment::class)
@if($canTransfer)
<dialog class="ns-sr ns-win ns-cd" id="nsChangeDoctor" aria-labelledby="nsCdTitle" data-panel="{{ route('nursing.doctor.panel', 0) }}">
    <header class="ns-sr-head"><h2 id="nsCdTitle">Change Doctor</h2><button type="button" data-win-close aria-label="Close change doctor">×</button></header>
    <div class="ns-win-body">
        <p class="ns-win-patient" data-win="patient"></p>
        <p class="ns-win-hint">Select a doctor, then choose whether they become the primary or the secondary doctor.</p>
        <div class="ns-cd-list" id="nsCdList"></div>
    </div>
    <footer class="ns-sr-foot"><small data-win="message" role="status"></small><button type="button" class="ns-sr-primary" data-win-close>Close</button></footer>
</dialog>
@endif

@if($can('chart'))
<dialog class="ns-sr ns-win ns-di" id="nsDischarge" aria-labelledby="nsDiTitle" data-panel="{{ route('nursing.discharge.panel', 0) }}">
    <header class="ns-sr-head"><h2 id="nsDiTitle">Discharge Intimation</h2><button type="button" data-win-close aria-label="Close discharge intimation">×</button></header>
    <form class="ns-win-body" id="nsDiForm" novalidate>
        <p class="ns-win-patient" data-win="patient"></p>
        <p class="ns-di-state" id="nsDiState" hidden></p>
        <div class="ns-win-row"><span class="ns-win-label">Ward</span><strong data-win="ward">—</strong></div>
        <div class="ns-win-row"><label class="ns-win-label" for="nsDiDate">Discharge Time</label><div class="ns-win-inline"><input type="date" id="nsDiDate" required><input type="time" id="nsDiTime" required></div></div>
        <div class="ns-win-row ns-win-top"><span class="ns-win-label">Discharge Type</span><div class="ns-di-types">
            @foreach(\App\Services\Nursing\NursingWorkspace::DISCHARGE_TYPES as $value => $label)<label class="ns-radio"><input type="radio" name="discharge_type" value="{{ $value }}"> {{ $label }}</label>@endforeach
        </div></div>
        <div class="ns-win-row ns-win-top"><label class="ns-win-label" for="nsDiNotes">Notes</label><textarea id="nsDiNotes" rows="3" maxlength="2000"></textarea></div>
        <div class="ns-win-row"><label class="ns-win-label" for="nsDiNurse">Nurse</label><input id="nsDiNurse" readonly></div>
    </form>
    <footer class="ns-sr-foot"><small data-win="message" role="status"></small>
        <button type="button" class="ns-sr-primary ns-danger" id="nsDiCancel" hidden>Cancel Intimation</button>
        <button type="submit" form="nsDiForm" class="ns-sr-primary" id="nsDiSubmit">Discharge Intimation</button>
        <button type="button" class="ns-sr-primary" id="nsDiRefresh">Refresh</button>
        <button type="button" class="ns-sr-primary" data-win-close>Close</button></footer>
</dialog>

<dialog class="ns-sr ns-win ns-doc" id="nsDocument" aria-labelledby="nsDocTitle" data-panel="{{ route('nursing.documents.panel', 0) }}">
    <header class="ns-sr-head"><h2 id="nsDocTitle">Discharge Summary</h2><button type="button" data-win-close aria-label="Close document">×</button></header>
    <div class="ns-win-body">
        <p class="ns-win-patient" data-win="patient"></p>
        <div class="ns-doc-bar">
            <label for="nsDocTemplate">Select Template</label><select id="nsDocTemplate"><option value="">-Select Template-</option></select>
            <span id="nsDocSavedWrap" hidden><label for="nsDocSaved">Saved</label><select id="nsDocSaved"><option value="">New document</option></select></span>
            <small id="nsDocInfo"></small>
        </div>
        <div class="ns-doc-editor"><textarea id="nsDocEditor" aria-label="Document text"></textarea></div>
    </div>
    <footer class="ns-sr-foot"><small data-win="message" role="status"></small>
        <button type="button" class="ns-sr-primary" id="nsDocAsTemplate" hidden>Save as Template</button>
        <button type="button" class="ns-sr-primary" id="nsDocPrint">Print</button>
        <button type="button" class="ns-sr-primary" id="nsDocSave">Save</button>
        <button type="button" class="ns-sr-primary" data-win-close>Close</button></footer>
</dialog>

<dialog class="ns-sr ns-win ns-as" id="nsAssessment" aria-labelledby="nsAsTitle" data-panel="{{ route('nursing.assessment.panel', 0) }}">
    <header class="ns-sr-head"><h2 id="nsAsTitle">Nursing Assessment Form</h2><button type="button" data-win-close aria-label="Close nursing assessment">×</button></header>
    <form class="ns-win-body" id="nsAsForm" novalidate>
        <div class="ns-as-patient"><h3>Patient Details</h3>
            <dl><div><dt>Name / Age / Sex</dt><dd data-as="name">—</dd></div><div><dt>Admission No.</dt><dd data-as="number">—</dd></div><div><dt>UHID</dt><dd data-as="uhid">—</dd></div><div><dt>Diagnosis</dt><dd data-as="diagnosis">—</dd></div></dl>
            <small id="nsAsLast"></small>
        </div>
        @php($num = fn ($k) => '<label class="ns-as-num"><span>'.e($A::NUMBERS[$k][0]).' <small>('.e($A::NUMBERS[$k][1]).')</small></span><input type="number" step="any" name="'.$k.'" min="'.$A::NUMBERS[$k][2].'" max="'.$A::NUMBERS[$k][3].'"></label>')
        @php($choice = fn ($k) => '<fieldset class="ns-as-choice"><legend>'.e($A::CHOICES[$k][0]).'</legend>'.collect($A::CHOICES[$k][1])->map(fn ($l, $v) => '<label class="ns-radio"><input type="radio" name="'.$k.'" value="'.$v.'"> '.e($l).'</label>')->implode('').'</fieldset>')
        @php($yes = fn ($k) => '<fieldset class="ns-as-choice ns-as-yes"><legend>'.e($A::YES_NO[$k]).'</legend><label class="ns-radio"><input type="radio" name="'.$k.'" value="no"> No</label><label class="ns-radio"><input type="radio" name="'.$k.'" value="yes"> Yes</label><input class="ns-as-details" name="'.$k.'_details" maxlength="1000" placeholder="Details" hidden></fieldset>')
        @php($text = fn ($k) => '<label class="ns-as-text"><span>'.e($A::TEXTS[$k]).'</span><input name="'.$k.'" maxlength="1000"></label>')
        <ol class="ns-as-list">
            <li>{!! $num('height') !!}{!! $num('weight') !!}{!! $num('muac') !!}</li>
            <li>{!! $num('pulse') !!}{!! $num('respiratory_rate') !!}{!! $num('temperature') !!}<label class="ns-as-num"><span>BP <small>(mm-Hg)</small></span><span class="ns-as-bp"><input type="number" step="any" name="systolic" min="0" max="300" aria-label="Systolic" placeholder="Sys"> / <input type="number" step="any" name="diastolic" min="0" max="300" aria-label="Diastolic" placeholder="Dia"></span></label>{!! $num('spo2') !!}</li>
            <li>{!! $choice('peripheral_pulse') !!}{!! $choice('periphery') !!}</li>
            <li>{!! $text('diet_advised') !!}</li>
            <li>{!! $text('diet_supplement') !!}{!! $text('diet_specification') !!}</li>
            <li>{!! $yes('bed_sore') !!}</li>
            <li>{!! $yes('injury_mark') !!}</li>
            <li>{!! $choice('iv_line') !!}{!! $text('iv_remark') !!}</li>
            <li>{!! $yes('previous_hospitalization') !!}{!! $yes('on_medication') !!}</li>
            <li>{!! $yes('allergy') !!}</li>
            <li>{!! $yes('transfusion') !!}</li>
            <li>{!! $yes('procedure') !!}</li>
            <li>{!! $yes('restraints') !!}</li>
            <li><fieldset class="ns-as-choice ns-as-pain"><legend>Pain Score Chart</legend>
                @foreach($A::PAIN as $score => $label)
                @php($t = $score / 10)
                <label class="ns-pain"><svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="20" r="18" fill="hsl({{ 120 - 120 * $t }} 70% 72%)" stroke="#5b6b78"/><circle cx="13.5" cy="16" r="2.2" fill="#24384a"/><circle cx="26.5" cy="16" r="2.2" fill="#24384a"/><path d="M12 {{ 27 + 2 * $t }} Q20 {{ 33 - 12 * $t }} 28 {{ 27 + 2 * $t }}" fill="none" stroke="#24384a" stroke-width="2.2" stroke-linecap="round"/></svg><span>{{ $score }}</span><small>{{ $label }}</small><input type="radio" name="pain_score" value="{{ $score }}"></label>
                @endforeach
            </fieldset></li>
            <li>{!! $yes('pain_medicine') !!}</li>
            <li><label class="ns-as-text"><span>Assessment Time</span><input type="datetime-local" name="assessment_at" required></label></li>
            <li><label class="ns-as-text"><span>Name Of Staff Nurse</span><input id="nsAsStaff" readonly></label></li>
        </ol>
    </form>
    <footer class="ns-sr-foot"><small data-win="message" role="status"></small><button type="submit" form="nsAsForm" class="ns-sr-primary" id="nsAsSave">Save</button><button type="button" class="ns-sr-primary" data-win-close>Close</button></footer>
</dialog>
<link rel="stylesheet" href="{{ asset('vendor/summernote/summernote-lite.min.css') }}">
@endif
@push('scripts')
@if($can('chart'))<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="{{ asset('vendor/summernote/summernote-lite.min.js') }}"></script>@endif
<script src="{{ asset('js/nursing-windows.js').'?v='.filemtime(public_path('js/nursing-windows.js')) }}" defer></script>
@endpush
