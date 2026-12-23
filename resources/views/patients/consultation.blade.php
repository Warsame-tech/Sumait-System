@extends('layouts.app')

@section('title', 'Patient Consultation')

@section('content')
<div class="w-full min-w-0 space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Patient Consultation</h1><p class="mt-1 text-sm text-slate-500">Choose a department and doctor, review the visit policy, then register and post the transaction.</p></div>
        <a href="{{ route('patients.index') }}" class="rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-[color:var(--theme-primary-ink)]">Back to Patients</a>
    </div>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-center gap-5">
            @if($patient['photo_url'])<img src="{{ $patient['photo_url'] }}" alt="Patient photograph" class="h-16 w-16 rounded-xl object-cover">@endif
            <div><p class="text-xs font-semibold uppercase tracking-wide text-[color:var(--theme-secondary-ink)]">{{ $patient['uhid'] }}</p><h2 class="mt-1 text-lg font-bold text-[color:var(--theme-primary-ink)]">{{ $patient['full_name'] }}</h2></div>
            <div class="text-sm text-slate-500">{{ $patient['age'] }} · {{ ucfirst($patient['gender']) }}<br>{{ $patient['mobile_number'] }}</div>
        </div>
    </section>
    <form id="consultationForm" class="space-y-5" novalidate>
        <div id="consultationError" class="hidden rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700" role="alert"></div>
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 class="mb-4 text-base font-bold text-[color:var(--theme-primary-ink)]">Consultation Department & Doctor</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="consultation-field"><label for="consultationDepartment">Department</label><select id="consultationDepartment" class="consultation-input"><option value="">All consultation departments</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select></div>
                <div class="consultation-field"><label for="consultationDoctor">Doctor <span class="text-red-600">*</span></label><select id="consultationDoctor" class="consultation-input" required><option value="">Select doctor</option>@foreach($doctors as $doctor)<option value="{{ $doctor['id'] }}">{{ $doctor['text'] }}</option>@endforeach</select><p id="doctorCount" class="mt-2 text-xs text-slate-500" role="status"></p></div>
            </div>
            <p id="doctorAssignment" class="mt-4 hidden rounded-lg bg-emerald-50 p-3 text-sm text-[color:var(--theme-secondary-ink)]"></p>
        </section>
        <div id="consultationDetails" class="hidden space-y-5">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="mb-4 text-base font-bold text-[color:var(--theme-primary-ink)]">Visit & Follow-Up Policy</h2>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="consultation-field"><label for="consultationDate">Consultation date and time</label><input id="consultationDate" type="datetime-local" value="{{ $today }}" required class="consultation-input"></div>
                    <div class="consultation-field"><label for="consultationVisitType">Visit type</label><select id="consultationVisitType" class="consultation-input"><option value="first_visit">First Visit</option><option value="follow_up">Follow-Up</option></select></div>
                </div>
                <p id="policySummary" class="mt-4 text-sm leading-6 text-slate-600" role="status"></p>
                <p id="followUpEligibility" class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-600" role="status"></p>
                <p id="previousVisit" class="mt-2 text-xs text-slate-500"></p>
            </section>
            <div class="grid items-start gap-5 xl:grid-cols-2">
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="mb-4 text-base font-bold text-[color:var(--theme-primary-ink)]">Consultation Charges · USD</h2>
                    <div class="space-y-4">
                        <div class="flex justify-between text-sm text-slate-600"><span>Doctor first visit fee</span><strong id="doctorFee">—</strong></div>
                        <div class="flex justify-between text-sm text-slate-600"><span>Visit charge</span><strong id="visitCharge">—</strong></div>
                        <div class="consultation-field"><label for="consultationDiscount">Approved discount (USD)</label><input id="consultationDiscount" type="number" min="0" max="9999999999.99" step="0.01" value="0.00" class="consultation-input" @disabled(!$canApprove)><p class="mt-2 text-xs text-slate-500">Discounts must be less than the consultation fee and require an authorized approval and reason. Eligible follow-ups are free.</p></div>
                        <div id="discountApproval" class="hidden space-y-3 rounded-lg border border-slate-200 p-3">
                            <div class="consultation-field"><label for="discountReason">Discount reason *</label><textarea id="discountReason" maxlength="500" rows="2" class="consultation-input" @disabled(!$canApprove)></textarea></div>
                            <label class="flex items-start gap-2 text-sm text-slate-600"><input id="approveDiscount" type="checkbox" class="mt-1 accent-[var(--theme-secondary)]" @disabled(!$canApprove)> I approve this discount as {{ auth()->user()->name }}. My approval and reason will be recorded.</label>
                        </div>
                        <div class="flex justify-between border-t border-slate-200 pt-4 text-lg font-bold text-[color:var(--theme-primary-ink)]"><span>Final amount</span><span id="finalCharge">—</span></div>
                    </div>
                </section>
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="mb-4 text-base font-bold text-[color:var(--theme-primary-ink)]">Payment & Accounting</h2>
                    <div id="paymentFields" class="space-y-4">
                        <p class="text-xs text-slate-500">Collection: Consultation. Enter zero for unpaid, part of the charge for partial payment, or the full charge for paid.</p>
                        <div id="receiptFields" class="space-y-4">
                            <div class="consultation-field"><label for="receiptAccount">Payment option</label><select id="receiptAccount" class="consultation-input">@unless($receiptAccounts->contains('is_default', true))<option value="">Select payment option</option>@endunless @foreach($receiptAccounts as $mapping)<option value="{{ $mapping->account_id }}" @selected($mapping->is_default)>{{ $mapping->account->display_name }}</option>@endforeach</select>@if($receiptAccounts->isEmpty())<p class="mt-2 text-xs text-amber-700">Assign an active receipt account to the Consultation service area in Accounting Settings.</p>@endif</div>
                            <div class="consultation-field"><label for="paidAmount">Amount received (USD)</label><input id="paidAmount" type="number" min="0" max="9999999999.99" step="0.01" value="0.00" class="consultation-input"></div>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-between border-t border-slate-200 pt-4 text-sm text-slate-600"><span>Remaining balance</span><strong id="remainingAmount">—</strong></div>
                    <div class="mt-3 flex justify-between text-sm text-slate-600"><span>Payment status</span><strong id="paymentStatus" role="status">—</strong></div>
                    <p id="paymentMessage" class="mt-4 rounded-lg bg-slate-50 p-3 text-sm leading-6 text-slate-600" role="status"></p>
                    @unless($canPost)<p class="mt-3 text-xs text-amber-700">Charged consultations require accounting journal posting permission.</p>@endunless
                </section>
            </div>
            <p id="saveBlocker" class="hidden rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800" role="alert"></p>
            <div class="flex flex-wrap justify-end gap-3 rounded-xl border border-slate-200 bg-white p-4">
                <button id="resetConsultation" type="button" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-600">Reset</button>
                <button id="saveConsultation" type="submit" disabled class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Save</button>
            </div>
        </div>
    </form>
</div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>
.consultation-field label{display:block;margin-bottom:6px;color:var(--theme-primary-ink);font-size:12px;font-weight:600}
.consultation-input{width:100%;min-width:0;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:9px 11px;color:var(--theme-primary-ink);font-size:13px}
.consultation-input:focus{outline:none;border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent)}
.consultation-input:disabled{background:#f8fafc}
.select2-container{width:100%!important}.select2-selection--single{height:42px!important;border:1px solid var(--theme-border)!important;border-radius:8px!important}.select2-selection__rendered{line-height:40px!important;font-size:13px}.select2-selection__arrow{height:40px!important}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    const doctors = @json($doctors), patient = @json($patient), canApprove = @json($canApprove);
    const urls = {quote:@json(route('consultations.quote')), store:@json(route('consultations.store'))};
    const csrf = @json(csrf_token()), byId = id => document.getElementById(id), form = byId('consultationForm');
    let version = 0, request = null, timer = null, quote = null, saving = false;
    const cents = value => { const parts = String(value).split('.'); return Number(parts[0] || 0) * 100 + Number((parts[1] || '').padEnd(2,'0').slice(0,2)); };
    const amount = value => (value / 100).toFixed(2);
    const money = value => '$' + value;
    const doctor = () => doctors.find(item => String(item.id) === byId('consultationDoctor').value);
    $('#consultationDoctor').select2({placeholder:'Select doctor', allowClear:true});
    function error(message) { byId('consultationError').textContent = message; byId('consultationError').classList.remove('hidden'); }
    function message(xhr) {
        if ([401,419].includes(xhr.status)) return 'Your session expired. Please sign in again.';
        if (xhr.status >= 500) return 'Unable to process this consultation. Please try again.';
        return [...Object.values(xhr.responseJSON?.errors || {}).flat(), xhr.responseJSON?.message || 'Unable to process this consultation.'].join(' ');
    }
    function updatePayment(resetAmount = false) {
        const selected = doctor(), followUp = byId('consultationVisitType').value === 'follow_up';
        const net = followUp ? 0 : Math.max(0, cents(selected?.consultation_fee || '0') - cents(byId('consultationDiscount').value));
        byId('consultationDiscount').disabled = !canApprove || followUp || cents(selected?.consultation_fee || '0') === 0;
        byId('consultationDiscount').max = amount(Math.max(0, cents(selected?.consultation_fee || '0') - 1));
        const hasDiscount = !followUp && cents(byId('consultationDiscount').value) > 0;
        byId('discountApproval').classList.toggle('hidden', !hasDiscount);
        byId('approveDiscount').disabled = !canApprove || !hasDiscount;
        byId('discountReason').disabled = !canApprove || !hasDiscount;
        if (!hasDiscount) { byId('approveDiscount').checked = false; byId('discountReason').value = ''; }
        if (followUp) byId('consultationDiscount').value = '0.00';
        if (resetAmount || net === 0) byId('paidAmount').value = amount(net);
        byId('paymentFields').classList.toggle('hidden', net === 0);
    }
    function payload() {
        return {patient_id:patient.id, department_id:byId('consultationDepartment').value, doctor_id:byId('consultationDoctor').value,
            consultation_date:byId('consultationDate').value, visit_type:byId('consultationVisitType').value,
            discount_amount:byId('consultationDiscount').value || '0.00', approve_discount:byId('approveDiscount').checked ? '1' : '0', discount_reason:byId('discountReason').value, payment_mode:cents(byId('paidAmount').value || '0') === 0 ? 'due' : 'receipt',
            receipt_account_id:cents(byId('paidAmount').value || '0') === 0 ? '' : byId('receiptAccount').value, paid_amount:byId('paidAmount').value || '0.00'};
    }
    function invalidate() {
        ++version; clearTimeout(timer); if (request) request.abort(); quote = null;
        byId('saveConsultation').disabled = true;
        byId('saveBlocker').classList.add('hidden');
        byId('consultationError').classList.add('hidden');
        ['doctorFee','visitCharge','finalCharge','remainingAmount','paymentStatus'].forEach(id => byId(id).textContent = '—');
        ['policySummary','followUpEligibility','previousVisit','paymentMessage'].forEach(id => byId(id).textContent = '');
    }
    function requestQuote(autoVisit = false) {
        invalidate(); const current = version;
        if (!doctor() || saving) return;
        byId('followUpEligibility').textContent = 'Checking visit policy and accounting settings…';
        timer = setTimeout(() => {
            request = $.ajax({url:urls.quote, method:'POST', data:payload(), headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'}})
                .done(response => {
                    if (current !== version) return;
                    quote = response.data;
                    if (autoVisit === true) {
                        const visitType = quote.follow_up.eligible ? 'follow_up' : 'first_visit';
                        if (byId('consultationVisitType').value !== visitType) {
                            byId('consultationVisitType').value = visitType;
                            byId('consultationDiscount').value = '0.00';
                            updatePayment(true);
                            requestQuote();
                            return;
                        }
                    }
                    byId('doctorFee').textContent = money(quote.standard_fee);
                    byId('visitCharge').textContent = money(quote.consultation_fee);
                    byId('finalCharge').textContent = money(quote.final_charge);
                    byId('remainingAmount').textContent = quote.payment ? money(quote.payment.remaining_amount) : '—';
                    byId('paymentStatus').textContent = !quote.payment ? '—' : cents(quote.final_charge) === 0 ? 'No charge' : cents(quote.payment.paid_amount) === 0 ? 'Unpaid' : cents(quote.payment.remaining_amount) > 0 ? 'Partial' : 'Paid';
                    const p = quote.policy;
                    byId('policySummary').textContent = p.name + ' · First visit: ' + money(quote.standard_fee) + '. Eligible follow-ups: free within ' + p.follow_up_days + ' days of the completed first visit.'
                        + (p.same_doctor_required ? ' Same doctor required.' : '') + (p.same_department_required ? ' Same department required.' : '')
                        + (p.allow_expired_follow_up ? ' Expired follow-ups are subject to the configured exception rules.' : ' Expired follow-ups require a new first visit.');
                    byId('followUpEligibility').textContent = quote.follow_up.message;
                    byId('previousVisit').textContent = quote.follow_up.previous_visit_date ? 'Previous completed first visit: ' + quote.follow_up.previous_visit_date : '';
                    byId('paymentMessage').textContent = quote.payment_message;
                    byId('saveConsultation').disabled = saving || !quote.can_register;
                    byId('saveConsultation').textContent = 'Save';
                    byId('saveBlocker').textContent = quote.can_register ? '' : (quote.payment === null ? quote.payment_message : quote.follow_up.message);
                    byId('saveBlocker').classList.toggle('hidden', quote.can_register);
                }).fail(xhr => { if (xhr.statusText !== 'abort' && current === version) { byId('followUpEligibility').textContent = ''; error(message(xhr)); byId('saveBlocker').textContent = message(xhr); byId('saveBlocker').classList.remove('hidden'); } });
        }, 200);
    }
    function selectionChanged() {
        const selected = doctor();
        byId('consultationDetails').classList.toggle('hidden', !selected);
        byId('doctorAssignment').classList.toggle('hidden', !selected);
        byId('doctorAssignment').textContent = selected ? selected.full_name + ' · Employee ' + selected.employee_no + ' · ' + selected.department_name : '';
        byId('consultationVisitType').value = 'first_visit'; byId('consultationDiscount').value = '0.00';
        updatePayment(true); requestQuote(true);
    }
    function filterDoctors() {
        const department = byId('consultationDepartment').value;
        const available = doctors.filter(item => !department || String(item.department_id) === department);
        const select = byId('consultationDoctor'); select.replaceChildren(new Option('Select doctor',''));
        available.forEach(item => select.add(new Option(item.text, item.id)));
        $('#consultationDoctor').val('').trigger('change');
        byId('doctorCount').textContent = available.length ? available.length + ' eligible doctor(s)' : 'No eligible doctors in this department.';
    }
    byId('consultationDepartment').addEventListener('change', filterDoctors);
    $('#consultationDoctor').on('change', selectionChanged);
    ['consultationDate','consultationVisitType','receiptAccount'].forEach(id => byId(id).addEventListener('change', () => { if (id === 'consultationVisitType') byId('approveDiscount').checked = false; updatePayment(id === 'consultationVisitType'); requestQuote(id === 'consultationDate'); }));
    byId('consultationDiscount').addEventListener('input', () => { byId('approveDiscount').checked = false; updatePayment(true); requestQuote(); });
    byId('approveDiscount').addEventListener('change', requestQuote);
    byId('discountReason').addEventListener('input', () => { byId('approveDiscount').checked = false; requestQuote(); });
    byId('paidAmount').addEventListener('input', requestQuote);
    byId('resetConsultation').addEventListener('click', () => { form.reset(); filterDoctors(); });
    form.addEventListener('submit', event => {
        event.preventDefault(); if (saving || !quote?.can_register) return;
        const data = payload(); saving = true; ++version; clearTimeout(timer); if (request) request.abort();
        form.querySelectorAll('input,textarea,select,button').forEach(node => node.disabled = true);
        byId('saveConsultation').textContent = 'Saving…';
        $.ajax({url:urls.store, method:'POST', data, headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'}})
            .done(async response => {
                const entries = response.journals.map(entry => entry.journal_number).join(', ');
                const text = response.consultation_no + (entries ? ' · Posted journals: ' + entries : ' · No payment required.');
                if (window.Swal) await Swal.fire({icon:'success', title:'Consultation registered', text, confirmButtonColor:'var(--theme-primary)'});
                else window.alert(text);
                window.location.assign(response.redirect);
            }).fail(xhr => {
                saving = false;
                form.querySelectorAll('input,textarea,select,button').forEach(node => node.disabled = false);
                updatePayment();
                byId('saveConsultation').textContent = 'Save';
                // A new server quote is required before retrying a failed financial operation.
                requestQuote(); error(message(xhr));
            });
    });
    filterDoctors();
});
</script>
@endsection
