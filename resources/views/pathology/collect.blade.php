@extends('layouts.app')
@section('title', 'Sample Collection')
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@php
    $p = $order->patient;
    $doctor = $order->doctor?->employee?->full_name;
    $byGroup = $orders->groupBy(fn ($o) => $lab->test($o)?->pathologyGroup?->group_name ?? 'Other');
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => 'Sample Collection', 'current' => 'collection', 'note' => 'Tick the tests collected, choose the sample type, then click Done.'])
    <section class="lb-patient" aria-label="Patient">
        <div><b>Patient UHID</b>{{ $p->uhid }}</div>
        <div><b>Patient Details</b>{{ $p->full_name }} | {{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}</div>
        <div><b>Request No.</b>{{ $orders->first()->id }} · {{ $order->inpatient_admission_id ? 'IPD' : 'OPD' }}</div>
        <div><b>{{ $order->inpatient_admission_id ? 'Admitting Doctor' : 'Doctor' }}</b>{{ $doctor ? 'Dr '.$doctor : '—' }}</div>
    </section>
    <form class="lb-card lb-form" method="post" action="{{ route('pathology.collection.store', $order) }}">
        @csrf
        <div class="lb-actions" style="margin-bottom:8px"><a class="lb-btn lb-btn-light" href="{{ route('pathology.collection') }}">Back</a>@if($canCreate)<button class="lb-btn" type="submit">Done</button>@endif</div>
        <div class="lb-scroll"><table class="lb-table">
            <thead><tr><th style="width:34px"></th><th>Test Name</th><th>Sample Type</th><th>Sample Size</th><th>Injection</th><th>Container</th></tr></thead>
            <tbody>
            @foreach($byGroup as $group => $items)
                <tr class="lb-group-row"><td colspan="6">{{ strtoupper($group) }}</td></tr>
                @foreach($items as $o)
                    @php($test = $lab->test($o))
                    @php($old = old('orders.'.$o->id, []))
                    <tr>
                        <td><input type="checkbox" name="orders[{{ $o->id }}][selected]" value="1" @checked($old ? !empty($old['selected']) : true) aria-label="Collect {{ $o->details['text'] ?? 'test' }}"></td>
                        <td>{{ $o->details['text'] ?? 'Test' }}@if($o->labTrack?->rejection_reason)<br><small class="lb-note">Rejected before: {{ $o->labTrack->rejection_reason }}</small>@endif</td>
                        <td><select name="orders[{{ $o->id }}][lab_sample_id]" required>@foreach($samples as $s)<option value="{{ $s->id }}" @selected(($old['lab_sample_id'] ?? $test?->lab_sample_id) == $s->id)>{{ $s->sample_name }}</option>@endforeach</select></td>
                        <td><input name="orders[{{ $o->id }}][sample_size]" value="{{ $old['sample_size'] ?? '' }}" maxlength="50" placeholder="e.g. 3 ml"></td>
                        <td><select name="orders[{{ $o->id }}][lab_injection_id]"><option value="">Select Injection</option>@foreach($injections as $i)<option value="{{ $i->id }}" @selected(($old['lab_injection_id'] ?? '') == $i->id)>{{ $i->name }}</option>@endforeach</select></td>
                        <td><select name="orders[{{ $o->id }}][lab_container_id]"><option value="">Select Container</option>@foreach($containers as $c)<option value="{{ $c->id }}" @selected(($old['lab_container_id'] ?? '') == $c->id)>{{ $c->name }}</option>@endforeach</select></td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table></div>
        <p class="lb-note">Each Pathology Group gets its own sample number (for example CH2600001 for Biochemistry).</p>
    </form>
</div>
@endsection
