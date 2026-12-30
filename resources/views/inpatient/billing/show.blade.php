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
@endphp
@section('content')
<div class="ib-page" id="ibPage">
    <header class="ib-head">
        <div><h1>IPD Billing</h1><small><a class="ib-link" href="{{ route('inpatient.billing.index') }}">← Back to IPD Billing list</a></small></div>
        <div class="ib-toolbar">
            <button type="button" class="ib-btn" disabled title="Final payment and discharge approval come in the next step.">Discharge Approval <span class="ib-note" style="color:#fff">(next step)</span></button>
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
        <div><b>Status:</b>{{ $admission->status === 'discharged' ? 'Discharged' : ($notice ? 'Discharge intimation'.($notice->expected_discharge_at ? ' · '.\Carbon\CarbonImmutable::parse($notice->expected_discharge_at)->format('d/m/Y H:i') : '') : 'Admitted') }}</div>
    </section>

    @if(session('success'))<div class="ib-alert ib-alert-ok" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="ib-alert ib-alert-error" role="alert">{{ $errors->first() }}</div>@endif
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
                    <tr><td>Deposit Amount</td><td>{{ $m($s['deposit']) }}</td></tr>
                    <tr><td>Paid at Pharmacy</td><td>{{ $m($s['pharmacy_paid']) }}</td></tr>
                    <tr><td>Settlement Receipt Amount</td><td>{{ $m($s['settlement']) }}</td></tr>
                    <tr><td>Settlement Refund Amount</td><td>{{ $m($s['refund']) }}</td></tr>
                    @if($s['refund_due'] > 0)
                        <tr class="ib-due"><td>Refund Due to Patient</td><td>$ {{ $m($s['refund_due']) }}</td></tr>
                    @else
                        <tr class="ib-due"><td>Net Billable Amount</td><td>$ {{ $m($s['balance']) }}</td></tr>
                    @endif
                </tbody>
            </table>
            <p class="ib-note">Amounts as of {{ $as_of->format('d M Y H:i') }}. Bed charges grow while the patient stays.
                @if($bill?->updated_at) Last saved {{ $bill->updated_at->timezone(config('app.timezone'))->format('d M Y H:i') }} by {{ $bill->editor?->username }}.@endif
                @if($bill?->discount_reason) Discount reason: {{ $bill->discount_reason }}.@endif</p>
        </aside>
    </div>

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
    dialog.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
})();
</script>
@endpush
