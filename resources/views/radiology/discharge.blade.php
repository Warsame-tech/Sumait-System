@extends('layouts.app')
@section('title', 'Discharge Approval From Radiology')
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => 'Discharge Approval From Radiology', 'current' => 'discharge', 'navLabel' => 'Radiology pages',
        'note' => 'Inpatients with a Discharge Intimation from the doctor or nurse. Approve when all their radiology tests are finished.'])
    <form class="lb-filter" method="get">
        <label>Patient UHID<input name="uhid" value="{{ $f['uhid'] ?? '' }}" placeholder="Patient UHID" maxlength="50"></label>
        <label>Admission No.<input name="admission_number" value="{{ $f['admission_number'] ?? '' }}" placeholder="Admission No." maxlength="50"></label>
        <label>First Name<input name="name" value="{{ $f['name'] ?? '' }}" placeholder="First Name" maxlength="100"></label>
        <div class="lb-filter-actions"><button class="lb-btn" type="submit">Search</button><a class="lb-btn lb-btn-light" href="{{ route('radiology.discharge') }}">Reset</a></div>
    </form>
    <section class="lb-card">
        <div class="lb-legend"><span class="st-resulted">Initial</span><span class="st-approved">Approved</span><span class="st-cancelled">Cancelled</span></div>
        <div class="lb-scroll"><table class="lb-table">
            <thead><tr><th>Sr. No.</th><th>Patient UHID</th><th>Admission Number</th><th>Patient Name</th><th>Sex/Age</th><th>Ward/Room/Bed No.</th><th>Request By</th><th>Request On</th><th>Open Radiology Tests</th><th>Status</th><th>Options</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php($a = $row['admission'])
                @php($bed = $a->currentBedAssignment)
                <tr class="{{ ['initial' => 'st-resulted', 'approved' => 'st-approved', 'cancelled' => 'st-cancelled'][$row['status']] }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $a->patient->uhid }}</td>
                    <td>{{ $a->admission_number }}</td>
                    <td>{{ $a->patient->full_name }}</td>
                    <td>{{ $a->patient->age_display }} / {{ strtoupper(substr($a->patient->gender ?? '', 0, 1)) }}</td>
                    <td>{{ ucfirst($bed?->room?->room_type ?? '') }} / Room {{ $bed?->room?->room_number ?? '—' }} / {{ $bed?->bed?->bed_number ?? '—' }}</td>
                    <td>{{ $row['requested_by'] }}</td>
                    <td>{{ $row['requested_on']->format('d/m/Y H:i') }}</td>
                    <td>{{ $row['open_tests'] ?: 'None' }}</td>
                    <td>{{ ucfirst($row['status']) }}@if($row['clearance'])<br><small class="lb-note">{{ $row['clearance']->decider?->username }} · {{ $row['clearance']->created_at->timezone(config('app.timezone'))->format('d/m H:i') }}</small>@endif</td>
                    <td style="white-space:nowrap">@if($canApprove)
                        @if($row['status'] !== 'approved')<form method="post" action="{{ route('radiology.discharge.store', $a) }}" style="display:inline">@csrf<input type="hidden" name="status" value="approved"><button class="lb-btn lb-btn-sm lb-btn-ok" type="submit" @disabled($row['open_tests'] > 0) @if($row['open_tests'] > 0) title="Finish or cancel the open radiology tests first" @endif>Approve</button></form>@endif
                        @if($row['status'] === 'approved')<form method="post" action="{{ route('radiology.discharge.store', $a) }}" style="display:inline" onsubmit="return confirm('Cancel the radiology discharge approval?')">@csrf<input type="hidden" name="status" value="cancelled"><button class="lb-btn lb-btn-sm lb-btn-danger" type="submit">Cancel</button></form>@endif
                    @endif</td>
                </tr>
            @empty
                <tr><td colspan="11" class="lb-empty">Record Not Found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>
</div>
@endsection
