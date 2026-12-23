@extends('layouts.app')
@section('title', 'Administration Dashboard')
@section('content')
@php
    $finance = $overview['finance'];
    $money = fn($value) => $value === null ? 'Not Configured' : 'USD '.\App\Services\Accounting\AccountingReportService::money($value);
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Administration Dashboard</h1><p class="text-sm">{{ $overview['label'] }} | Administration Overview</p></div>
    </div>
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    <form method="get" x-data="{ selectedYear: {{ $overview['year'] }}, selectedMonth: {{ $overview['month'] }} }" class="flex flex-wrap items-end gap-3 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4">
        <label class="text-sm">Month
            <select name="month" x-model.number="selectedMonth" class="block rounded-lg border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-2">
                @for($month=1; $month<=12; $month++)<option value="{{ $month }}" :disabled="selectedYear === {{ now(config('app.timezone'))->year }} && {{ $month }} > {{ now(config('app.timezone'))->month }}" @selected($overview['month'] === $month)>{{ \Carbon\Carbon::create(2000,$month,1)->format('F') }}</option>@endfor
            </select>
        </label>
        <label class="text-sm">Year
            <select name="year" x-model.number="selectedYear" @change="if (selectedYear === {{ now(config('app.timezone'))->year }} && selectedMonth > {{ now(config('app.timezone'))->month }}) selectedMonth = {{ now(config('app.timezone'))->month }}" class="block rounded-lg border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-2">
                @foreach(collect(range(now(config('app.timezone'))->year, now(config('app.timezone'))->year-10))->push($overview['year'])->unique()->sortDesc() as $year)
                    <option @selected($overview['year'] === $year)>{{ $year }}</option>
                @endforeach
            </select>
        </label>
        <button class="rounded-lg bg-[var(--theme-button)] px-4 py-2 text-[color:var(--theme-button-text)]">Apply Filter</button>
        <a href="{{ route('dashboards.administration') }}" class="rounded-lg border px-4 py-2">Reset to Current Month</a>
    </form>
    @if($finance)
        <section>
            <h2 class="mb-3 text-lg font-bold">Financial Overview · {{ $overview['label'] }}</h2>
            @unless($finance['hasPosted'])<p class="mb-3 text-sm">No Posted Data for this month.</p>@endunless
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($finance['metrics'] as $label=>$value)
                    <article class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4">
                        <h3 class="text-sm">{{ $label }}</h3><p class="mt-2 text-xl font-bold tabular-nums">{{ $money($value) }}</p>
                    </article>
                @endforeach
            </div>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($finance['services'] as $label=>$value)
                    <article class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-3"><h3 class="text-sm">{{ $label }} Revenue · {{ $overview['label'] }}</h3><p class="font-semibold">{{ $money($value) }}</p></article>
                @endforeach
            </div>
        </section>
        <section class="grid gap-4 lg:grid-cols-2">
            @foreach(['revenue'=>'Monthly Revenue vs Expenses', 'distribution'=>'Revenue by Service', 'cash'=>'Cash & Bank Movements', 'consultations'=>'Patient Consultation Trend'] as $key=>$label)
                <article class="min-w-0 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4">
                    <h2 class="font-bold">{{ $label }} · {{ $key === 'distribution' ? $overview['label'] : $overview['year'] }}</h2>
                    <p id="chart-{{ $key }}-state" class="text-xs" role="status">Loading chart…</p>
                    <div class="relative h-60"><canvas id="chart-{{ $key }}" aria-label="{{ $label }}" role="img"></canvas></div>
                </article>
            @endforeach
        </section>
        <section>
            <h2 class="mb-3 text-lg font-bold">Financial Health · Month End</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($finance['health'] as $label=>$value)
                    <article class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-3"><h3 class="text-sm">{{ $label }}</h3><p class="font-semibold">{{ $money($value) }}</p></article>
                @endforeach
            </div>
        </section>
    @else
        <p class="rounded-xl border bg-[var(--theme-header-bg)] p-4 text-sm">Financial overview unavailable.</p>
    @endif
    <section>
        <h2 class="mb-3 text-lg font-bold">Hospital Operations · {{ $overview['label'] }}</h2>
        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach($overview['operations'] as $label=>$value)
                <article class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4"><h3 class="text-sm">{{ $label }}</h3><p class="mt-2 text-2xl font-bold">{{ $value ?? 'Not Available' }}</p></article>
            @endforeach
        </div>
    </section>
    @if($showAdministration)
        <section>
            <h2 class="mb-3 text-lg font-bold">Administration · Current Totals</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach(['total_employees'=>'Total Employees','active_employees'=>'Active Employees','total_departments'=>'Departments','active_departments'=>'Active Departments','total_branches'=>'Branches','total_users'=>'System Users','active_users'=>'Active Users','total_groups'=>'User Groups'] as $key=>$label)
                    <article class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4"><h3 class="text-sm">{{ $label }}</h3><p class="mt-2 text-2xl font-bold">{{ $statistics[$key] }}</p></article>
                @endforeach
            </div>
        </section>
    @endif
    @if($finance)
        <section class="overflow-hidden rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4">
            <h2 class="mb-3 text-lg font-bold">Recent Financial Transactions</h2>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="text-left">@foreach(['Date','Journal Number','Source Module','Reference','Description','Debit (USD)','Credit (USD)','Status'] as $title)<th class="p-2">{{ $title }}</th>@endforeach</tr></thead>
                <tbody>@forelse($finance['recent'] as $entry)
                    <tr class="border-t border-[var(--theme-border)]">
                        <td class="p-2">{{ $entry->entry_date->format('d M Y') }}</td>
                        <td class="p-2">@if($finance['journalLinks'])<a class="underline" href="{{ route('accounting.journals.index') }}">{{ $entry->journal_number }}</a>@else{{ $entry->journal_number }}@endif</td>
                        <td class="p-2">{{ ucwords(str_replace('_',' ',$entry->source_type)) }}</td><td class="p-2">{{ $entry->reference }}</td><td class="p-2">{{ $entry->description }}</td>
                        <td class="p-2">{{ $entry->total_debit }}</td><td class="p-2">{{ $entry->total_credit }}</td><td class="p-2">Posted</td>
                    </tr>
                @empty<tr><td colspan="8" class="p-3">No Posted Data.</td></tr>@endforelse</tbody>
            </table></div>
        </section>
    @endif
    @if($showAdministration)
        <section class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4">
            <h2 class="mb-3 text-lg font-bold">Recent Employees</h2>
            @forelse($recentEmployees as $employee)<p class="border-t py-2 text-sm">{{ $employee->full_name }} · {{ $employee->department?->name }} · {{ $employee->employment_status }}</p>@empty<p class="text-sm">No employees recorded.</p>@endforelse
        </section>
    @endif
</div>
@endsection
@if($finance)
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const data = @json(['series'=>$finance['series'], 'services'=>$finance['services'], 'consultations'=>$finance['consultations']]);
    const style = getComputedStyle(document.documentElement);
    const colors = ['--theme-primary','--theme-secondary','--theme-accent'].map(name => style.getPropertyValue(name).trim());
    const text = style.getPropertyValue('--theme-page-text').trim();
    const months = Array.from({length:12}, (_,i) => new Date(2000,i,1).toLocaleString('en',{month:'short'}));
    function draw(key, type, labels, datasets) {
        const state = document.getElementById('chart-' + key + '-state');
        if (!window.Chart) { state.textContent = 'Chart unavailable.'; return; }
        const hasData = datasets.some(set => set.data.some(value => value !== 0));
        state.textContent = hasData ? '' : 'No data.';
        new Chart(document.getElementById('chart-' + key), {
            type, data:{labels,datasets}, options:{responsive:true,maintainAspectRatio:false,
                plugins:{legend:{labels:{color:text}}}, ...(type === 'doughnut' ? {} : {scales:{x:{ticks:{color:text}},y:{beginAtZero:true,ticks:{color:text}}}})}
        });
    }
    const set = (label, values, index) => ({label, data:values.map(value=>value/100), backgroundColor:colors[index], borderColor:colors[index], tension:.2});
    draw('revenue','bar',months,[set('Revenue (USD)',data.series.revenue,0),set('Expenses (USD)',data.series.expenses,2)]);
    const distribution = Object.entries(data.services).filter(([,value])=>value !== null && value > 0);
    draw('distribution','doughnut',distribution.map(([label])=>label),[{data:distribution.map(([,value])=>value/100),backgroundColor:distribution.map((_,i)=>colors[i%colors.length])}]);
    draw('cash','line',months,[set('Inflows (USD)',data.series.inflow,0),set('Outflows (USD)',data.series.outflow,2)]);
    draw('consultations','line',months,[
        {label:'First Visits',data:data.consultations.first,borderColor:colors[1],backgroundColor:colors[1]},
        {label:'Follow-Up Visits',data:data.consultations.follow,borderColor:colors[0],backgroundColor:colors[0]}
    ]);
});
</script>
@endpush
@endif
