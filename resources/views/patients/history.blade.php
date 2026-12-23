@extends('layouts.app')
@section('title', 'Patient History')
@section('page_title', 'Patient History')
@section('content')

<div class="ph-history space-y-4" x-data="{ tab: 'laboratory', status: 'all', receipt: 'all', page: 1 }">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Patient History</h1>
        <a href="{{ route('patients.index') }}" class="rounded-lg border bg-white px-4 py-2 text-sm">Patient Search</a>
    </div>
    <section class="grid gap-x-6 gap-y-3 rounded-xl bg-[var(--theme-secondary)] p-5 text-sm text-[color:var(--theme-secondary-text)] sm:grid-cols-2 lg:grid-cols-3">
        <p><strong>UHID</strong> · {{ $patient->uhid }}</p>
        <p><strong>Registered On</strong> · {{ $patient->created_at?->copy()->timezone('Africa/Mogadishu')->format('d/m/Y H:i:s') }}</p>
        <p><strong>Patient Name</strong> · {{ $patient->full_name }}</p>
        <p><strong>Marital Status</strong> · {{ $patient->maritalStatus?->name ?: '—' }}</p>
        <p><strong>Address</strong> · {{ $patient->address ?: '—' }}</p>
        <p><strong>Area</strong> · {{ $patient->area ?: '—' }}</p>
        <p><strong>Blood Group</strong> · {{ $patient->blood_group ?: '—' }}</p>
        <p><strong>Age / Sex</strong> · {{ $patient->age_display }} / {{ ucfirst($patient->gender ?? '') }}</p>
        <p><strong>Mobile No.</strong> · {{ $patient->mobile_number ?: '—' }}</p>
    </section>
    @include('patients.partials.inpatient-history')
    <div class="grid items-start gap-4 xl:grid-cols-2">
        <section class="ph-panel">
            <div class="flex items-center justify-between gap-2 p-4">
                <h2 class="font-bold">OPD Receipts · USD</h2>
                <div class="flex items-center gap-2 text-sm" x-show="receipt === 'all'">
                    <button type="button" @click="page--" :disabled="page === 1" class="ph-control">Prev</button>
                    <span x-text="page"></span>
                    <button type="button" @click="page++" :disabled="page >= {{ max(1, (int) ceil($receiptRows->count() / 10)) }}" class="ph-control">Next</button>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 px-4 pb-3" aria-label="Receipt filters">
                @foreach(['all'=>'All', 'investigation'=>'Investigation', 'consultation'=>'Consultation', 'due'=>'Due / AR'] as $key=>$label)
                    <button type="button" class="ph-control ph-{{ $key }}" @click="receipt = '{{ $key }}'; page = 1" :aria-pressed="receipt === '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
            <div class="ph-scroll">
                <table class="ph-table">
                    <thead><tr><th>Date / Time (EAT)</th><th>Receipt No.</th><th>Bill No.</th><th>Amount (USD)</th></tr></thead>
                    <tbody>
                        @forelse($receiptRows as $row)
                            <tr class="ph-{{ $row['type'] }}" x-show="receipt === '{{ $row['type'] }}' || (receipt === 'all' && page === {{ intdiv($loop->index, 10) + 1 }})">
                                <td><strong class="block">Visit {{ \Carbon\Carbon::parse($row['visit_day'])->format('d/m/Y') }}</strong><small>Recorded {{ $row['date']->copy()->timezone('Africa/Mogadishu')->format('d/m/Y H:i') }}</small></td>
                                <td><a data-history-print class="underline" target="_blank" rel="noopener" href="{{ $row['url'] }}" aria-label="View / Print Bill {{ $row['reference'] }}">{{ $row['receipt'] }}</a></td>
                                <td>{{ $row['reference'] }}</td><td class="tabular-nums">{{ $row['amount'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No receipts or outstanding charges recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <section class="ph-panel">
            <div class="flex flex-wrap gap-2 border-b border-[var(--theme-border)] p-3" role="tablist" aria-label="Patient records">
                @foreach(['laboratory'=>'Pathology', 'radiology'=>'Diagnostic Service', 'history'=>'History'] as $key=>$label)
                    <button id="ph-tab-{{ $key }}" type="button" role="tab" class="ph-control" :aria-selected="tab === '{{ $key }}'" aria-controls="ph-{{ $key }}" @click="tab = '{{ $key }}'; status = 'all'">{{ $label }}</button>
                @endforeach
            </div>
            <div class="flex flex-wrap gap-2 p-3" x-show="tab !== 'history'" aria-label="Request status filters">
                @foreach(['all'=>'All', 'pending'=>'Pending', 'processing'=>'Processing', 'completed'=>'Completed', 'cancelled'=>'Cancelled'] as $key=>$label)
                    <button type="button" class="ph-control ph-status-{{ $key }}" @click="status = '{{ $key }}'" :aria-pressed="status === '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
            @foreach(['laboratory'=>'Pathology', 'radiology'=>'Diagnostic Service'] as $kind=>$label)
                <div id="ph-{{ $kind }}" role="tabpanel" aria-labelledby="ph-tab-{{ $kind }}" x-show="tab === '{{ $kind }}'" @if($kind !== 'laboratory') x-cloak @endif class="ph-scroll">
                    <table class="ph-table">
                        <thead><tr><th>Request No.</th><th>Test Name</th><th>Status</th><th>Visit Date</th></tr></thead>
                        <tbody>
                            @foreach($dates as $day)
                                @foreach($visitsByDate->get($day, collect()) as $visit)
                                    @if($orders->get($visit->id, collect())->where('kind', $kind)->isNotEmpty())
                                        <tr><th colspan="4">{{ $visit->consultation_no }} · {{ \Carbon\Carbon::parse($day)->format('d M Y') }}</th></tr>
                                    @endif
                                    @foreach($orders->get($visit->id, collect())->where('kind', $kind) as $order)
                                        @php
                                            $line = $linesByOrder->get($order->id);
                                            $bill = $line ? $billsById->get($line->opd_bill_id) : null;
                                        @endphp
                                        <tr class="ph-status-{{ $order->status }}" x-show="status === 'all' || status === '{{ $order->status }}'">
                                            <td>{{ $order->reference }}</td>
                                            <td>
                                                <details>
                                                    <summary class="cursor-pointer">{{ $order->details['text'] }}</summary>
                                                    <p class="mt-2">{{ $visit->consultation_no }}</p>
                                                    @if($line)
                                                        <a data-history-print class="underline" href="{{ route('patients.history', ['patient'=>$patient, 'bill'=>$bill->id]) }}" target="_blank" rel="noopener">{{ $bill->reference() }}</a>
                                                        <p>Fee {{ $line->fee }} · Discount {{ $line->discount_amount ?? '0.00' }}</p>
                                                    @else
                                                        <p>Not billed</p>
                                                    @endif
                                                    @if($order->result)<p class="mt-2 whitespace-pre-wrap">{{ $order->result }}</p>@endif
                                                </details>
                                            </td>
                                            <td>{{ ucfirst($order->status) }}</td><td>{{ $visit->consultation_date->copy()->timezone('Africa/Mogadishu')->format('d/m/Y') }}</td>
                                        </tr>
                                    @endforeach
                                @endforeach
                                @foreach($billsByDate->get($day, collect())->where('service_area', $kind) as $bill)
                                    @foreach($manualByBill->get($bill->id, collect()) as $line)
                                        <tr x-show="status === 'all'"><td>{{ $bill->reference() }}</td><td>{{ $line->service_name }}<small class="block">Added service · Fee {{ $line->fee }} · Discount {{ $line->discount_amount ?? '0.00' }}</small></td><td>Billed</td><td>{{ \Carbon\Carbon::parse($day)->format('d/m/Y') }}</td></tr>
                                    @endforeach
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                    @if($orders->flatten(1)->where('kind', $kind)->isEmpty() && $billsById->where('service_area', $kind)->isEmpty())<p class="p-4 text-sm">No {{ strtolower($label) }} records.</p>@endif
                </div>
            @endforeach
            <div id="ph-history" role="tabpanel" aria-labelledby="ph-tab-history" x-show="tab === 'history'" x-cloak class="ph-scroll p-3">
                @forelse($dates as $day)
                    <h3 class="my-2 rounded bg-[var(--theme-secondary)] px-3 py-2 font-semibold text-[color:var(--theme-secondary-text)]">{{ \Carbon\Carbon::parse($day)->format('d M Y') }}</h3>
                    @foreach($visitsByDate->get($day, collect()) as $visit)
                        <div class="border-b border-[var(--theme-border)] p-2 text-sm">
                            <a data-history-print class="underline" href="{{ route('consultations.transaction', $visit) }}">{{ $visit->consultation_no }} · Consultation</a>
                            <p>{{ $visit->doctor?->employee?->full_name }} · {{ ucfirst(str_replace('_',' ', $visit->status)) }}</p>
                            <p>Fee {{ $visit->consultation_fee }} · Discount {{ $visit->discount_amount }} · Net {{ $visit->final_charge }}</p>
                        </div>
                    @endforeach
                    @foreach($billsByDate->get($day, collect()) as $bill)
                        <div class="border-b border-[var(--theme-border)] p-2 text-sm">
                            <a data-history-print class="underline" target="_blank" rel="noopener" href="{{ route('patients.history', ['patient'=>$patient, 'bill'=>$bill->id]) }}">View / Print Bill · {{ $bill->reference() }}</a>
                            <p>{{ ucfirst($bill->service_area) }} · Gross {{ $bill->gross_amount }} · Discount {{ $bill->discount_amount }}</p>
                            <p>Paid {{ $bill->paid_amount }} · Outstanding AR {{ \App\Models\Consultation::asMoney($bill->balanceCents()) }}</p>
                        </div>
                    @endforeach
                @empty
                    <p>No visit history recorded.</p>
                @endforelse
            </div>
        </section>
    </div>
</div>
@endsection
@push('styles')
<style>
    [x-cloak] { display:none!important; }
    .ph-panel { min-width:0; border:1px solid var(--theme-border); border-radius:12px; background:var(--theme-header-bg); box-shadow:0 2px 4px #0001; overflow:hidden; }
    .ph-scroll { max-height:480px; min-height:330px; overflow:auto; }
    .ph-table { width:100%; border-collapse:collapse; font-size:12px; }
    .ph-table th,.ph-table td { padding:9px 10px; border-bottom:1px solid var(--theme-border); text-align:left; vertical-align:top; }
    .ph-table th { position:sticky; top:0; background:var(--theme-header-bg); z-index:1; font-weight:600; }
    .ph-control { border:1px solid var(--theme-border); border-radius:5px; padding:4px 8px; font-size:12px; }
    .ph-control[aria-selected=true],.ph-control[aria-pressed=true] { box-shadow:inset 0 -3px var(--theme-secondary); font-weight:700; }
    .ph-control:disabled { opacity:.4; }
    .ph-investigation,.ph-status-pending { background:color-mix(in srgb,var(--theme-secondary) 10%,white); }
    .ph-consultation,.ph-status-completed { background:color-mix(in srgb,var(--theme-primary) 12%,white); }
    .ph-due,.ph-status-cancelled { background:color-mix(in srgb,var(--theme-accent) 9%,white); }
    .ph-status-processing { background:color-mix(in srgb,var(--theme-secondary) 18%,white); }
</style>
@endpush
@push('scripts')
<script>
document.addEventListener('click', async event => {
    const link = event.target.closest('[data-history-print]');
    if (!link) return;
    event.preventDefault();
    const confirmed = window.Swal
        ? (await Swal.fire({title: 'Do you want to print?', showCancelButton: true, confirmButtonText: 'OK', cancelButtonText: 'Cancel'})).isConfirmed
        : window.confirm('Do you want to print?');
    if (!confirmed) return;
    const url = new URL(link.href);
    url.searchParams.set('print', '1');
    window.location.assign(url.href);
});
</script>
@endpush
