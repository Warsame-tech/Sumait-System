@extends('layouts.app')
@section('title', 'Result Entry · '.$sample)
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@php
    $first = $sheets->first()['order'];
    $p = $first->patient;
    $doctor = $first->doctor?->employee?->full_name;
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => 'Result Entry', 'current' => 'results', 'note' => 'Sample '.$sample.'. Enter each value and click Save. Tick Hold Test to leave a test for later.'])
    <section class="lb-patient" aria-label="Patient">
        <div><b>Patient UHID</b>{{ $p->uhid }}</div>
        <div><b>Patient Details</b>{{ $p->full_name }} | {{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}</div>
        <div><b>Request No. / Sample No.</b>{{ $first->id }} / {{ $sample }}</div>
        <div><b>{{ $first->inpatient_admission_id ? 'Admitting Doctor' : 'Doctor' }}</b>{{ $doctor ? 'Dr '.$doctor : '—' }}</div>
    </section>
    <form class="lb-card lb-form" method="post" action="{{ route('pathology.results.store', $sample) }}">
        @csrf
        <div class="lb-actions" style="margin-bottom:8px"><a class="lb-btn lb-btn-light" href="{{ route('pathology.results') }}">Back</a>@if($canEdit)<button class="lb-btn" type="submit">Save</button>@endif</div>
        <div class="lb-scroll"><table class="lb-table">
            <thead><tr><th>Parameter</th><th>Hold Test</th><th>Value</th><th>Flag</th><th>Msr. Unit</th><th>Normal Range</th></tr></thead>
            <tbody>
            @foreach($sheets as $sheet)
                @php($oid = $sheet['order']->id)
                @php($locked = $sheet['track']->stage === 'approved')
                <tr class="lb-group-row"><td colspan="6">{{ $sheet['order']->details['text'] ?? 'Test' }} @if($locked)<small class="lb-note">(approved)</small>@endif</td></tr>
                @foreach($sheet['rows'] as $row)
                    <tr>
                        <td style="padding-left:20px">{{ $row['name'] }}@if($row['required'])<span aria-hidden="true" style="color:#b42335"> *</span>@endif</td>
                        <td>@if($loop->first && !$locked)<input type="checkbox" name="hold[{{ $oid }}]" value="1" @checked(old('hold.'.$oid)) aria-label="Hold {{ $sheet['order']->details['text'] ?? 'test' }}">@endif</td>
                        <td><input name="values[{{ $oid }}][{{ $row['key'] }}]" value="{{ old('values.'.$oid.'.'.$row['key'], $row['value']) }}" maxlength="1000" @disabled($locked) aria-label="{{ $row['name'] }} value"
                            data-low="{{ $row['low'] }}" data-high="{{ $row['high'] }}"></td>
                        <td class="lb-flag-cell" aria-live="polite"></td>
                        <td>{{ $row['unit'] ?? '—' }}</td>
                        <td>{{ $row['range'] ?? '—' }}</td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table></div>
        <p class="lb-note">Values outside the normal range are marked H (high) or L (low) on the report.</p>
    </form>
</div>
@endsection
@push('scripts')
<script>
(() => {
    // Show H / L next to each value as it is typed (the server sets the same flag on Save).
    const flag = (input) => {
        const cell = input.closest('td').nextElementSibling, v = input.value.trim(), low = input.dataset.low, high = input.dataset.high;
        let f = '';
        if (v !== '' && !isNaN(v)) { if (low !== '' && +v < +low) f = 'L'; if (high !== '' && +v > +high) f = 'H'; }
        cell.textContent = f;
    };
    document.querySelectorAll('input[data-low]').forEach((i) => { flag(i); i.addEventListener('input', () => flag(i)); });
})();
</script>
@endpush
