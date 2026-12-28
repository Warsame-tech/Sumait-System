@extends('layouts.app')
@section('title', $pageTitle)
@include('nursing._assets')
@section('content')
<main class="ns-page">
    <header class="ns-heading"><div><span class="ns-eyebrow">Inpatient care</span><h1>{{ $pageTitle }}</h1></div><div class="ns-actions">@if($can('access'))<a class="ns-button ns-secondary" href="{{ route('nursing.access.index') }}">Room Access</a>@endif<a class="ns-button" href="#nsPatientSearch">Search Patient</a></div></header>
    @include('nursing._alerts')
    @if($rooms->isEmpty())<div class="ns-alert ns-warning">No rooms are assigned to your nursing account. Ask an authorized administrator to configure Nursing → Room Access and Group Permissions.</div>@endif
    <section class="ns-ward-grid" aria-label="Room occupancy by type">
        @foreach($cards as $card)
        @php($total = max(1,$card['total']))
        @php($available = ($card['counts']['available'] ?? 0) * 100 / $total)
        @php($occupied = $available + ($card['counts']['occupied'] ?? 0) * 100 / $total)
        @php($notice = $occupied + ($card['counts']['discharge_notice'] ?? 0) * 100 / $total)
        <a class="ns-ward" href="{{ request()->url().'?'.http_build_query(['room_type'=>$card['type']]) }}">
            <div class="ns-ward-title"><h2>{{ ucfirst($card['type']) }} Rooms</h2><span>{{ $card['rooms'] }} {{ \Illuminate\Support\Str::plural('room',$card['rooms']) }}</span></div>
            <div class="ns-donut" aria-hidden="true" style="background:conic-gradient(var(--ns-available) 0% {{ $available }}%,var(--ns-occupied) {{ $available }}% {{ $occupied }}%,var(--ns-notice) {{ $occupied }}% {{ $notice }}%,var(--ns-locked) {{ $notice }}% 100%)"><span>{{ $card['total'] }}<small>beds</small></span></div>
            <div class="ns-mini-counts"><span>{{ $card['counts']['available'] ?? 0 }} available</span><span>{{ ($card['counts']['occupied'] ?? 0)+($card['counts']['discharge_notice'] ?? 0) }} occupied</span></div>
        </a>
        @endforeach
    </section>
    <section class="ns-card" id="nsPatientSearch">
        <form class="ns-filter" method="get">
            <label>Room type<select name="room_type"><option value="">All assigned types</option>@foreach(['shared','double','vip'] as $type)<option value="{{ $type }}" @selected(request('room_type')===$type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
            <label>Room<select name="room_id"><option value="">All assigned rooms</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(request('room_id')==$room->id)>{{ $room->room_number }} · {{ $room->room_name ?: $room->room_code }}</option>@endforeach</select></label>
            <label class="ns-search">Patient / UHID / Admission<input name="search" value="{{ request('search') }}" placeholder="Search current inpatients" maxlength="100"></label>
            <label>View<select name="view"><option value="list">Patient list</option><option value="beds" @selected(request('view')==='beds')>Bed board</option></select></label>
            <input type="hidden" name="state" value="{{ request('state','all') }}"><button class="ns-button" type="submit">Search</button><a class="ns-button ns-secondary" href="{{ request()->url() }}">Reset</a>
        </form>
        <nav class="ns-statuses" aria-label="Bed status">
            @foreach(['all'=>'All beds','available'=>'Available','occupied'=>'Occupied','discharge_notice'=>'Discharge Intimation','locked'=>'Locked / Unavailable'] as $key=>$label)<a class="ns-status ns-{{ $key }} {{ request('state','all')===$key ? 'ns-selected':'' }}" href="{{ request()->fullUrlWithQuery(['state'=>$key,'view'=>in_array($key,['available','locked'])?'beds':request('view','list'),'page'=>null]) }}"><i></i>{{ $label }} <strong>{{ $key==='all' ? $counts->sum() : ($counts[$key] ?? 0) }}</strong></a>@endforeach
        </nav>
    </section>
    @if(request('view')==='beds' || in_array(request('state'),['available','locked']))
    <section class="ns-card"><h2>Bed Board</h2><div class="ns-bed-grid">@forelse($visibleBeds as $row)<article class="ns-bed ns-{{ $row['state'] }}"><span class="ns-tag">{{ str_replace('_',' ',ucfirst($row['state'])) }}</span><h3>Room {{ $row['room']->room_number }} · Bed {{ $row['bed']->bed_number }}</h3><small>{{ $row['bed']->bed_code }}</small>@if($row['admission'])<p>{{ $row['admission']->admission_number }}</p>@if($can('chart'))<a class="ns-link" href="{{ route('nursing.chart.show',$row['admission']) }}">Open Chart</a>@endif @endif</article>@empty<p>No matching beds.</p>@endforelse</div></section>
    @else
    <section class="ns-card"><div class="ns-section-heading"><h2>Current Inpatients</h2><span>{{ $admissions->total() }} patients</span></div><div class="ns-scroll"><table class="ns-table"><thead><tr><th>Room / Bed</th><th>Patient</th><th>Sex / Age</th><th>Admission / Time (EAT)</th><th>Primary Doctor</th><th>Status</th><th>Actions</th></tr></thead><tbody>
        @forelse($admissions as $a)<tr><td><strong>{{ $a->currentBedAssignment?->room?->room_number }} / {{ $a->currentBedAssignment?->bed?->bed_number }}</strong><small>{{ $a->department?->name }}</small></td><td><strong>{{ $a->patient->full_name }}</strong><small>{{ $a->patient->uhid }}</small></td><td>{{ ucfirst($a->patient->gender ?? '—') }}<small>{{ $a->patient->age_display }}</small></td><td>{{ $a->admission_number }}<small>{{ $a->admission_date->format('d M Y H:i') }}</small></td><td>{{ $a->doctor?->employee?->full_name }}@if($a->secondaryDoctor)<small>Secondary: {{ $a->secondaryDoctor->employee?->full_name }}</small>@endif</td><td><span class="ns-tag ns-{{ $noticeIds->contains($a->id)?'discharge_notice':'occupied' }}">{{ $noticeIds->contains($a->id)?'Discharge intimation':'Admitted' }}</span></td><td><div class="ns-row-actions">@if($can('requests'))<button type="button" class="ns-button ns-small" data-service-request="{{ $a->id }}">Service Request</button>@endif @if($can('chart'))<button type="button" class="ns-button ns-small" data-activity-sheet="{{ $a->id }}">Patient Chart</button>@endif @if($canTransfer)<button type="button" class="ns-button ns-small" data-transfer-patient="{{ $a->id }}">Transfer Patient</button><button type="button" class="ns-button ns-small" data-change-doctor="{{ $a->id }}">Transfer Doctor</button>@endif @if($can('chart'))<button type="button" class="ns-button ns-small" data-discharge="{{ $a->id }}">Discharge Intimation</button><button type="button" class="ns-button ns-small" data-document="{{ $a->id }}" data-kind="discharge_summary">Discharge Summary</button><button type="button" class="ns-button ns-small" data-document="{{ $a->id }}" data-kind="general">General Template</button><button type="button" class="ns-button ns-small" data-assessment="{{ $a->id }}">Nursing Assessment</button>@endif</div></td></tr>
        <tr class="ns-expand-row"><td colspan="7"><details><summary>Admission details</summary><div class="ns-detail-grid"><div><span>Admitted</span><strong>{{ $a->admission_date->format('d M Y H:i:s') }} EAT</strong></div><div><span>Reason</span><strong>{{ $a->admission_reason }}</strong></div><div><span>Allocated Bed</span><strong>{{ ucfirst($a->currentBedAssignment?->room?->room_type ?? '') }} · Room {{ $a->currentBedAssignment?->room?->room_number }} · Bed {{ $a->currentBedAssignment?->bed?->bed_number }}</strong></div><div><span>Billing Category</span><strong>{{ $a->intake_details['billing_category'] ?? 'Self-pay' }}</strong></div></div></details></td></tr>
        @empty<tr><td colspan="7">No current inpatients match these filters.</td></tr>@endforelse
    </tbody></table></div><div class="ns-pagination">{{ $admissions->links() }}</div></section>
    @endif
    @if($can('requests')) @include('nursing._service-modal') @endif
    @if($can('chart')) @include('nursing._activity-sheet') @endif
    @if($canTransfer) @include('nursing._transfer-modal') @endif
    @if($can('chart') || $canTransfer) @include('nursing._windows') @endif
</main>
@endsection
