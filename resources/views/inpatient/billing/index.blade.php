@extends('layouts.app')
@section('title', 'IPD Billing')
@push('styles')<link rel="stylesheet" href="{{ asset('css/ipd-billing.css').'?v='.filemtime(public_path('css/ipd-billing.css')) }}">@endpush
@section('content')
<div class="ib-page">
    <header class="ib-head"><div><h1>IPD Billing</h1><small>Admitted patients. Make Bill opens the patient's bill; Modify Bill opens a bill already saved.</small></div></header>
    <form class="ib-filter" method="get">
        <label>Admission No.<input name="admission_number" value="{{ request('admission_number') }}" placeholder="Admission No." maxlength="50"></label>
        <label>Patient UHID<input name="uhid" value="{{ request('uhid') }}" placeholder="Patient UHID" maxlength="50"></label>
        <label>Patient Name<input name="name" value="{{ request('name') }}" placeholder="Patient name" maxlength="100"></label>
        <label>Mobile No.<input name="mobile" value="{{ request('mobile') }}" placeholder="Mobile No." maxlength="30"></label>
        <label>Date (From)<input type="date" name="from" value="{{ request('from') }}"></label>
        <label>Date (To)<input type="date" name="to" value="{{ request('to') }}"></label>
        <label>Admission Ward<select name="room_id"><option value="">Select ward</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(request('room_id') == $room->id)>{{ ucfirst($room->room_type) }} · Room {{ $room->room_number }}</option>@endforeach</select></label>
        <input type="hidden" name="state" value="{{ $state }}">
        <div class="ib-filter-actions"><button class="ib-btn" type="submit">Search</button><a class="ib-btn ib-btn-light" href="{{ route('inpatient.billing.index') }}">Reset</a></div>
    </form>
    @if($errors->any())<div class="ib-alert ib-alert-error">{{ $errors->first() }}</div>@endif
    <section class="ib-card">
        <nav class="ib-states" aria-label="Admission status">@foreach($states as $key => $label)<a class="ib-state {{ $state === $key ? 'is-on' : '' }}" data-state="{{ $key }}" href="{{ request()->fullUrlWithQuery(['state' => $key, 'page' => null]) }}">{{ $label }}</a>@endforeach</nav>
        <div class="ib-scroll"><table class="ib-table">
            <thead><tr><th>Sr. No.</th><th>Admission No.</th><th>Patient UHID</th><th>Patient Name</th><th>Phone No.</th><th>Age/Sex</th><th>Admission Time</th><th>Ward/Room</th><th>Payment</th><th>Action</th></tr></thead>
            <tbody>
            @forelse($admissions as $a)
                @php($bed = $a->currentBedAssignment ?? $a->lastBedAssignment)
                @php($rowState = $a->status === 'discharged' ? 'discharged' : ($notice->contains($a->id) ? 'notice' : 'admitted'))
                <tr data-state="{{ $rowState }}">
                    <td>{{ $admissions->firstItem() + $loop->index }}</td>
                    <td>{{ $a->admission_number }}</td>
                    <td>{{ $a->patient?->uhid }}</td>
                    <td>{{ $a->patient?->full_name }}</td>
                    <td>{{ $a->patient?->mobile_number ?: '—' }}</td>
                    <td>{{ $a->patient?->age_display }} / {{ strtoupper(substr($a->patient?->gender ?? '', 0, 1)) }}</td>
                    <td>{{ $a->admission_date?->format('d/m/Y h:i A') }}</td>
                    <td>{{ $bed ? ucfirst($bed->room?->room_type).' Room/Room '.$bed->room?->room_number.' · Bed '.$bed->bed?->bed_number : '—' }}</td>
                    @php($p = $paid[$a->id] ?? null)
                    <td>@if($p)<span class="ib-pay ib-pay-{{ $p['status'] }}">{{ \App\Services\Inpatient\IpdBillService::STATUS[$p['status']] }}</span>
                        <small class="ib-pay-due">@if($p['refund_due'] > 0)Refund $ {{ \App\Services\Inpatient\IpdBillService::money($p['refund_due']) }}@elseif($p['balance'] > 0)Due $ {{ \App\Services\Inpatient\IpdBillService::money($p['balance']) }}@endif</small>@endif</td>
                    <td><a class="ib-btn" href="{{ route('inpatient.billing.show', $a) }}">{{ $a->status === 'discharged' ? 'View Bill' : ($a->has_bill ? 'Modify Bill' : 'Make Bill') }}</a></td>
                </tr>
            @empty
                <tr><td colspan="10" class="ib-empty">No admissions match these filters.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <div class="ipd-pagination">{{ $admissions->links() }}</div>
    </section>
</div>
@endsection
