@extends('layouts.app')
@section('title', \App\Services\Radiology\RadiologyWorkflow::PAGES[$page])
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@php
    $stages = \App\Models\RadiologyOrderTrack::STAGES;
    $legend = ['confirm' => ['initial'], 'entry' => ['confirmed', 'resulted'], 'approve' => ['resulted', 'approved'],
        'print' => ['initial', 'confirmed', 'resulted', 'approved'], 'cancel' => ['initial', 'confirmed', 'resulted']][$page];
    $notes = ['confirm' => 'New imaging requests. Tick them and click Confirm Request; each test gets a Diagnostic No.',
        'entry' => 'Confirmed requests. Click the patient to write the report.', 'approve' => 'Written reports. Tick and click Approve; the doctor then sees the report.',
        'print' => 'Tick approved tests and click Print.', 'cancel' => 'Cancel a test that should not be done. Tests billed at OPD are cancelled from the OPD bill.'];
    $fmt = fn ($d) => $d?->timezone(config('app.timezone'))->format('d/m/Y H:i');
    $showDiagNo = !in_array($page, ['confirm', 'cancel'], true);
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => \App\Services\Radiology\RadiologyWorkflow::PAGES[$page], 'current' => $page, 'note' => $notes[$page], 'navLabel' => 'Radiology pages'])

    <form class="lb-filter" method="get">
        <label>UHID<input name="uhid" value="{{ $f['uhid'] ?? '' }}" placeholder="UHID" maxlength="50"></label>
        <label>Patient First Name<input name="name" value="{{ $f['name'] ?? '' }}" placeholder="Patient First Name" maxlength="100"></label>
        <label>Diagnostic Group<select name="group_id"><option value="">Select Group</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected(($f['group_id'] ?? '') == $g->id)>{{ $g->group_name }}</option>@endforeach</select></label>
        <label>Test Name<select name="test_id"><option value="">Select Test Name</option>@foreach($tests as $t)<option value="{{ $t->id }}" @selected(($f['test_id'] ?? '') == $t->id)>{{ $t->test_name }}</option>@endforeach</select></label>
        <label>Date (From)<input type="date" name="from" value="{{ $f['from'] }}"></label>
        <label>Date (To)<input type="date" name="to" value="{{ $f['to'] }}"></label>
        @if($showDiagNo)<label>Diagnostic No.<input name="diagnostic_no" value="{{ $f['diagnostic_no'] ?? '' }}" placeholder="Diagnostic No." maxlength="30"></label>@endif
        <label>Patient Type<select name="type"><option value="">Patient Type</option><option value="opd" @selected(($f['type'] ?? '') === 'opd')>OPD</option><option value="ipd" @selected(($f['type'] ?? '') === 'ipd')>IPD</option></select></label>
        <div class="lb-filter-actions"><button class="lb-btn" type="submit">Search</button><a class="lb-btn lb-btn-light" href="{{ route('radiology.'.$page) }}">Reset</a></div>
    </form>

    <section class="lb-card">
        <div class="lb-legend">@foreach($legend as $s)<span class="st-{{ $s }}">{{ $stages[$s] }}</span>@endforeach<span class="st-emergency">Emergency</span></div>

        @if($page === 'confirm')
        <form id="rdConfirm" method="post" action="{{ route('radiology.confirm.store') }}">@csrf</form>
        @if($canCreate)<div class="lb-actions" style="margin-bottom:8px"><button class="lb-btn" type="submit" form="rdConfirm">Confirm Request</button></div>@endif
        @elseif($page === 'approve')
        <form id="rdApprove" method="post" action="{{ route('radiology.approve.store') }}">@csrf</form>
        @if($canApprove)<div class="lb-actions" style="margin-bottom:8px"><button class="lb-btn lb-btn-ok" type="submit" form="rdApprove">Approve</button></div>@endif
        @elseif($page === 'print')
        <form id="rdPrint" method="get" action="{{ route('radiology.print.report') }}" target="_blank"></form>
        <div class="lb-actions" style="margin-bottom:8px"><button class="lb-btn" type="submit" form="rdPrint">Print</button></div>
        @endif

        <div class="lb-scroll"><table class="lb-table">
            <thead><tr>
                <th>Sr. No.</th><th>Request No.</th><th>UHID</th><th>Patient Detail</th><th>Patient Type</th><th>Test Name</th>
                @if($showDiagNo)<th>Diagnostic No.</th>@endif
                @switch($page)
                    @case('confirm')<th>Request Date</th><th>@if($canCreate)<label><input type="checkbox" data-all="orders[]" form="rdConfirm"> All</label>@endif</th>@break
                    @case('entry')<th>Confirmed On</th><th></th>@break
                    @case('approve')<th>Report Date</th><th>Reported By</th><th><label><input type="checkbox" data-all="orders[]" form="rdApprove"> All</label></th>@break
                    @case('print')<th>Location</th><th>Request Date</th><th><label><input type="checkbox" data-all="orders[]" form="rdPrint"> All</label></th>@break
                    @case('cancel')<th>Location</th><th>Stage</th><th>Request Date</th><th>Action</th>@break
                @endswitch
            </tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php($p = $row['patient'])
                @php($open = $page === 'entry' ? route('radiology.entry.form', $row['order']) : null)
                <tr class="{{ $row['emergency'] && !in_array($row['stage'], ['approved'], true) ? 'st-emergency is-emergency' : 'st-'.$row['stage'] }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['request_no'] }}</td>
                    <td>@if($open)<a class="lb-link" href="{{ $open }}">{{ $p->uhid }}</a>@else{{ $p->uhid }}@endif</td>
                    <td>@if($open)<a class="lb-link" href="{{ $open }}">{{ $p->full_name }}</a>@else{{ $p->full_name }}@endif
                        <br><small class="lb-note">{{ $p->age_display }} / {{ ucfirst($p->gender ?? '') }}@if($row['emergency']) · <b style="color:#b42335">Emergency</b>@endif</small></td>
                    <td>{{ $row['type'] }}</td>
                    <td><ol><li>{{ $row['test'] }}</li></ol></td>
                    @if($showDiagNo)<td>{{ $row['diagnostic_no'] ?? '' }}</td>@endif
                    @switch($page)
                        @case('confirm')
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>@if($canCreate)<input type="checkbox" name="orders[]" value="{{ $row['order']->id }}" form="rdConfirm" aria-label="Confirm request {{ $row['request_no'] }}">@endif</td>
                            @break
                        @case('entry')
                            <td>{{ $fmt($row['track']?->confirmed_at) }}</td>
                            <td><a class="lb-btn lb-btn-sm" href="{{ $open }}">{{ $row['stage'] === 'resulted' ? 'Edit Report' : 'Enter Report' }}</a></td>
                            @break
                        @case('approve')
                            <td>{{ $fmt($row['track']?->result_at) }}</td><td>{{ $row['track']?->reporter?->username ?? '—' }}</td>
                            <td>@if($row['stage'] === 'resulted')<input type="checkbox" name="orders[]" value="{{ $row['order']->id }}" form="rdApprove" aria-label="Approve report {{ $row['request_no'] }}">@else<small class="lb-note">Approved</small>@endif</td>
                            @break
                        @case('print')
                            <td>{{ $row['location'] }}</td><td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>@if($row['stage'] === 'approved')<input type="checkbox" name="orders[]" value="{{ $row['order']->id }}" form="rdPrint" aria-label="Print report {{ $row['request_no'] }}">@else<small class="lb-note">{{ $stages[$row['stage']] }}</small>@endif</td>
                            @break
                        @case('cancel')
                            <td>{{ $row['location'] }}</td><td>{{ $stages[$row['stage']] }}</td><td>{{ $row['date']->format('d/m/Y H:i') }}</td>
                            <td>@if($canEdit)<button type="button" class="lb-btn lb-btn-sm lb-btn-danger" data-dialog="rdCancel" data-action="{{ route('radiology.cancel.store', $row['order']) }}">✖ Cancel</button>@endif</td>
                            @break
                    @endswitch
                </tr>
            @empty
                <tr><td colspan="12" class="lb-empty">Record Not Found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    @if($page === 'cancel')
    <dialog class="lb-dialog" id="rdCancel" aria-labelledby="rdCancelTitle">
        <header><h2 id="rdCancelTitle">Cancel Diagnostic Request</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form method="post" data-field="action">@csrf
            <label>Reason<textarea name="reason" rows="3" required minlength="3" placeholder="Why is this test cancelled?"></textarea></label>
            <div class="lb-actions"><button type="button" class="lb-btn lb-btn-light" data-close>Close</button><button class="lb-btn lb-btn-danger" type="submit">Cancel Test</button></div>
        </form>
    </dialog>
    @endif
</div>
@endsection
@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-dialog]').forEach((b) => b.addEventListener('click', () => {
        const d = document.getElementById(b.dataset.dialog); if (!d) return;
        d.querySelectorAll('[data-field]').forEach((el) => { const v = b.dataset[el.dataset.field] ?? ''; if (el.tagName === 'FORM') el.action = v; else el.value = v; });
        d.showModal();
    }));
    document.querySelectorAll('dialog [data-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
    document.querySelectorAll('[data-all]').forEach((all) => all.addEventListener('change', () => {
        document.querySelectorAll('input[name="' + all.dataset.all + '"]').forEach((c) => { if (c !== all) c.checked = all.checked; });
    }));
})();
</script>
@endpush
