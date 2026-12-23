@extends('layouts.app')
@section('title', $title)
@section('content')
@php
    $money = fn ($value) => \App\Services\Accounting\AccountingReportService::money($value);
    $balance = fn ($value) => $value === 0 ? '0.00' : $money(abs($value)).($value > 0 ? ' Dr' : ' Cr');
    $dateLabel = fn ($value) => \Carbon\CarbonImmutable::parse($value)->format('d M Y');
    $totals = $report['totals'];
@endphp
<div class="accounting-report space-y-5 pb-8">
    <div class="report-controls flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">{{ $title }}</h1><p class="mt-1 text-sm text-slate-500">Review posted accounting transactions and print an official report.</p></div>
        <button type="button" onclick="window.print()" @disabled($reportError) class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white disabled:opacity-50"><i data-lucide="printer" class="h-4 w-4"></i> Print Report</button>
    </div>
    <form method="GET" class="report-controls rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div><label class="report-label" for="dateFrom">Date From</label><input class="report-input" id="dateFrom" type="date" name="date_from" value="{{ $from }}" onchange="document.getElementById('dateTo').min=this.value" required></div>
            <div><label class="report-label" for="dateTo">Date To</label><input class="report-input" id="dateTo" type="date" name="date_to" value="{{ $to }}" min="{{ $from }}" required></div>
            @if($kind === 'general-ledger')<div><label class="report-label" for="reportAccount">Ledger Account</label><select id="reportAccount" name="account_id" class="report-input"><option value="">All Ledger Accounts</option>@foreach($ledgerAccounts as $account)<option value="{{ $account->id }}" @selected($selectedAccount === $account->id)>{{ $account->account_code }} - {{ $account->account_name }}</option>@endforeach</select></div>@endif
            <div class="flex flex-wrap items-center gap-3"><button class="rounded-lg bg-[var(--theme-primary)] px-5 py-2.5 text-sm font-semibold text-white" type="submit">Generate Report</button><a href="{{ route('accounting.reports.'.$kind) }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm text-slate-600">Reset</a></div>
        </div>
        <label class="mt-4 inline-flex items-center gap-2 text-sm text-slate-600"><input type="checkbox" name="show_zero" value="1" @checked($showZero) class="accent-[var(--theme-secondary)]"> Include accounts with no balances or activity</label>
        @if($errors->any())<div role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
    </form>
    @if($reportError)
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-5 text-sm text-red-700">{{ $reportError }}</div>
    @else
        <article class="report-paper overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="erp-document-letterhead" style="text-align:center;margin-bottom:14px;break-inside:avoid"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="200" height="83" style="display:block;width:200px;height:auto;margin:0 auto 10px"><div style="display:flex;justify-content:space-between;gap:16px;font-size:12px;font-weight:bold"><span>DR. SUMAIT HOSPITAL</span><span>ISBITAALKA DR. SUMAIT</span></div></div>
            <header class="report-heading border-b-2 border-[var(--theme-primary)] px-6 py-5">
                <div class="flex flex-wrap items-start justify-between gap-4"><div><p class="text-xs font-bold uppercase tracking-widest text-[color:var(--theme-secondary-ink)]">Dr. Sumait Hospital</p><h2 class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">{{ $title }}</h2><p class="mt-1 text-sm text-slate-600">{{ $dateLabel($from) }} — {{ $dateLabel($to) }}</p></div><div class="text-right text-xs leading-6 text-slate-500"><p>Currency: <strong class="text-[color:var(--theme-primary-ink)]">USD</strong></p><p>Posted transactions only</p><p>Generated: {{ $generatedAt }}</p><p>Prepared by: {{ $preparedBy }}</p></div></div>
                <p class="mt-3 text-xs leading-5 text-slate-500">@if($kind === 'trial-balance')Opening balances are carried forward from before {{ $dateLabel($from) }}. Period activity includes only entries dated {{ $dateLabel($from) }} to {{ $dateLabel($to) }}. @else Opening balances include all posted transactions before {{ $dateLabel($from) }}. @endif Draft, submitted, approved and cancelled journals are excluded.</p>
            </header>
            @if($kind === 'trial-balance')
                <div class="report-scroll overflow-x-auto p-4 md:p-6">
                    <table class="report-table trial-balance-table" aria-label="Trial Balance">
                        <colgroup span="2"></colgroup><colgroup span="2"></colgroup><colgroup span="2"></colgroup><colgroup span="2"></colgroup>
                        <thead>
                            <tr><th scope="col" rowspan="2">Account Code</th><th scope="col" rowspan="2">Ledger Account</th><th scope="colgroup" colspan="2" class="balance-group">Opening Balance<small>Before {{ $dateLabel($from) }}</small></th><th scope="colgroup" colspan="2" class="balance-group">Period Activity<small>{{ $dateLabel($from) }} — {{ $dateLabel($to) }}</small></th><th scope="colgroup" colspan="2" class="balance-group">Closing Balance<small>As at {{ $dateLabel($to) }}</small></th></tr>
                            <tr>@foreach(['opening','period','closing'] as $stage)<th scope="col" class="numeric">Debit (USD)</th><th scope="col" class="numeric">Credit (USD)</th>@endforeach</tr>
                        </thead><tbody>
                        @forelse($report['accounts'] as $account)
                            <tr data-account-code="{{ $account['code'] }}"><td class="account-code">{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="numeric">{{ $money(max(0,$account['opening'])) }}</td><td class="numeric">{{ $money(max(0,-$account['opening'])) }}</td><td class="numeric period-activity">{{ $money($account['debit']) }}</td><td class="numeric period-activity">{{ $money($account['credit']) }}</td><td class="numeric">{{ $money(max(0,$account['closing'])) }}</td><td class="numeric">{{ $money(max(0,-$account['closing'])) }}</td></tr>
                        @empty<tr><td colspan="8" class="empty-report">No posted balances or activity for these dates.</td></tr>@endforelse
                        </tbody><tfoot><tr><th colspan="2">Totals (USD)</th>@foreach(['opening_debit','opening_credit','debit','credit','closing_debit','closing_credit'] as $key)<th class="numeric">{{ $money($totals[$key]) }}</th>@endforeach</tr></tfoot>
                    </table>
                    <div class="report-balance-checks" role="status">
                        @foreach(['opening'=>'Opening balances','period'=>'Period activity','closing'=>'Closing balances'] as $stage=>$label)
                            @php($check=$report['checks'][$stage])
                            <div data-balance-check="{{ $stage }}" class="report-status rounded-lg border p-3 text-sm {{ $check['balanced']?'border-emerald-200 bg-emerald-50 text-emerald-800':'border-red-200 bg-red-50 text-red-800' }}"><strong>{{ $label }}</strong><span>{{ $check['balanced']?'Debits equal credits':'Out of balance — difference: '.$money(abs($check['difference'])).' USD. Review posted journal entries.' }}</span></div>
                        @endforeach
                    </div>
                </div>
            @else
                <div class="p-4 md:p-6">
                    <div class="report-scroll overflow-x-auto">
                    <table class="report-table ledger-table" aria-label="General Ledger">
                        <thead><tr><th scope="col">Account Code</th><th scope="col">Ledger Account</th><th scope="col" class="numeric">Opening Balance</th><th scope="col" class="numeric">Debit (USD)</th><th scope="col" class="numeric">Credit (USD)</th><th scope="col" class="numeric">Closing Balance</th></tr></thead>
                        <tbody>
                        @forelse($report['accounts'] as $account)
                            <tr><td class="account-code">{{ $account['code'] }}</td><td>{{ $account['name'] }}</td><td class="numeric">{{ $balance($account['opening']) }}</td><td class="numeric">{{ $money($account['debit']) }}</td><td class="numeric">{{ $money($account['credit']) }}</td><td class="numeric">{{ $balance($account['closing']) }}</td></tr>
                        @empty<tr><td colspan="6" class="empty-report">No posted balances or activity match this report.</td></tr>@endforelse
                        </tbody>
                        <tfoot><tr><th colspan="3">Period Totals (USD)</th><th class="numeric">{{ $money($totals['debit']) }}</th><th class="numeric">{{ $money($totals['credit']) }}</th><th class="numeric">—</th></tr></tfoot>
                    </table>
                    </div>
                    <div class="report-summary border-t-2 border-[var(--theme-primary)] pt-4 text-sm font-semibold text-[color:var(--theme-primary-ink)]">{{ count($report['accounts']) }} ledger account(s) · Period debits: {{ $money($totals['debit']) }} USD · Period credits: {{ $money($totals['credit']) }} USD</div>
                </div>
            @endif
            <div class="report-signatures grid grid-cols-3 gap-8 border-t border-slate-200 px-6 pb-6 pt-10 text-xs text-slate-500"><div class="border-t border-slate-400 pt-2">Prepared by: {{ $preparedBy }}</div><div class="border-t border-slate-400 pt-2">Reviewed by</div><div class="border-t border-slate-400 pt-2">Approved by</div></div>
            <div class="report-document-footer border-t border-slate-200 px-6 py-3 text-xs text-slate-500">Dr. Sumait Hospital ERP · Accounting Reports · {{ $title }} · USD</div>
        </article>
    @endif
</div>
<style>
.report-label{display:block;margin-bottom:6px;font-size:12px;font-weight:600;color:var(--theme-primary-ink)}.report-input{width:100%;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:9px 11px;font-size:13px;color:var(--theme-primary-ink)}.report-input:focus{outline:2px solid var(--theme-secondary);outline-offset:1px}.report-table{width:100%;border-collapse:collapse;font-size:12px;color:var(--theme-primary-ink)}.report-table th,.report-table td{padding:11px 10px;border-bottom:1px solid var(--theme-border);text-align:left;vertical-align:top}.report-table thead th{background:#f1f5f9;color:var(--theme-primary-ink);font-size:11px;font-weight:700}.report-table tbody tr:nth-child(even){background:#fafcfd}.report-table tfoot th,.report-table .balance-row{background:color-mix(in srgb, var(--theme-primary) 10%, white);font-weight:700;color:var(--theme-primary-ink)}.report-table .numeric{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.account-code,.nowrap{white-space:nowrap}.empty-report{text-align:center!important;padding:28px!important;color:var(--theme-primary-ink)}.ledger-table{min-width:740px}
.trial-balance-table{min-width:1000px;font-size:13px}.trial-balance-table .balance-group{text-align:center;border-left:1px solid var(--theme-border)}.balance-group small{display:block;margin-top:4px;font-size:11px;font-weight:400;white-space:nowrap}.trial-balance-table .period-activity{background:#f0f9ff}.report-balance-checks{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-top:16px}.report-balance-checks strong,.report-balance-checks span{display:block}.report-balance-checks span{margin-top:4px}@media(max-width:767px){.report-balance-checks{grid-template-columns:1fr}}
@page{size:A4 {{ $kind === 'trial-balance' ? 'landscape' : 'portrait' }};margin:12mm}
@media print{html,body{background:white!important;color:#111!important;overflow:visible!important;width:auto!important;max-width:none!important;font-size:10pt}body>div{display:block!important;min-height:0!important}aside,body>div>div>header,footer,.report-controls{display:none!important}body>div>div{margin:0!important;padding:0!important;width:auto!important;min-height:0!important}main{padding:0!important;margin:0!important;width:100%!important}.accounting-report{padding:0!important}.report-paper{border:0!important;border-radius:0!important;box-shadow:none!important;overflow:visible!important}.report-heading{display:block!important;padding:0 0 5mm!important;break-after:avoid}.report-scroll{overflow:visible!important;padding:3mm 0!important}.report-table{font-size:8pt!important;min-width:0!important;table-layout:auto}.report-table th,.report-table td{padding:2mm!important}.report-table thead{display:table-header-group}.report-table tfoot{display:table-row-group}.report-table tr{break-inside:avoid}.account-heading{break-after:avoid;background:color-mix(in srgb, var(--theme-primary) 10%, white)!important;color:var(--theme-primary-ink)!important;border:1px solid var(--theme-border);border-radius:0!important}.report-signatures{break-inside:avoid;margin-top:8mm}.report-status,.report-summary{break-inside:avoid}.report-heading,.report-table,.account-heading{-webkit-print-color-adjust:exact;print-color-adjust:exact}.report-document-footer{display:block!important}a{color:inherit!important;text-decoration:none!important}}
@media print{.trial-balance-table{font-size:9pt!important}.trial-balance-table .balance-group small{font-size:8pt}.report-balance-checks{grid-template-columns:repeat(3,minmax(0,1fr));break-inside:avoid}.report-balance-checks .report-status{font-size:9pt}}
</style>
@endsection
