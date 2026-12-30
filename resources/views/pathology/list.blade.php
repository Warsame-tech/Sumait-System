@extends('layouts.app')
@section('title', \App\Services\Pathology\LabWorkflow::PAGES[$page])
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@php
    $stages = \App\Models\LabOrderTrack::STAGES;
    $legend = ['collection' => ['pending', 'rejected'], 'accept' => ['collected'], 'results' => ['accepted', 'resulted'], 'approve' => ['resulted', 'approved'],
        'reports' => ['pending', 'accepted', 'resulted', 'approved'], 'cancel' => ['pending', 'collected', 'accepted', 'resulted']][$page];
    $notes = ['collection' => 'Tests waiting for a sample. Click the patient to collect.', 'accept' => 'Samples collected. Accept them for testing, or reject (they go back to Sample Collection).',
        'results' => 'Accepted samples. Click the patient to enter the results.', 'approve' => 'Entered results. Tick and click Approve; the doctor then sees the result.',
        'reports' => 'Tick approved tests and click Print.', 'cancel' => 'Cancel a test that should not be done. Tests billed at OPD are cancelled from the OPD bill.'];
    $names = fn ($row) => $row['orders']->map(fn ($o) => $o->details['text'] ?? 'Test');
    $fmt = fn ($d) => $d?->timezone(config('app.timezone'))->format('d/m/Y H:i');
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => \App\Services\Pathology\LabWorkflow::PAGES[$page], 'current' => $page, 'note' => $notes[$page]])

    <form class="lb-filter" method="get">
        <label>UHID<input name="uhid" value="{{ $f['uhid'] ?? '' }}" placeholder="UHID" maxlength="50"></label>
        <label>First Name<input name="name" value="{{ $f['name'] ?? '' }}" placeholder="First Name" maxlength="100"></label>
        <label>Pathology Group<select name="group_id"><option value="">Select Group</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected(($f['group_id'] ?? '') == $g->id)>{{ $g->group_name }}</option>@endforeach</select></label>
        <label>Test Name<select name="test_id"><option value="">Select Test Name</option>@foreach($tests as $t)<option value="{{ $t->id }}" @selected(($f['test_id'] ?? '') == $t->id)>{{ $t->test_name }}</option>@endforeach</select></label>
        <label>Date (From)<input type="date" name="from" value="{{ $f['from'] }}"></label>
        <label>Date (To)<input type="date" name="to" value="{{ $f['to'] }}"></label>
        @if($page !== 'collection')<label>Sample No.<input name="sample_no" value="{{ $f['sample_no'] ?? '' }}" placeholder="Sample Number" maxlength="30"></label>@endif
        <label>Patient Type<select name="type"><option value="">Patient Type</option><option value="opd" @selected(($f['type'] ?? '') === 'opd')>OPD</option><option value="ipd" @selected(($f['type'] ?? '') === 'ipd')>IPD</option></select></label>
        <div class="lb-filter-actions"><button class="lb-btn" type="submit">Search</button><a class="lb-btn lb-btn-light" href="{{ route('pathology.'.$page) }}">Reset</a></div>
    </form>

    <section class="lb-card">
        <div class="lb-legend">@foreach($legend as $s)<span class="st-{{ $s }}">{{ $stages[$s] }}</span>@endforeach</div>

        @if($page === 'approve')
        <form id="lbApprove" method="post" action="{{ route('pathology.approve.store') }}">@csrf</form>
        @if($canApprove)<div class="lb-actions" style="margin-bottom:8px"><button class="lb-btn lb-btn-ok" type="submit" form="lbApprove">Approve</button></div>@endif
        @elseif($page === 'reports')
        <form id="lbPrint" method="get" action="{{ route('pathology.reports.print') }}" target="_blank"></form>
        <div class="lb-actions" style="margin-bottom:8px"><button class="lb-btn" type="submit" form="lbPrint">Print</button></div>
        @endif

        <div class="lb-scroll"><table class="lb-table">
            <thead><tr>
                <th>Sr. No.</th><th>Request No.</th><th>UHID</th><th>Patient Name</th><th>Patient Type</th><th>Test Name</th>
                @switch($page)
                    @case('collection')<th>Request Date</th><th>Rejection Reasons</th><th></th>@break
                    @case('accept')<th>Sample No.</th><th>Collection Date</th><th>Location</th><th>Action</th>@break
                    @case('results')<th>Sample No.</th><th>Collection Date</th><th></th>@break
                    @case('approve')<th>Sample No.</th><th>Result Date</th><th>Technician</th><th>Doctor</th><th><label><input type="checkbox" data-all="samples[]" form="lbApprove"> All</label></th>@break
                    @case('reports')<th>Sample No.</th><th>Location</th><th>Request Date</th><th><label><input type="checkbox" data-all="orders[]"> All</label></th>@break
                    @case('cancel')<th>Stage</th><th>Request Date</th><th>Action</th>@break
                @endswitch
            </tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php($p = $row['patient'])
                <tr class="st-{{ $row['stage'] }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $row['request_no'] }}</td>
                    <td>@if($page === 'collection')<a class="lb-link" href="{{ route('pathology.collection.form', $row['order']) }}">{{ $p->uhid }}</a>@elseif($page === 'results' && $row['sample_no'])<a class="lb-link" href="{{ route('pathology.results.form', $row['sample_no']) }}">{{ $p->uhid }}</a>@else{{ $p->uhid }}@endif</td>
                    <td>@if($page === 'collection')<a class="lb-link" href="{{ route('pathology.collection.form', $row['order']) }}">{{ $p->full_name }}</a>@elseif($page === 'results' && $row['sample_no'])<a class="lb-link" href="{{ route('pathology.results.form', $row['sample_no']) }}">{{ $p->full_name }}</a>@else{{ $p->full_name }}@endif</td>
                    <td>{{ $row['type'] }}</td>
                    <td>
                        @if($page === 'reports')
                            <ol>@foreach($row['orders'] as $o)<li>@if(($o->labTrack?->stage) === 'approved')<label><input type="checkbox" name="orders[]" value="{{ $o->id }}" form="lbPrint"> {{ $o->details['text'] ?? 'Test' }}</label>@else{{ $o->details['text'] ?? 'Test' }} <small class="lb-note">({{ $stages[$o->labTrack?->stage ?? 'pending'] }})</small>@endif</li>@endforeach</ol>
                        @else
                            <ol>@foreach($row['orders'] as $o)<li>{{ $o->details['text'] ?? 'Test' }}
                                @if($page === 'approve' && $o->labTrack?->results)<br><small class="lb-note">@foreach($o->labTrack->results as $r){{ $r['name'] }}: <b class="lb-flag-{{ $r['flag'] }}">{{ $r['value'] }}{{ $r['flag'] ? ' '.$r['flag'] : '' }}</b>{{ $r['unit'] ? ' '.$r['unit'] : '' }}{{ !$loop->last ? ' · ' : '' }}@endforeach</small>@endif
                            </li>@endforeach</ol>
                        @endif
                    </td>
                    @switch($page)
                        @case('collection')
                            <td>{{ $row['date']->format('d/m/Y') }}</td>
                            <td>@foreach($row['rejections'] as $reason)<div>{{ $reason }}</div>@endforeach</td>
                            <td><a class="lb-btn lb-btn-sm" href="{{ route('pathology.collection.form', $row['order']) }}">Collect</a></td>
                            @break
                        @case('accept')
                            <td>{{ $row['sample_no'] }}</td><td>{{ $fmt($row['track']?->collected_at) }}</td><td>{{ $row['location'] }}</td>
                            <td style="white-space:nowrap">@if($canEdit)
                                <button type="button" class="lb-btn lb-btn-sm lb-btn-danger" data-dialog="lbReject" data-sample="{{ $row['sample_no'] }}">✖ Reject</button>
                                <form method="post" action="{{ route('pathology.accept.store') }}" style="display:inline">@csrf<input type="hidden" name="sample_no" value="{{ $row['sample_no'] }}"><input type="hidden" name="decision" value="accept"><button class="lb-btn lb-btn-sm lb-btn-ok" type="submit">✔ Accept</button></form>
                            @endif</td>
                            @break
                        @case('results')
                            <td>{{ $row['sample_no'] }}</td><td>{{ $fmt($row['track']?->collected_at) }}</td>
                            <td>@if($row['sample_no'])<a class="lb-btn lb-btn-sm" href="{{ route('pathology.results.form', $row['sample_no']) }}">{{ $row['stage'] === 'resulted' ? 'Edit Result' : 'Enter Result' }}</a>@endif</td>
                            @break
                        @case('approve')
                            <td>{{ $row['sample_no'] }}</td><td>{{ $fmt($row['track']?->result_at) }}</td><td>{{ $row['track']?->technician?->username ?? '—' }}</td>
                            <td>@if($row['stage'] === 'resulted' && $canEdit)<button type="button" class="lb-btn lb-btn-sm" data-dialog="lbAdvice" data-sample="{{ $row['sample_no'] }}" data-advice="{{ $row['track']?->doctor_advice }}">✎ Advise</button>@endif
                                @if($row['track']?->doctor_advice)<br><small class="lb-note">{{ $row['track']->doctor_advice }}</small>@endif</td>
                            <td>@if($row['stage'] === 'resulted')<input type="checkbox" name="samples[]" value="{{ $row['sample_no'] }}" form="lbApprove" aria-label="Approve sample {{ $row['sample_no'] }}">@else<small class="lb-note">Approved</small>@endif</td>
                            @break
                        @case('reports')
                            <td>{{ $row['sample_no'] ?? '—' }}</td><td>{{ $row['location'] }}</td><td>{{ $row['date']->format('d/m/Y') }}</td><td></td>
                            @break
                        @case('cancel')
                            <td>{{ $stages[$row['stage']] }}</td><td>{{ $row['date']->format('d/m/Y H:i') }}</td>
                            <td>@if($canEdit)<button type="button" class="lb-btn lb-btn-sm lb-btn-danger" data-dialog="lbCancel" data-action="{{ route('pathology.cancel.store', $row['order']) }}">Cancel Test</button>@endif</td>
                            @break
                    @endswitch
                </tr>
            @empty
                <tr><td colspan="12" class="lb-empty">Nothing here for these filters.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </section>

    @if($page === 'accept')
    <dialog class="lb-dialog" id="lbReject" aria-labelledby="lbRejectTitle">
        <header><h2 id="lbRejectTitle">Reject Sample</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form method="post" action="{{ route('pathology.accept.store') }}">@csrf
            <input type="hidden" name="sample_no" data-field="sample"><input type="hidden" name="decision" value="reject">
            <label>Rejection reason<textarea name="reason" rows="3" required minlength="3" placeholder="e.g. Haemolysed sample, not enough sample"></textarea></label>
            <div class="lb-actions"><button type="button" class="lb-btn lb-btn-light" data-close>Close</button><button class="lb-btn lb-btn-danger" type="submit">Reject</button></div>
        </form>
    </dialog>
    @elseif($page === 'approve')
    <dialog class="lb-dialog" id="lbAdvice" aria-labelledby="lbAdviceTitle">
        <header><h2 id="lbAdviceTitle">Doctor Advice</h2><button type="button" data-close aria-label="Close">×</button></header>
        <form method="post" action="{{ route('pathology.approve.advice') }}">@csrf
            <input type="hidden" name="sample_no" data-field="sample">
            <label>Advice (printed on the report)<textarea name="advice" rows="4" maxlength="2000" data-field="advice"></textarea></label>
            <div class="lb-actions"><button type="button" class="lb-btn lb-btn-light" data-close>Close</button><button class="lb-btn" type="submit">Save Advice</button></div>
        </form>
    </dialog>
    @elseif($page === 'cancel')
    <dialog class="lb-dialog" id="lbCancel" aria-labelledby="lbCancelTitle">
        <header><h2 id="lbCancelTitle">Cancel Lab Request</h2><button type="button" data-close aria-label="Close">×</button></header>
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
        d.querySelectorAll('[data-field]').forEach((el) => {
            const v = b.dataset[el.dataset.field] ?? '';
            if (el.tagName === 'FORM') el.action = v; else el.value = v;
        });
        d.showModal();
    }));
    document.querySelectorAll('dialog [data-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
    document.querySelectorAll('[data-all]').forEach((all) => all.addEventListener('change', () => {
        document.querySelectorAll('input[name="' + all.dataset.all + '"]').forEach((c) => { if (c !== all) c.checked = all.checked; });
    }));
})();
</script>
@endpush
