<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Diagnostic Report</title>
<style>
    body{font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#111;margin:0;padding:18px}
    .rep{page-break-after:always;max-width:900px;margin:0 auto}
    .rep:last-child{page-break-after:auto}
    header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #127c8c;padding-bottom:8px;margin-bottom:10px}
    header img{height:56px}
    header h1{font-size:18px;margin:0}
    .meta{display:grid;grid-template-columns:repeat(3,1fr);gap:4px 16px;margin-bottom:12px}
    .meta b{display:inline-block;min-width:100px}
    .test{background:#e8f2f5;font-weight:700;padding:6px 8px;margin-bottom:10px;text-align:center;text-transform:uppercase}
    .body{line-height:1.6}
    .body p{margin:0 0 6px}
    .body table{border-collapse:collapse}
    .body td,.body th{border:1px solid #ccc;padding:4px 6px}
    .sign{display:flex;justify-content:space-between;margin-top:40px}
    .no-print{margin-bottom:12px}
    @media print{.no-print{display:none}body{padding:0}}
</style>
</head>
<body>
<div class="no-print"><button onclick="window.print()">Print</button></div>
@foreach($tracks as $t)
    @php($order = $t->order)
    @php($p = $order->patient)
    <div class="rep">
        <header><img src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital"><div><h1>Diagnostic Report</h1><div>Dr. Sumait Hospital · Radiology</div></div></header>
        <div class="meta">
            <div><b>Patient:</b> {{ $p->full_name }}</div>
            <div><b>UHID:</b> {{ $p->uhid }}</div>
            <div><b>Age / Sex:</b> {{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}</div>
            <div><b>Diagnostic No.:</b> {{ $t->diagnostic_no }}</div>
            <div><b>Request No.:</b> {{ $order->id }}</div>
            <div><b>Patient Type:</b> {{ $order->inpatient_admission_id ? 'IPD · '.$order->inpatientAdmission?->admission_number : 'OPD' }}</div>
            <div><b>Referred by:</b> {{ $order->doctor?->employee?->full_name ? 'Dr '.$order->doctor->employee->full_name : '—' }}</div>
            <div><b>Report Date:</b> {{ $t->result_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
            <div><b>Printed:</b> {{ now(config('app.timezone'))->format('d/m/Y H:i') }}</div>
        </div>
        <div class="test">{{ $order->details['text'] ?? 'Test' }}</div>
        <div class="body">{!! app(\App\Services\RadiologyTemplateHtml::class)->sanitize($t->report ?? '') !!}</div>
        <div class="sign">
            <div>Reported by: {{ $t->reporter?->username ?? '—' }}</div>
            <div>Approved by: {{ $t->approver?->username ?? '—' }}</div>
        </div>
    </div>
@endforeach
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
</body>
</html>
