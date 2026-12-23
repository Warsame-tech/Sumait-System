@extends('layouts.app')
@section('title', 'Consultation Transaction')
@section('content')
<style>@media print { aside, header, footer, .print\:hidden { display:none!important } body { background:white!important } body > div > div { margin-left:0!important } main { padding:0!important } }</style>
<div class="mx-auto max-w-4xl space-y-5">
    <div class="flex justify-between gap-3 print:hidden">
        <a href="{{ route('consultations.receivables') }}" class="rounded-lg border px-4 py-2">Unpaid Consultations</a>
        <a href="{{ route('patients.index') }}" class="rounded-lg border px-4 py-2">Back to Patients</a>
        <button type="button" onclick="window.print()" class="rounded-lg bg-[var(--theme-secondary)] px-4 py-2 text-white">Print transaction / receipt</button>
    </div>
    <article class="rounded-xl border bg-white p-6 space-y-5">
        <div style="text-align:center;margin-bottom:14px;break-inside:avoid"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="200" height="83" style="display:block;width:200px;height:auto;margin:0 auto 10px"><div style="display:flex;justify-content:space-between;gap:16px;font-size:12px;font-weight:bold"><span>DR. SUMAIT HOSPITAL</span><span>ISBITAALKA DR. SUMAIT</span></div></div>
        <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Consultation Transaction</h1>
        <p><strong>{{ $consultation->consultation_no }}</strong> · {{ $consultation->consultation_date->format('d M Y H:i') }}</p>
        <p>Patient: {{ $consultation->patient->full_name }} · {{ $consultation->patient->uhid }}<br>Doctor: {{ $consultation->doctor->employee->full_name }}</p>
        <p><strong>Collection: Consultation</strong><br>Payment status: {{ $paymentStatus }}</p>
        <dl class="grid grid-cols-2 gap-3 border-y py-4">
            <dt>Consultation fee (USD)</dt><dd>{{ $consultation->consultation_fee }}</dd>
            <dt>Approved discount (USD)</dt><dd>{{ $consultation->discount_amount }}</dd>
            <dt>Final charge (USD)</dt><dd>{{ $consultation->final_charge }}</dd>
            <dt>Collected (USD)</dt><dd>{{ $paid }}</dd>
            <dt>Accounts receivable (USD)</dt><dd>{{ $balance }}</dd>
        </dl>
        @foreach($journals as $journal)
            <section class="space-y-2">
                <h2 class="font-bold">{{ $journal->source_type === 'consultation_receipt' ? 'Payment receipt' : 'Consultation charge' }} · {{ $journal->journal_number }}</h2>
                <p>{{ $journal->entry_date->format('d M Y') }} · Posted · USD {{ $journal->total_debit }}</p>
                <table class="w-full text-sm"><thead><tr class="text-left"><th>Account</th><th>Debit (USD)</th><th>Credit (USD)</th></tr></thead><tbody>
                @foreach($journal->lines as $line)
                    <tr><td class="py-2">{{ $line->account->display_name }}</td><td>{{ $line->debit }}</td><td>{{ $line->credit }}</td></tr>
                @endforeach
                </tbody></table>
            </section>
        @endforeach
        @if($balance !== '0.00')<p>The unpaid balance remains on the patient accounts receivable account.</p>@endif
        <p class="text-sm text-slate-500">Registered by {{ $consultation->registeredBy?->name }}</p>
    </article>
</div>
@endsection
@if(request()->boolean('print'))
@push('scripts')
<script>window.addEventListener('load', () => window.print());</script>
@endpush
@endif
