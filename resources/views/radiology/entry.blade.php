@extends('layouts.app')
@section('title', 'Report Entry · '.($track->diagnostic_no ?? $order->id))
@push('styles')
<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">
<link rel="stylesheet" href="{{ asset('vendor/summernote/summernote-lite.min.css') }}">
<style>.rd-editor .note-editor{background:#fff;border-radius:8px}.rd-editor textarea{width:100%;min-height:320px;border:1px solid #9aa9b5;border-radius:8px;padding:10px}</style>
@endpush
@php
    $p = $order->patient;
    $doctor = $order->doctor?->employee?->full_name;
    $locked = $track->stage === 'approved' || !$canEdit;
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => 'Report Entry', 'current' => 'entry', 'navLabel' => 'Radiology pages',
        'note' => 'Diagnostic No. '.$track->diagnostic_no.'. Write the findings and impression, then click Save.'])
    <section class="lb-patient" aria-label="Patient">
        <div><b>Patient UHID</b>{{ $p->uhid }}</div>
        <div><b>Patient Details</b>{{ $p->full_name }} | {{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}</div>
        <div><b>Request No. / Diagnostic No.</b>{{ $order->id }} / {{ $track->diagnostic_no }}</div>
        <div><b>Test</b>{{ $order->details['text'] ?? 'Test' }}{{ $test?->group ? ' · '.$test->group->group_name : '' }}</div>
        <div><b>{{ $order->inpatient_admission_id ? 'Admitting Doctor' : 'Doctor' }}</b>{{ $doctor ? 'Dr '.$doctor : '—' }}</div>
        @if(!empty($order->details['request_notes']))<div><b>Doctor's Note</b>{{ $order->details['request_notes'] }}</div>@endif
    </section>
    <form class="lb-card lb-form" method="post" action="{{ route('radiology.entry.store', $order) }}" id="rdReportForm">
        @csrf
        <div class="lb-actions" style="margin-bottom:10px"><a class="lb-btn lb-btn-light" href="{{ route('radiology.entry') }}">Back</a>@if(!$locked)<button class="lb-btn" type="submit">Save</button>@endif</div>
        @if($locked)
            <div class="rd-report">{!! $report !!}</div>
        @else
            <div class="rd-editor"><textarea id="rdReport" name="report" aria-label="Report">{{ old('report', $report) }}</textarea></div>
            <p class="lb-note">The report starts from the test's template (Diagnostic Tests → Template). Bold, lists and tables are kept; pictures are not.</p>
        @endif
    </form>
</div>
@endsection
@push('scripts')
@unless($locked)
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="{{ asset('vendor/summernote/summernote-lite.min.js') }}"></script>
<script>
(() => {
    if (!window.jQuery || !jQuery.fn.summernote) return; // the plain text box still works
    jQuery('#rdReport').summernote({height: 340, disableDragAndDrop: true,
        toolbar: [['style', ['bold', 'italic', 'underline', 'clear']], ['para', ['ul', 'ol', 'paragraph']], ['table', ['table']], ['view', ['undo', 'redo']]],
        callbacks: {onImageUpload: () => alert('Pictures are not supported in reports.')}});
})();
</script>
@endunless
@endpush
