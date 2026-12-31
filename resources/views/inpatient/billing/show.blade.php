@extends('layouts.app')
@section('title', 'IPD Billing · '.$admission->admission_number)
@push('styles')<link rel="stylesheet" href="{{ asset('css/ipd-billing.css').'?v='.filemtime(public_path('css/ipd-billing.css')) }}">@endpush
@php
    $m = fn (int $cents) => \App\Services\Inpatient\IpdBillService::money($cents);
    $plain = fn (int $cents) => \App\Models\Consultation::asMoney($cents);
    $bed = $admission->currentBedAssignment ?? $admission->lastBedAssignment;
    $s = $summary;
    $version = $bill?->version ?? 0;
    $category = ($admission->intake_details['billing_category'] ?? 'self_pay') === 'company' ? 'Company' : 'Self-pay';
    $final = (bool) $bill?->isFinal();
    $active = $admission->status === 'active' && ! $final;
    if (! $active) { $canEdit = false; $canCreate = false; }
    $status = $s['status'] ?? 'unpaid';
    $statusLabel = \App\Services\Inpatient\IpdBillService::STATUS[$status] ?? $status;
    $settled = ($s['balance'] ?? 0) === 0 && ($s['refund_due'] ?? 0) === 0 && ($s['pharmacy_due'] ?? 0) === 0;
    $receipts = $accounts['receipts'] ?? [];
@endphp
@section('content')
<div class="ib-page" id="ibPage">
    <header class="ib-head">
        <div class="ib-title"><a class="ib-back" href="{{ route('inpatient.billing.index') }}" title="Back to IPD Billing list"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M15 18l-6-6 6-6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg><span>Back to IPD Billing list</span></a><h1>IPD Billing</h1></div>
        <div class="ib-toolbar">
            @if($active && $canApprove)
                @if($notice)<button type="button" class="ib-btn" data-open="ibDischarge">Discharge Approval</button>
                @else<button type="button" class="ib-btn" disabled aria-disabled="true" title="Waiting for the Discharge Intimation from the doctor or nurse.">Discharge Approval</button>@endif
            @endif
            @if($active && $canPay && $s['balance'] > 0)<button type="button" class="ib-btn" data-open="ibPayment">Take Payment</button>@endif
            @if($active && $canPay && $s['refund_due'] > 0)<button type="button" class="ib-btn" data-open="ibRefund">Pay Refund</button>@endif
            <a class="ib-btn" href="{{ route('inpatient.billing.show', [$admission, 'print' => 'breakup']) }}" target="_blank" rel="noopener">Bill Breakup</a>
            <a class="ib-btn" href="{{ route('inpatient.billing.show', [$admission, 'print' => 'provisional']) }}" target="_blank" rel="noopener">Provisional Bill</a>
            @if($canCreate)<button type="button" class="ib-btn" data-add-service>Add Service</button>@endif
            @if($canEdit)<button type="submit" class="ib-btn" form="ibBillForm">Save</button><button type="button" class="ib-btn" id="ibDiscount" aria-pressed="false">Discount</button>@endif
            @if($canCreate)<button type="button" class="ib-btn" data-add-service="ipd_package">Package</button>@endif
        </div>
    </header>

    <section class="ib-patient" aria-label="Patient">
        <div><b>Admission No.:</b>{{ $admission->admission_number }}</div>
        <div><b>UHID:</b>{{ $admission->patient->uhid }}</div>
        <div><b>Patient Details:</b>{{ $admission->patient->full_name }} | {{ $admission->patient->age_display }} / {{ ucfirst($admission->patient->gender ?? "") }}</div>
        <div><b>Billing Categ/Ward:</b>{{ $category }} / {{ ucfirst($bed?->room?->room_type ?? '—') }}</div>
        <div><b>Ward:</b>{{ ucfirst($bed?->room?->room_type ?? '') }} Room/Room {{ $bed?->room?->room_number ?? '—' }}/{{ $bed?->bed?->bed_number ?? '—' }}</div>
        <div><b>Admission Date:</b>{{ $admission->admission_date->format('d/m/Y H:i') }}</div>
        <div><b>Doctor:</b>{{ $admission->doctor?->employee?->full_name ?? '—' }}</div>
        <div><b>Department:</b>{{ $admission->department?->name ?? '—' }}</div>
        <div><b>Status:</b>{{ $admission->status === 'discharged' ? 'Discharged'.($admission->discharged_at ? ' · '.$admission->discharged_at->timezone(config('app.timezone'))->format('d/m/Y H:i') : '') : ($notice ? 'Discharge intimation'.($notice->expected_discharge_at ? ' · '.\Carbon\CarbonImmutable::parse($notice->expected_discharge_at)->format('d/m/Y H:i') : '') : 'Admitted') }}</div>
        <div><b>Payment:</b><span class="ib-pay ib-pay-{{ $status }}">{{ $statusLabel }}</span></div>
        @if($notice || $labClearance)<div><b>Lab Clearance:</b>{{ $labClearance ? ucfirst($labClearance->status) : 'Waiting for Pathology' }}</div>@endif
        @if($notice || ($radiologyClearance ?? null))<div><b>Radiology Clearance:</b>{{ ($radiologyClearance ?? null) ? ucfirst($radiologyClearance->status) : 'Waiting for Radiology' }}</div>@endif
    </section>

    @if(session('success'))<div class="ib-alert ib-alert-ok" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="ib-alert ib-alert-error" role="alert">{{ $errors->first() }}</div>@endif
    @if($active && ! $notice)<div class="ib-alert ib-alert-warn">Discharge Approval is off: the doctor or nurse has not sent the Discharge Intimation for this patient yet.</div>@endif
    @foreach($notes as $note)<div class="ib-alert ib-alert-warn">{{ $note }}</div>@endforeach

    <div class="ib-grid">
        <section class="ib-card">
            <form id="ibBillForm" method="post" action="{{ route('inpatient.billing.save', $admission) }}">
                @csrf
                <input type="hidden" name="version" value="{{ $version }}">
                <table class="ib-bill">
                    <thead><tr><th style="width:28px"></th><th>Service Name</th><th class="num" style="width:110px">Bill Amount</th><th class="num" style="width:110px">Discount Amount</th><th class="num" style="width:110px">Net Amount</th></tr></thead>
                    <tbody>
                    @foreach($sections as $key => $section)
                        <tr class="ib-section"><td colspan="5">
                            <details>
                                <summary><span class="ib-plus" aria-hidden="true"></span><span>{{ $section['label'] }} @if(count($section['items']))<small class="ib-note">({{ count($section['items']) }})</small>@endif</span><span class="num">{{ $m($section['amount']) }}</span><span class="num">{{ $m($section['discount']) }}</span><span class="num">{{ $m($section['net']) }}</span></summary>
                                <table class="ib-items">
                                    <thead><tr><th>Date</th><th>Service</th><th class="num">Qty</th><th class="num">Rate</th><th class="num">Amount</th><th class="num">Discount</th><th class="num">Net</th><th>Status</th></tr></thead>
                                    <tbody>
                                    @forelse($section['items'] as $item)
                                        <tr>
                                            <td>{{ $item['date'] }}</td>
                                            <td>{{ $item['description'] }}</td>
                                            <td class="num">{{ $item['quantity'] }}</td>
                                            <td class="num">{{ $m($item['unit']) }}</td>
                                            <td class="num">{{ $m($item['amount']) }}</td>
                                            <td class="num">
                                                <span class="ib-disc-text">{{ $m($item['discount']) }}</span>
                                                @if($canEdit && $item['discountable'] && $item['amount'] > 0)
                                                    <input class="ib-disc" name="discounts[{{ $item['key'] }}]" value="{{ $plain($item['discount']) }}" inputmode="decimal" aria-label="Discount for {{ $item['description'] }}">
                                                @elseif($canEdit)<span class="ib-disc ib-note" style="border:0!important;background:none!important">—</span>@endif
                                            </td>
                                            <td class="num">{{ $m($item['amount'] - $item['discount']) }}</td>
                                            <td><small>{{ $item['status'] }}</small>@if($item['manual_id'] && $canEdit) <button type="submit" class="ib-remove" form="ibRemove{{ $item['manual_id'] }}">Remove</button>@endif</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="ib-none">No charges in this section.</td></tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </details>
                        </td></tr>
                    @endforeach
                    <tr class="ib-total"><td></td><td>Total</td><td class="num">$ {{ $m($s['bill']) }}</td><td class="num">$ {{ $m($s['discount']) }}</td><td class="num">$ {{ $m($s['patient']) }}</td></tr>
                    </tbody>
                </table>
                @if($canEdit)
                <div class="ib-reason">
                    <label>Discount reason<textarea name="discount_reason" rows="2" maxlength="500" placeholder="Why is this discount given?">{{ old('discount_reason', $bill?->discount_reason) }}</textarea></label>
                    <p class="ib-note">Type the discount on each line (open a section with +), write the reason, then click Save. Pharmacy medicines get their discount at Pharmacy.</p>
                </div>
                @endif
            </form>
            @foreach($sections as $section)@foreach($section['items'] as $item)@if($item['manual_id'] && $canEdit)
                <form id="ibRemove{{ $item['manual_id'] }}" method="post" action="{{ route('inpatient.billing.services.destroy', [$admission, $item['manual_id']]) }}" onsubmit="return confirm('Remove this service from the bill?')">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $version }}"></form>
            @endif @endforeach @endforeach
        </section>

        <aside class="ib-card">
            <table class="ib-summary">
                <thead><tr><th>Description</th><th>Amount</th></tr></thead>
                <tbody>
                    <tr><td>Bill Amount</td><td>{{ $m($s['bill']) }}</td></tr>
                    <tr><td>Discount Amount</td><td>{{ $m($s['discount']) }}</td></tr>
                    <tr><td>Company Payment Amount</td><td>{{ $m($s['company']) }}</td></tr>
                    <tr><td>Patient Payment Amount</td><td>{{ $m($s['patient']) }}</td></tr>
                    <tr><td>Paid at Pharmacy</td><td>{{ $m($s['pharmacy_paid']) }}</td></tr>
                    @if($s['pharmacy_due'] > 0)<tr><td>Pharmacy Balance <small class="ib-note">(pay at Pharmacy)</small></td><td>{{ $m($s['pharmacy_due']) }}</td></tr>@endif
                    <tr><td>Hospital Charges <small class="ib-note">(pay here)</small></td><td>{{ $m($s['hospital']) }}</td></tr>
                    <tr><td>Deposit Amount</td><td>{{ $m($s['deposit']) }}</td></tr>
                    <tr><td>Settlement Receipt Amount</td><td>{{ $m($s['settlement']) }}</td></tr>
                    <tr><td>Settlement Refund Amount</td><td>{{ $m($s['refund']) }}</td></tr>
                    @if($s['refund_due'] > 0)
                        <tr class="ib-due"><td>Refund Due to Patient</td><td>$ {{ $m($s['refund_due']) }}</td></tr>
                    @else
                        <tr class="ib-due"><td>Balance Due</td><td>$ {{ $m($s['balance']) }}</td></tr>
                    @endif
                    <tr><td>Payment Status</td><td><span class="ib-pay ib-pay-{{ $status }}">{{ $statusLabel }}</span></td></tr>
                </tbody>
            </table>
            @if($admission->deposit_journal_id || $payments->isNotEmpty())
            <table class="ib-payments" aria-label="Payments">
                <thead><tr><th>Date</th><th>Money</th><th>Account</th><th class="num">Amount</th><th>Journal</th></tr></thead>
                <tbody>
                @if($admission->deposit_journal_id)
                    <tr><td>{{ $admission->admission_date->format('d/m/Y') }}</td><td>Deposit</td><td>{{ $admission->deposit_snapshot['receipt_account'] ?? '—' }}</td><td class="num">{{ number_format((float) $admission->deposit_amount, 2) }}</td><td>{{ $admission->deposit_snapshot['journal_number'] ?? '—' }}</td></tr>
                @endif
                @foreach($payments as $p)
                    <tr><td>{{ $p->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td><td>{{ $p->kind === 'refund' ? 'Refund paid' : 'Payment' }}@if($p->reference)<br><small class="ib-note">{{ $p->reference }}</small>@endif</td>
                        <td>{{ $p->account?->display_name }}</td><td class="num">{{ $p->kind === 'refund' ? '−' : '' }}{{ number_format((float) $p->amount, 2) }}</td><td>{{ $p->journal?->journal_number ?? '—' }}<br><small class="ib-note">{{ $p->creator?->username }}</small></td></tr>
                @endforeach
                </tbody>
            </table>
            @endif
            <p class="ib-note">Amounts as of {{ $as_of->format('d M Y H:i') }}. Bed charges grow while the patient stays.
                @if($bill?->updated_at) Last saved {{ $bill->updated_at->timezone(config('app.timezone'))->format('d M Y H:i') }} by {{ $bill->editor?->username }}.@endif
                @if($bill?->discount_reason) Discount reason: {{ $bill->discount_reason }}.@endif
                @if($final) Bill final: discharge approved {{ $bill->finalized_at?->timezone(config('app.timezone'))->format('d M Y H:i') }} by {{ $bill->finalizer?->username }}@if($bill->finalJournal), journal {{ $bill->finalJournal->journal_number }}@endif.@endif</p>
            <details class="ib-accounts">
                <summary>Accounting accounts</summary>
                <ul>
                    <li>Money received: {{ collect($receipts)->pluck('label')->join(', ') ?: '—' }}</li>
                    <li>Deposits and payments are held in: {!! $accounts['advances'] ? e($accounts['advances']) : '<span class="ib-missing">not set</span>' !!}</li>
                    @foreach($accounts['revenue'] as $row)
                        <li>{{ $row['label'] }}: {!! $row['account'] ? e($row['account']) : '<span class="ib-missing">not set ('.e(ucfirst($row['group'])).')</span>' !!}</li>
                    @endforeach
                    <li>Discounts: {!! $accounts['discount'] ? e($accounts['discount']) : '<span class="ib-missing">not set</span>' !!}</li>
                    <li>Pharmacy medicines: posted by Pharmacy when sold.</li>
                </ul>
                <p class="ib-note">Change them in Accounting → Accounting Settings.</p>
            </details>
        </aside>
    </div>

    @if($active && $canPay)
    @foreach(['payment' => ['ibPayment', 'Take Payment', $s['balance'], 'Balance due', 'Receive Payment'], 'refund' => ['ibRefund', 'Pay Refund', $s['refund_due'], 'Refund due', 'Pay Refund']] as $kind => [$id, $title, $due, $dueLabel, $submit])
        @continue($due <= 0)
        <dialog class="ib-dialog" id="{{ $id }}" aria-labelledby="{{ $id }}Title">
            <header><h2 id="{{ $id }}Title">{{ $title }}</h2><button type="button" data-close aria-label="Close">×</button></header>
            <form method="post" action="{{ route('inpatient.billing.payments.store', $admission) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="kind" value="{{ $kind }}">
                <div class="ib-dialog-sum"><span>Patient</span><b>{{ $admission->patient->full_name }}</b><span>{{ $dueLabel }}</span><b>$ {{ $m($due) }}</b></div>
                @if(! $receipts)<p class="ib-dialog-warn">No receipt account is set. Add Cash, Bank or EVC in Accounting Settings → Receipts.</p>@endif
                <label>Amount (USD)<input name="amount" inputmode="decimal" value="{{ $plain($due) }}" required></label>
                <label>{{ $kind === 'refund' ? 'Paid from' : 'Received in' }}<select name="receipt_account_id" required>
                    @foreach($receipts as $r)<option value="{{ $r['id'] }}" @selected($r['default'])>{{ $r['label'] }}</option>@endforeach
                </select></label>
                <label>Reference <small class="ib-note">(receipt no., EVC transaction, optional)</small><input name="reference" maxlength="150"></label>
                <p class="ib-note" style="margin:0">Posted to accounting at once ({{ $kind === 'refund' ? 'Dr Patient Advances / Cr the account above' : 'Dr the account above / Cr Patient Advances' }}).</p>
                <footer><button type="button" class="ib-btn ib-btn-light" data-close>Cancel</button><button type="submit" class="ib-btn">{{ $submit }}</button></footer>
            </form>
        </dialog>
    @endforeach
    @endif

    @if($active && $canApprove && $notice)
    <dialog class="ib-dialog" id="ibDischarge" aria-labelledby="ibDischargeTitle">
        <header><h2 id="ibDischargeTitle">Discharge Approval</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form method="post" action="{{ route('inpatient.billing.discharge', $admission) }}" onsubmit="return confirm('Approve the discharge? The bill becomes final and cannot be changed.')">
            @csrf
            <input type="hidden" name="version" value="{{ $version }}">
            <div class="ib-dialog-sum">
                <span>Hospital charges</span><b>$ {{ $m($s['hospital']) }}</b>
                <span>Deposit and payments</span><b>$ {{ $m($s['advances']) }}</b>
                <span>Balance due</span><b>$ {{ $m($s['balance']) }}</b>
                @if($s['refund_due'] > 0)<span>Refund due</span><b>$ {{ $m($s['refund_due']) }}</b>@endif
                @if($s['pharmacy_due'] > 0)<span>Pharmacy balance</span><b>$ {{ $m($s['pharmacy_due']) }}</b>@endif
            </div>
            @if($s['balance'] > 0)<p class="ib-dialog-warn">The bill is not paid. Take the payment of $ {{ $m($s['balance']) }} first.</p>@endif
            @if($s['refund_due'] > 0)<p class="ib-dialog-warn">Pay the refund of $ {{ $m($s['refund_due']) }} first.</p>@endif
            @if($s['pharmacy_due'] > 0)<p class="ib-dialog-warn">Pharmacy balance of $ {{ $m($s['pharmacy_due']) }} must be paid at Pharmacy first.</p>@endif
            <p class="ib-note" style="margin:0">Approving: posts the charges to accounting (revenue, discount, deposit used), makes this bill final, frees the bed and marks the patient Discharged.
                Bed charges are counted up to the approval time.</p>
            <footer><button type="button" class="ib-btn ib-btn-light" data-close>Cancel</button><button type="submit" class="ib-btn" @disabled(! $settled)>Approve Discharge</button></footer>
        </form>
    </dialog>
    @endif

    @if($canCreate)
    <dialog class="ib-dialog" id="ibAddService" aria-labelledby="ibAddTitle">
        <header><h2 id="ibAddTitle">Add Service</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form method="post" action="{{ route('inpatient.billing.services.store', $admission) }}">
            @csrf
            <input type="hidden" name="version" value="{{ $version }}">
            <label>Section<select name="category" id="ibAddCategory" required>
                @foreach(array_unique(array_merge(\App\Services\Inpatient\IpdBillService::MASTER_CATEGORIES, \App\Services\Inpatient\IpdBillService::FREE_CATEGORIES)) as $cat)
                    <option value="{{ $cat }}">{{ \App\Services\Inpatient\IpdBillService::CATEGORIES[$cat] }}</option>
                @endforeach
            </select></label>
            <label id="ibAddServiceWrap">Service<select name="service_id" id="ibAddServiceId"></select></label>
            <div id="ibAddFree" style="display:flex;flex-direction:column;gap:12px">
                <label>Description<input name="description" maxlength="200" placeholder="e.g. Nursing care per day"></label>
                <label>Price (USD)<input name="unit_price" inputmode="decimal" placeholder="0.00"></label>
            </div>
            <label>Quantity<input type="number" name="quantity" value="1" min="1" max="999" required></label>
            <footer><button type="button" class="ib-btn ib-btn-light" data-close>Cancel</button><button type="submit" class="ib-btn">Add to Bill</button></footer>
        </form>
    </dialog>
    @endif
</div>
@endsection
@push('scripts')
<script>
(() => {
    const page = document.getElementById('ibPage');
    const discount = document.getElementById('ibDiscount');
    const setDiscount = (on) => { page.classList.toggle('is-discount', on); discount?.classList.toggle('ib-btn-on', on); discount?.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (on) page.querySelectorAll('.ib-section details').forEach((d) => { if (d.querySelector('.ib-disc[name]')) d.open = true; }); };
    discount?.addEventListener('click', () => setDiscount(!page.classList.contains('is-discount')));
    @if($errors->any() && old('discount_reason') !== null) setDiscount(true); @endif

    document.querySelectorAll('[data-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.open)?.showModal()));
    document.querySelectorAll('.ib-dialog [data-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
    const dialog = document.getElementById('ibAddService');
    if (!dialog) return;
    const masters = @json($masters);
    const free = @json(\App\Services\Inpatient\IpdBillService::FREE_CATEGORIES);
    const category = document.getElementById('ibAddCategory'), service = document.getElementById('ibAddServiceId');
    const sync = () => {
        const list = masters[category.value] || [];
        service.replaceChildren();
        if (free.includes(category.value)) service.append(new Option(list.length ? '— Type the service below, or choose —' : '— Type the service below —', ''));
        list.forEach((s) => service.append(new Option(s.text + ' · $' + s.price, s.id)));
        document.getElementById('ibAddServiceWrap').style.display = list.length ? '' : 'none';
        const typed = free.includes(category.value) && !service.value;
        document.getElementById('ibAddFree').style.display = typed ? 'flex' : 'none';
        if (!list.length && !free.includes(category.value)) service.append(new Option('No active service with a price in this section', ''));
    };
    category.addEventListener('change', sync);
    service.addEventListener('change', () => { document.getElementById('ibAddFree').style.display = free.includes(category.value) && !service.value ? 'flex' : 'none'; });
    document.querySelectorAll('[data-add-service]').forEach((b) => b.addEventListener('click', () => {
        if (b.dataset.addService) category.value = b.dataset.addService;
        sync(); dialog.showModal();
    }));
})();
</script>
@endpush
