@extends('layouts.app')
@section('title', 'Patient Admission')
@section('content')
<section class="rounded-xl border border-slate-200 bg-white p-6">
    <h1 class="mb-4 text-xl font-bold">Patient Admission</h1>
    <p role="alert" class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-red-800">{{ $message }}</p>
    <a href="{{ route('patients.index') }}" class="rounded-lg bg-[var(--theme-primary)] px-4 py-2 text-[var(--theme-primary-text)]">Back to Patients</a>
</section>
@endsection
