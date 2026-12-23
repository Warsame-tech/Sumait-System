<section class="mt-4 rounded-lg border border-[var(--theme-border)] p-4" aria-labelledby="admissionAmountsTitle{{ $admission->id }}">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2"><h2 id="admissionAmountsTitle{{ $admission->id }}" class="font-bold">Admission Services &amp; Amount Due · USD</h2><span class="text-xs text-slate-500">{{ $admission->admission_number }}</span></div>
    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['charged' => 'Recorded service charges (net)', 'paid' => 'Paid against services', 'balance' => 'Service balance due', 'bed_estimate' => 'Bed charges (estimate)'] as $key => $label)
            <div class="rounded-lg border border-[var(--theme-border)] p-3"><span class="text-xs text-slate-500">{{ $label }}</span><strong class="mt-1 block text-lg tabular-nums">{{ $historyAmounts[$key] !== null ? 'USD '.$historyAmounts[$key] : 'Needs review' }}</strong></div>
        @endforeach
    </div>
    <div class="overflow-x-auto"><table class="ph-table">
        <thead><tr><th>Date (EAT)</th><th>Service</th><th>Bill / Request</th><th>Items / Services</th><th>Net Charge (USD)</th><th>Paid (USD)</th><th>Balance Due (USD)</th><th>Status</th></tr></thead>
        <tbody>@forelse($historyAmounts['rows'] as $charge)
            <tr>
                <td class="whitespace-nowrap">{{ $charge['date']?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td><td>{{ $charge['service'] }}</td><td>{{ $charge['reference'] }}</td>
                <td><ul class="space-y-1">@foreach($charge['items'] as $item)<li>{{ $item['name'] }}@if($item['amount'] !== null)<span class="whitespace-nowrap"> · USD {{ $item['amount'] }}</span>@endif</li>@endforeach</ul>
                    @if(!empty($charge['discount']) && (float) $charge['discount'] > 0)<small class="block text-slate-500">Recorded discount: USD {{ $charge['discount'] }}</small>@endif
                    @if(!empty($charge['returns']) && (float) $charge['returns'] > 0)<small class="block text-slate-500">Returns / credits: USD {{ $charge['returns'] }}</small>@endif
                </td>
                <td class="tabular-nums">{{ $charge['amount'] ?? 'Pending billing' }}</td><td class="tabular-nums">{{ $charge['paid'] ?? '—' }}</td><td class="tabular-nums font-semibold">{{ $charge['balance'] ?? '—' }}</td><td>{{ $charge['status'] }}</td>
            </tr>
        @empty<tr><td colspan="8">No laboratory, imaging, pharmacy or other service orders recorded for this admission.</td></tr>@endforelse</tbody>
        <tfoot><tr class="font-bold"><td colspan="4">Recorded services total</td><td>{{ $historyAmounts['charged'] }}</td><td>{{ $historyAmounts['paid'] }}</td><td>{{ $historyAmounts['balance'] }}</td><td></td></tr></tfoot>
    </table></div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 p-4">
        <div><strong>Estimated total payable before admission deposits</strong><small class="block text-slate-500">Service balance due + bed charge estimate. Unbilled requests are excluded.</small></div>
        <strong class="text-xl tabular-nums">{{ $historyAmounts['estimated_total'] !== null ? 'USD '.$historyAmounts['estimated_total'] : 'Needs review' }}</strong>
    </div>
    <p class="mt-2 text-xs text-slate-500">Admission deposits remain separate until applied to a bill. Viewing this history does not post new charges.</p>
</section>
