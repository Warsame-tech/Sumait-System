<section id="patientAdmission" class="ipd-page admission-page" data-page="true"
    data-patient-id="{{ $patient->id }}"
    data-context-url="{{ route('patients.inpatient-admission.context', $patient) }}"
    data-store-url="{{ route('patients.inpatient-admission.store', $patient) }}"
    data-availability-url="{{ route('inpatient.availability') }}">
    <header class="ipd-heading">
        <div><div class="ipd-eyebrow">Patients · Inpatient care</div><h1>Patient Admission</h1></div>
        <a class="ipd-link" href="{{ route('patients.index') }}">Back to Patients</a>
    </header>
    <p data-patient-admission-message role="alert" hidden class="admission-error"></p>
    <form id="patientAdmissionForm">
        <div data-form-errors role="alert" hidden class="admission-error" tabindex="-1"></div>
        <input type="hidden" name="request_key">
        <fieldset data-admission-fields disabled>
            <section class="ipd-card admission-patient" aria-label="Patient information">
                <div><span>Patient name</span><strong data-patient-name>{{ $patient->full_name }}</strong></div>
                <div><span>UHID</span><strong data-patient-uhid>{{ $patient->uhid }}</strong></div>
                <div><span>Age / Gender</span><strong data-patient-age>{{ $patient->age_display ?? '—' }} / {{ $patient->gender ? ucfirst($patient->gender) : '—' }}</strong></div>
                <div><span>Address</span><strong data-patient-address>{{ $patient->address ?: '—' }}</strong></div>
            </section>

            <section class="ipd-card admission-section">
                <h2><span class="admission-step">1</span> Admission details</h2>
                <div class="admission-grid">
                    <input type="hidden" name="admission_date">
                    <label>Admission Date (EAT)<input type="date" data-admission-day required></label>
                    <label>Admission Time (EAT)<input type="time" data-admission-time step="1" required></label>
                    <label>Admission source<select name="admission_type" required><option value="direct">Direct Admission</option><option value="referral">Doctor Referral</option><option value="planned">Planned</option><option value="emergency">Emergency</option></select></label>
                    <label>Admission Type<select name="details[classification]"><option value="">Select type</option><option value="medical">Medical</option><option value="surgical">Surgical</option></select></label>
                    <label>Priority<select name="priority" data-referral-priority required><option value="routine">Routine</option><option value="urgent">Urgent</option><option value="emergency">Emergency</option></select></label>
                    <label class="admission-wide">Admission Referral (optional)<select name="clinical_note_id"><option value="">Direct admission — no referral</option></select></label>
                    <div class="ipd-readonly-field admission-wide"><span>Referring Doctor</span><output data-referring-doctor>Not applicable — direct admission</output></div>
                    <label class="ipd-span">Admission Reason<textarea name="admission_reason" data-referral-reason maxlength="5000" rows="2" required></textarea></label>
                    <label class="admission-wide">Referred By<input name="details[referred_by]" data-referred-by maxlength="180" placeholder="Referring person or facility"></label>
                    <label class="admission-wide">Order Of<input name="details[order_of]" maxlength="180" placeholder="Admission order reference / person"></label>
                </div>
            </section>

            <section class="ipd-card admission-section">
                <h2><span class="admission-step">2</span> Care team &amp; diagnosis</h2>
                <div class="admission-grid">
                    <label>Department<select name="department_id" required><option value="">Select department</option></select></label>
                    <label>Primary Doctor<select name="attending_doctor_id" required><option value="">Select department first</option></select></label>
                    <label>Secondary Doctor (optional)<select name="secondary_doctor_id"><option value="">None</option></select></label>
                    <label>Consulting Doctor 3 (optional)<select name="details[third_doctor_id]" data-third-doctor><option value="">None</option></select></label>
                    <p data-doctor-status role="status" class="ipd-span ipd-muted"></p>
                    <label>RMO (optional)<select name="details[rmo_doctor_id]" data-rmo><option value="">None</option></select></label>
                    <label>Supervisor (optional)<select name="details[supervisor_employee_id]" data-supervisor><option value="">None</option></select></label>
                    <label>Nurse (optional)<select name="details[nurse_employee_id]" data-nurse><option value="">None</option></select></label>
                    <label class="ipd-span">Diagnosis<select name="details[diagnosis_ids][]" data-diagnoses multiple size="4" aria-describedby="diagnosisHint"></select><small id="diagnosisHint">Select from the existing Diagnosis Master. Use Ctrl / Command to select more than one.</small></label>
                </div>
            </section>

            <section class="ipd-card admission-section">
                <div class="admission-section-heading"><h2><span class="admission-step">3</span> Room &amp; bed allocation</h2><button type="button" data-open-bed-map>View bed map</button></div>
                <div class="admission-grid">
                    <label class="admission-wide">Room<select name="room_id" required><option value="">Checking availability…</option></select></label>
                    <label class="admission-wide">Bed<select name="bed_id" required><option value="">Select room first</option></select></label>
                    <label class="admission-wide">Billing Ward / Room Rate<select name="billing_room_id" data-billing-room><option value="">Same as allocated room</option></select></label>
                    <label class="admission-wide" data-billing-override hidden>Billing rate override reason<input name="billing_override_reason" maxlength="1000"></label>
                </div>
                <div class="admission-allocation"><div><span>Allocated bed</span><strong data-selected-bed>No bed selected</strong></div><button type="button" data-refresh-availability>Refresh availability</button></div>
                <p data-availability-status role="status" class="ipd-muted"></p>
            </section>

            <details class="ipd-card admission-section admission-optional">
                <summary>Emergency contact, consent &amp; medico-legal details <span>Optional</span></summary>
                <div class="admission-grid">
                    <label>Emergency contact<select name="details[emergency_enabled]" data-toggle-section="emergency"><option value="0">No</option><option value="1">Yes</option></select></label>
                    <label>Consent Taken<select name="details[consent_taken]"><option value="">Not recorded</option><option value="1">Yes</option><option value="0">No</option></select></label>
                    <fieldset class="ipd-span admission-grid" data-dependent-section="emergency" disabled hidden>
                        <label>Contact name<input name="details[emergency_name]" maxlength="180" data-required></label>
                        <label>Phone<input name="details[emergency_phone]" type="tel" maxlength="40" data-required></label>
                        <label class="admission-wide">Address<input name="details[emergency_address]" maxlength="500"></label>
                    </fieldset>
                    <label>MLC<select name="details[mlc_enabled]" data-toggle-section="mlc"><option value="0">No</option><option value="1">Yes</option></select></label>
                    <fieldset class="ipd-span admission-grid" data-dependent-section="mlc" disabled hidden>
                        <label>MLC number<input name="details[mlc_number]" maxlength="100" data-required></label>
                        <label>MLC type<input name="details[mlc_type]" maxlength="180" data-required></label>
                    </fieldset>
                </div>
            </details>

            <section class="ipd-card admission-section">
                <h2><span class="admission-step">4</span> Billing &amp; company coverage</h2>
                <div class="admission-grid">
                    <label>Billing Category<select name="details[billing_category]" data-billing-category><option value="self_pay">Self-pay</option><option value="company">Company sponsored</option></select></label>
                    <label>Company coverage<select name="details[company_enabled]" data-toggle-section="company"><option value="0">No</option><option value="1">Yes</option></select></label>
                    <fieldset class="ipd-span admission-grid" data-dependent-section="company" disabled hidden>
                        <label class="admission-wide">Company name<input name="details[company_name]" maxlength="180" data-required></label>
                        <label class="admission-wide">Designation<input name="details[company_designation]" maxlength="180"></label>
                        <label class="admission-wide">Employee name<input name="details[company_employee_name]" maxlength="180" data-required></label>
                        <label class="admission-wide">Employee code<input name="details[company_employee_code]" maxlength="100" data-required></label>
                        <label>Patient contribution (%)<input name="details[patient_percentage]" data-patient-percentage type="number" min="0" max="100" step="0.01" value="0" data-required></label>
                        <label>Company contribution (%)<input name="details[company_percentage]" data-company-percentage type="number" min="0" max="100" step="0.01" value="100" data-required></label>
                        <p class="admission-wide ipd-muted">Coverage is recorded for billing review. Company charges are posted when services are billed.</p>
                    </fieldset>
                </div>
            </section>

            <section class="ipd-card admission-section">
                <h2><span class="admission-step">5</span> Payment details</h2>
                <p data-deposit-status role="status" class="ipd-muted"></p>
                <div class="admission-grid">
                    <label>Deposit received (USD)<input name="deposit_amount" data-deposit-amount type="number" min="0" max="9999999999.99" step="0.01" value="0.00"></label>
                    <label class="admission-wide">Receipt account<select name="receipt_account_id" data-deposit-account><option value="">Select configured receipt account</option></select></label>
                    <label>Payment reference<input name="deposit_reference" maxlength="150" placeholder="Transaction / receipt reference"></label>
                    <div class="ipd-readonly-field admission-wide"><span>Authorized By</span><output data-authorized-by>{{ auth()->user()->username }}</output></div>
                    <p class="admission-wide ipd-muted">A deposit is a patient advance. It is held against future inpatient bills.</p>
                </div>
            </section>

            <section class="ipd-card admission-section">
                <h2>Notes</h2><label><span class="admission-sr-only">Admission notes</span><textarea name="notes" maxlength="5000" rows="3" placeholder="Additional admission notes"></textarea></label>
            </section>
        </fieldset>
        <footer class="ipd-card admission-footer"><span data-save-status role="status">Loading admission form…</span><div class="ipd-actions"><a class="ipd-link" href="{{ route('patients.index') }}">Cancel</a><button type="submit" class="ipd-primary" disabled>Save Admission</button></div></footer>
    </form>

    <dialog id="admissionBedMap" class="ipd-dialog admission-bed-dialog" aria-labelledby="admissionBedMapTitle">
        <header><h2 id="admissionBedMapTitle">Select an available bed</h2><button type="button" data-bed-map-close aria-label="Close bed map">×</button></header>
        <div class="ipd-dialog-body"><div class="admission-bed-layout"><nav data-bed-categories aria-label="Room types"></nav><div><label>Find room or bed<input data-bed-search type="search" placeholder="Room, bed number or code"></label><div data-bed-rooms class="admission-bed-rooms" aria-live="polite"></div></div></div></div>
        <footer><span class="ipd-muted">Availability is checked again when you create the admission.</span><button type="button" data-bed-map-close>Close</button></footer>
    </dialog>
</section>
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/inpatient.css').'?v='.filemtime(public_path('css/inpatient.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/patient-admission.css').'?v='.filemtime(public_path('css/patient-admission.css')) }}">
@endpush
@push('scripts')
    <script src="{{ asset('js/patient-admission.js').'?v='.filemtime(public_path('js/patient-admission.js')) }}" defer></script>
@endpush
