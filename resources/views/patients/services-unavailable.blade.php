@extends('layouts.app')
@section('title', 'Patient Currently Admitted')
@section('content')
<section class="rounded-xl border border-slate-200 bg-white p-6">
    <h1 class="mb-4 text-xl font-bold">Patient Currently Admitted</h1>
    <p class="mb-3 font-semibold">{{ $patient->uhid }} · {{ $patient->full_name }}</p>
    <p role="alert" class="mb-6 rounded-lg border border-amber-200 bg-amber-50 p-4 text-amber-900">Active admission: {{ $admission->admission_number }}. Consultation and OPD Services are unavailable until this inpatient admission ends.</p>
    <div class="flex flex-wrap gap-3">
        <a href="{{ route('patients.index') }}" class="rounded-lg border border-slate-300 px-4 py-2">Back to Patients</a>
        <a href="{{ route('patients.history', $patient) }}" class="rounded-lg border border-slate-300 px-4 py-2">Patient History</a>
        @if(app(\App\Services\PermissionService::class)->can(auth()->user(), 'inpatient.current.index'))
            <a href="{{ route('inpatient.current.index') }}" class="rounded-lg bg-[var(--theme-primary)] px-4 py-2 text-[var(--theme-primary-text)]">Current Inpatients</a>
        @endif
    </div>
</section>
@endsection
