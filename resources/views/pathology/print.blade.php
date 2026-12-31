<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Lab Report</title>
<style>
    body{font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#111;margin:0;padding:18px}
    .rep{page-break-after:always;max-width:900px;margin:0 auto}
    .rep:last-child{page-break-after:auto}
    header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #127c8c;padding-bottom:8px;margin-bottom:10px}
    header img{height:56px}
    header h1{font-size:18px;margin:0}
    .meta{display:grid;grid-template-columns:repeat(3,1fr);gap:4px 16px;margin-bottom:12px}
    .meta b{display:inline-block;min-width:92px}
    table{width:100%;border-collapse:collapse;margin-bottom:12px}
    th,td{border-bottom:1px solid #ccc;padding:5px 6px;text-align:left}
    th{background:#e8f2f5}
    .test{background:#f3f6f8;font-weight:700}
    .flag{color:#b42335;font-weight:700}
    .sign{display:flex;justify-content:space-between;margin-top:30px}
    .no-print{margin-bottom:12px}
    @media print{.no-print{display:none}body{padding:0}}
</style>
</head>
<body>
<div class="no-print"><button onclick="window.print()">Print</button></div>
@foreach($byPatient as $tracks)
    @php($order = $tracks->first()->order)
    @php($p = $order->patient)
    <div class="rep">
        <header><img src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital"><div><h1>Laboratory Report</h1><div>Dr. Sumait Hospital · Pathology</div></div></header>
        <div class="meta">
            <div><b>Patient:</b> {{ $p->full_name }}</div>
            <div><b>UHID:</b> {{ $p->uhid }}</div>
            <div><b>Age / Sex:</b> {{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}</div>
            <div><b>Patient Type:</b> {{ $order->inpatient_admission_id ? 'IPD · '.$order->inpatientAdmission?->admission_number : 'OPD' }}</div>
            <div><b>Doctor:</b> {{ $order->doctor?->employee?->full_name ? 'Dr '.$order->doctor->employee->full_name : '—' }}</div>
            <div><b>Printed:</b> {{ now(config('app.timezone'))->format('d/m/Y H:i') }}</div>
        </div>
        <table>
            <thead><tr><th>Test / Parameter</th><th>Flag</th><th>Result</th><th>Unit</th><th>Reference Range</th></tr></thead>
            <tbody>
            @foreach($tracks->sortBy('clinical_order_id') as $t)
                <tr class="test"><td colspan="5">{{ $t->order->details['text'] ?? 'Test' }} · Sample {{ $t->sample_no }} ({{ $t->sampleType?->sample_name }}) · Collected {{ $t->collected_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td></tr>
                @foreach($t->results ?? [] as $r)
                    <tr><td style="padding-left:18px">{{ $r['name'] }}</td><td class="flag">{{ $r['flag'] }}</td><td class="{{ $r['flag'] ? 'flag' : '' }}">{{ $r['value'] }}</td><td>{{ $r['unit'] ?? '' }}</td><td>{{ $r['range'] ?? '' }}</td></tr>
                @endforeach
                @if($t->doctor_advice)<tr><td colspan="5"><b>Advice:</b> {{ $t->doctor_advice }}</td></tr>@endif
            @endforeach
            </tbody>
        </table>
        <div class="sign">
            <div>Technician: {{ $tracks->pluck('technician.username')->filter()->unique()->join(', ') ?: '—' }}</div>
            <div>Approved by: {{ $tracks->pluck('approver.username')->filter()->unique()->join(', ') ?: '—' }}</div>
        </div>
    </div>
@endforeach
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
