@php
    $m = fn (int $cents) => \App\Services\Inpatient\IpdBillService::money($cents);
    $bed = $admission->currentBedAssignment ?? $admission->lastBedAssignment;
    $s = $summary;
    $title = $print === 'breakup' ? 'IPD Bill Breakup' : 'IPD Provisional Bill';
    $theme = app(\App\Services\ThemeService::class);
@endphp
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $title }} · {{ $admission->admission_number }}</title>
<style>
body{font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#111;margin:20px}
header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #333;padding-bottom:8px;margin-bottom:10px}header img{height:56px}header h1{font-size:18px;margin:0}header p{margin:2px 0}
h2{font-size:15px;text-align:center;margin:8px 0}
.info{display:grid;grid-template-columns:repeat(3,1fr);gap:3px 16px;margin-bottom:10px}.info b{margin-right:4px}
table{border-collapse:collapse;width:100%;margin-bottom:10px}th,td{border:1px solid #888;padding:4px 6px;text-align:left;vertical-align:top}th{background:#eee}.num{text-align:right;white-space:nowrap}
.section td{background:#f3f3f3;font-weight:bold}.total td{font-weight:bold}
.wrap{display:grid;grid-template-columns:2fr 1fr;gap:14px;align-items:start}
footer{margin-top:30px;display:flex;justify-content:space-between}.note{font-size:11px;color:#444}
@page{size:A4;margin:12mm}@media print{.noprint{display:none}}
</style></head>
<body>
<header><img src="{{ $theme->logoUrl() }}" alt=""><div><h1>{{ config('app.name') }}</h1><p>{{ $title }} — not a final receipt</p></div></header>
<div class="info">
    <div><b>Admission No.:</b>{{ $admission->admission_number }}</div><div><b>UHID:</b>{{ $admission->patient->uhid }}</div><div><b>Patient:</b>{{ $admission->patient->full_name }} ({{ $admission->patient->age_display }} / {{ ucfirst($admission->patient->gender ?? '') }})</div>
    <div><b>Ward:</b>{{ ucfirst($bed?->room?->room_type ?? '') }} · Room {{ $bed?->room?->room_number ?? '—' }} · Bed {{ $bed?->bed?->bed_number ?? '—' }}</div><div><b>Admitted:</b>{{ $admission->admission_date->format('d/m/Y H:i') }}</div><div><b>Doctor:</b>{{ $admission->doctor?->employee?->full_name ?? '—' }}</div>
</div>
<div class="wrap">
<table>
    <thead><tr>@if($print === 'breakup')<th>Date</th>@endif<th>Service</th>@if($print === 'breakup')<th class="num">Qty</th><th class="num">Rate</th>@endif<th class="num">Bill Amount</th><th class="num">Discount</th><th class="num">Net Amount</th></tr></thead>
    <tbody>
    @foreach($sections as $section)
        @continue($print === 'breakup' && !count($section['items']))
        <tr class="section">@if($print === 'breakup')<td></td>@endif<td>{{ $section['label'] }}</td>@if($print === 'breakup')<td></td><td></td>@endif<td class="num">{{ $m($section['amount']) }}</td><td class="num">{{ $m($section['discount']) }}</td><td class="num">{{ $m($section['net']) }}</td></tr>
        @if($print === 'breakup')
            @foreach($section['items'] as $item)
                <tr><td>{{ $item['date'] }}</td><td>{{ $item['description'] }}@if($item['status']) <span class="note">({{ $item['status'] }})</span>@endif</td><td class="num">{{ $item['quantity'] }}</td><td class="num">{{ $m($item['unit']) }}</td><td class="num">{{ $m($item['amount']) }}</td><td class="num">{{ $m($item['discount']) }}</td><td class="num">{{ $m($item['amount'] - $item['discount']) }}</td></tr>
            @endforeach
        @endif
    @endforeach
    <tr class="total">@if($print === 'breakup')<td></td>@endif<td>Total</td>@if($print === 'breakup')<td></td><td></td>@endif<td class="num">$ {{ $m($s['bill']) }}</td><td class="num">$ {{ $m($s['discount']) }}</td><td class="num">$ {{ $m($s['patient']) }}</td></tr>
    </tbody>
</table>
<table>
    <tr><th>Description</th><th class="num">Amount</th></tr>
    <tr><td>Bill Amount</td><td class="num">{{ $m($s['bill']) }}</td></tr>
    <tr><td>Discount Amount</td><td class="num">{{ $m($s['discount']) }}</td></tr>
    <tr><td>Patient Payment Amount</td><td class="num">{{ $m($s['patient']) }}</td></tr>
    <tr><td>Paid at Pharmacy</td><td class="num">{{ $m($s['pharmacy_paid']) }}</td></tr>
    @if(($s['pharmacy_due'] ?? 0) > 0)<tr><td>Pharmacy Balance (pay at Pharmacy)</td><td class="num">{{ $m($s['pharmacy_due']) }}</td></tr>@endif
    <tr><td>Deposit Amount</td><td class="num">{{ $m($s['deposit']) }}</td></tr>
    <tr><td>Payments Received</td><td class="num">{{ $m($s['settlement'] ?? 0) }}</td></tr>
    <tr><td>Refunds Paid</td><td class="num">{{ $m($s['refund'] ?? 0) }}</td></tr>
    @if($s['refund_due'] > 0)<tr class="total"><td>Refund Due</td><td class="num">$ {{ $m($s['refund_due']) }}</td></tr>@else<tr class="total"><td>Balance Due</td><td class="num">$ {{ $m($s['balance']) }}</td></tr>@endif
    <tr><td>Payment Status</td><td class="num">{{ \App\Services\Inpatient\IpdBillService::STATUS[$s['status'] ?? 'unpaid'] ?? '' }}</td></tr>
</table>
</div>
<p class="note">Amounts as of {{ $as_of->format('d M Y H:i') }}. Bed charges continue until discharge. @if($bill?->discount_reason) Discount reason: {{ $bill->discount_reason }}.@endif</p>
<footer><span>Printed {{ now(config('app.timezone'))->format('d M Y H:i') }} by {{ auth()->user()->username }}</span><span>Signature: ____________________</span></footer>
<p class="noprint"><button onclick="window.print()">Print</button></p>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body></html>
