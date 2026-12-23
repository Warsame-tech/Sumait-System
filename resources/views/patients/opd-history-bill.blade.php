@extends('layouts.app')
@section('title', 'OPD Bill')
@section('page_title', 'OPD Bill')
@section('content')
<div class="bill-actions mb-4 flex gap-3">
    <a class="rounded border bg-white px-4 py-2" href="{{ route('patients.history', $patient) }}">Patient History</a>
    <button type="button" onclick="window.print()" class="rounded bg-[var(--theme-button)] px-4 py-2 text-[color:var(--theme-button-text)]">Print Bill</button>
</div>
<article id="patientBill" class="rounded-xl border bg-white p-6 text-black">
    <img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" class="mb-4 h-auto w-48">
    <h1 class="text-xl font-bold">OPD Bill · {{ $bill->reference() }}</h1>
    <p>{{ $patient->full_name }} · UHID {{ $patient->uhid }}</p>
    <p>{{ $bill->bill_date }} · {{ $bill->service_area === 'laboratory' ? 'Laboratory' : 'Imaging' }} · USD</p>
    <table class="mt-5 w-full text-sm">
        <thead><tr class="border-y text-left"><th class="py-2">Service / Visit</th><th>Fee</th><th>Discount</th><th>Net</th></tr></thead>
        <tbody>
            @foreach($lines as $line)
                <tr class="border-b"><td class="py-2">{{ $line->service_name }}<small class="block">{{ $line->consultation_no ?? 'Added service' }} · {{ $line->visit_date ? \Carbon\Carbon::parse($line->visit_date, config('app.timezone'))->timezone('Africa/Mogadishu')->format('d/m/Y') : $bill->bill_date }}</small></td><td>{{ $line->fee }}</td><td>{{ $line->discount_amount ?? '0.00' }}</td><td>{{ \App\Models\Consultation::asMoney(\App\Models\Consultation::asCents($line->fee) - \App\Models\Consultation::asCents($line->discount_amount ?? '0.00')) }}</td></tr>
            @endforeach
        </tbody>
    </table>
    <div class="my-5 text-sm">
        <p>Gross {{ $bill->gross_amount }} · Discount {{ $bill->discount_amount }}</p>
        <p>Net {{ \App\Models\Consultation::asMoney(\App\Models\Consultation::asCents($bill->gross_amount) - \App\Models\Consultation::asCents($bill->discount_amount)) }}</p>
        <p>Paid {{ $bill->paid_amount }} · Outstanding AR {{ \App\Models\Consultation::asMoney($bill->balanceCents()) }}</p>
    </div>
    <h2 class="font-bold">Payment Receipts</h2>
    @forelse($receipts as $receipt)
        <p class="py-1 text-sm">{{ $receipt->entry_date->format('d M Y') }} · {{ $receipt->journal_number }} · USD {{ $receipt->total_debit }}</p>
    @empty
        <p class="text-sm">No payment receipts recorded.</p>
    @endforelse
</article>
<style>
@media print {
    @page { size:A4; margin:15mm; }
    body * { visibility:hidden; }
    #patientBill, #patientBill * { visibility:visible; }
    #patientBill { position:absolute; left:0; top:0; width:100%; border:0; padding:0; border-radius:0; }
    .bill-actions { display:none; }
    tr { break-inside:avoid; } thead { display:table-header-group; }
}
</style>
@endsection
@if(request()->boolean('print'))
@push('scripts')
<script>window.addEventListener('load', () => window.print());</script>
@endpush
@endif
