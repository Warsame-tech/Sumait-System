@extends('layouts.app')
@section('title','Admission '.$admission->admission_number)
@push('styles')<link rel="stylesheet" href="{{ asset('css/inpatient.css').'?v='.filemtime(public_path('css/inpatient.css')) }}">@endpush
@section('content')<article class="ipd-print"><div class="ipd-actions ipd-controls"><button type="button" onclick="window.print()">Print / Save PDF</button></div><header><img src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital"><h1>Inpatient Admission Record</h1><p>{{ now()->format('d M Y H:i') }} EAT</p></header>@include('inpatient._current-patient-detail')<div class="ipd-details"><p>Prepared by: {{ auth()->user()->username }}</p><p>Reviewed by: __________________</p><p>Authorized by: __________________</p></div></article>@endsection
