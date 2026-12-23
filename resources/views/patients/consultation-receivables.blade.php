@extends('layouts.app')
@section('title', 'Unpaid Consultations')
@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Unpaid Consultations</h1><p class="mt-1 text-sm text-slate-500">Patients with unpaid or partially collected consultation charges. Oldest visits appear first.</p></div>
        <a href="{{ route('patients.index') }}" class="rounded-lg border bg-white px-4 py-2">Back to Patients</a>
    </div>
    <form method="get" class="flex flex-wrap gap-3 rounded-xl border bg-white p-4">
        <label for="receivablesSearch" class="self-center text-sm font-semibold">Search patient or consultation</label>
        <input id="receivablesSearch" name="search" value="{{ $search }}" maxlength="100" placeholder="Name, UHID, mobile or consultation number" class="min-w-72 flex-1 rounded-lg border px-3 py-2">
        <button class="rounded-lg bg-[var(--theme-secondary)] px-4 py-2 text-white">Search</button>
        <a href="{{ route('consultations.receivables') }}" class="rounded-lg border px-4 py-2">Reset</a>
    </form>
    <p class="text-sm text-slate-600">{{ $consultations->total() }} consultation(s) with an outstanding balance · Collection: Consultation · USD</p>
    <div class="overflow-x-auto rounded-xl border bg-white">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50"><tr><th class="p-3">Patient / UHID</th><th class="p-3">Mobile</th><th class="p-3">Consultation / Date</th><th class="p-3">Doctor</th><th class="p-3">Charge</th><th class="p-3">Collected</th><th class="p-3">Amount to pay</th><th class="p-3">Status</th><th class="p-3">Details</th></tr></thead>
            <tbody>
                @forelse($consultations as $consultation)
                    <tr class="border-t"><td class="p-3 font-semibold">{{ $consultation->patient->full_name }}<br><span class="text-xs text-slate-500">{{ $consultation->patient->uhid }}</span></td>
                        <td class="p-3">{{ $consultation->patient->mobile_number }}</td>
                        <td class="p-3">{{ $consultation->consultation_no }}<br>{{ $consultation->consultation_date->format('d M Y H:i') }}</td>
                        <td class="p-3">{{ $consultation->doctor->employee->full_name }}</td>
                        <td class="p-3">{{ $consultation->final_charge }}</td><td class="p-3">{{ $consultation->collected_amount }}</td>
                        <td class="p-3 font-bold text-red-700">{{ $consultation->amount_due }}</td>
                        <td class="p-3">{{ $consultation->collected_amount === '0.00' ? 'Unpaid' : 'Partially collected' }}</td>
                        <td class="p-3"><a class="font-semibold text-[color:var(--theme-secondary-ink)] underline" href="{{ route('consultations.transaction', $consultation) }}">View transaction</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="p-6 text-center text-slate-500">No outstanding consultation balances found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $consultations->links() }}
</div>
@endsection
