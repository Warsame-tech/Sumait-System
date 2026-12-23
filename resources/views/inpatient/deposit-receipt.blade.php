@extends('layouts.app')
@section('title', 'Admission Deposit Receipt')
@push('styles')<link rel="stylesheet" href="{{ asset('css/inpatient.css') }}">@endpush
@section('content')
<article class="ipd-print">
    <div class="ipd-controls ipd-actions"><button type="button" onclick="window.print()">Print / Save PDF</button></div>
    <header><img src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital"><h1>Admission Deposit Receipt</h1><p>{{ $admission->depositJournal->journal_number }} · USD</p></header>
    <dl class="ipd-details">
        <div><dt>Admission</dt><dd>{{ $admission->admission_number }}</dd></div><div><dt>Patient</dt><dd>{{ $patient->full_name }}</dd></div><div><dt>UHID</dt><dd>{{ $patient->uhid }}</dd></div>
        <div><dt>Admission Date / Time (EAT)</dt><dd>{{ $admission->admission_date->format('d M Y H:i:s') }}</dd></div><div><dt>Received At (EAT)</dt><dd>{{ \Carbon\CarbonImmutable::parse($admission->deposit_snapshot['collected_at'])->timezone(config('app.timezone'))->format('d M Y H:i:s') }}</dd></div>
        <div><dt>Receipt Account</dt><dd>{{ $admission->deposit_snapshot['receipt_account'] }}</dd></div><div><dt>Payment Reference</dt><dd>{{ $admission->deposit_snapshot['reference'] ?: '—' }}</dd></div><div><dt>Received By</dt><dd>{{ $admission->deposit_snapshot['collected_by_name'] }}</dd></div>
    </dl><p style="margin:30px 0;font-size:24px;font-weight:bold">Amount Received: USD {{ $admission->deposit_amount }}</p>
    <p>Patient advance held against future inpatient bills.</p><p style="margin-top:30px">Received by: __________________ &nbsp; Patient / Representative: __________________</p>
</article>
@endsection
