@if(($inpatientHistory ?? collect())->isNotEmpty())
<section class="ph-panel p-4">
    <h2 class="mb-3 font-bold">Inpatient History</h2>
    <div class="overflow-x-auto">
        <table class="ph-table">
            <thead><tr><th>Admission</th><th>Date / Time (EAT)</th><th>Primary Doctor</th><th>Secondary Doctor</th><th>Department</th><th>Room / Bed</th><th>Length of stay</th><th>Bed Charge (USD, estimate)</th><th>Status</th></tr></thead>
            <tbody>@foreach($inpatientHistory as $entry)
                @php($assignment = $entry->currentBedAssignment ?? $entry->lastBedAssignment)
                @php($stay = $inpatientStaySummaries[$entry->id])
                <tr><td>{{ $entry->admission_number }}</td><td>{{ $entry->admission_date->format('d M Y H:i') }}</td><td>{{ $entry->doctor?->employee?->full_name ?? '—' }}</td><td>{{ $entry->secondaryDoctor?->employee?->full_name ?? '—' }}</td><td>{{ $entry->department?->name ?? '—' }}</td><td>{{ $assignment?->room?->room_number ?? '—' }} / {{ $assignment?->bed?->bed_number ?? '—' }}</td><td>{{ $stay['duration']['label'] ?? 'End time needs review' }}</td><td class="tabular-nums">{{ $stay['amount'] ?? 'Not configured / needs review' }}</td><td>{{ ucfirst($entry->status) }}</td></tr>
            @endforeach</tbody>
        </table>
    </div>
    @foreach($inpatientHistory as $entry)
        @php($stay = $inpatientStaySummaries[$entry->id])
        <details class="mt-3 rounded-lg border border-slate-200 p-3">
            <summary class="cursor-pointer font-semibold">{{ $entry->admission_number }} · Admission details</summary>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div><span class="text-sm text-slate-500">Length of stay</span><strong class="block">{{ $stay['duration']['label'] ?? 'End time needs review' }}</strong></div>
                <div><span class="text-sm text-slate-500">Bed charge estimate (USD)</span><strong class="block">{{ $stay['amount'] ?? 'Not configured / needs review' }}</strong></div>
                <div><span class="text-sm text-slate-500">{{ $entry->status === 'active' ? 'Calculated through (EAT)' : 'Stay ended (EAT)' }}</span><strong class="block">{{ $stay['until']?->format('d M Y H:i:s') ?? 'Not recorded' }}</strong></div>
            </div>
            <div class="mt-4 overflow-x-auto"><table class="ph-table">
                <thead><tr><th>Room / Bed</th><th>From (EAT)</th><th>Through (EAT)</th><th>Duration</th><th>Recorded Rate (USD)</th><th>Charging Policy</th><th>Bed Charge (USD, estimate)</th></tr></thead>
                <tbody>@forelse($stay['assignments'] as $row)
                    @php($bedStay = $row['assignment'])
                    <tr><td>{{ $bedStay->accommodation_snapshot['room_number'] ?? '—' }} / {{ $bedStay->accommodation_snapshot['bed_number'] ?? '—' }}</td><td>{{ $bedStay->assigned_at->format('d M Y H:i:s') }}</td><td>{{ $row['until']?->format('d M Y H:i:s') ?? 'Not recorded' }}</td><td>{{ $row['duration']['label'] ?? 'Needs review' }}</td><td>{{ $bedStay->room_base_rate }} / {{ str_replace('_', ' ', $bedStay->billing_basis) }}</td><td>{{ $bedStay->charging_policy_snapshot['name'] ?? 'Not configured' }}</td><td>{{ $row['amount'] ?? 'Not configured / needs review' }}</td></tr>
                @empty<tr><td colspan="7">No bed assignment recorded.</td></tr>@endforelse</tbody>
            </table></div>
            <p class="mt-2 text-xs text-slate-500">Bed charges follow each recorded rate and hourly policy. Estimates are separate from posted bills and deposits.</p>
            @include('patients.partials.history-amounts', ['historyAmounts' => $inpatientServiceSummaries[$entry->id], 'admission' => $entry])
            @if($entry->intake_details)<div class="mt-4">@include('inpatient._intake-details', ['admission' => $entry])</div>@endif
        </details>
    @endforeach
</section>
@endif
