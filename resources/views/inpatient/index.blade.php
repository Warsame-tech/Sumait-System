@extends('layouts.app')
@php($titles=['dashboard'=>'Inpatient Dashboard','rooms'=>'Rooms & Beds','policies'=>'Charging Policies','current'=>'Current Inpatients'])
@section('title',$titles[$page])
@push('styles')
<link rel="stylesheet" href="{{ asset('vendor/inpatient-ui/select2.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/inpatient.css').'?v='.filemtime(public_path('css/inpatient.css')) }}">
@endpush
@section('content')
<div class="ipd-page" data-ipd-root="{{ url('/inpatient') }}" data-page="{{ $page }}">
<header class="ipd-heading"><div><span class="ipd-eyebrow">Inpatient Services</span><h1>{{ $titles[$page] }}</h1></div><div class="ipd-actions ipd-controls">
@if($page==='rooms' && $can('rooms','can_create'))<button type="button" class="ipd-primary" data-new-room>Add Room</button>@endif
@if($page==='policies' && $can('policies','can_create'))<button type="button" class="ipd-primary" data-new-policy>Add Policy</button>@endif
@if($page==='current')<button type="button" onclick="window.print()">Print List</button>@endif
</div></header>
<nav class="ipd-nav ipd-controls" aria-label="Inpatient navigation">@foreach($titles as $key=>$title)@if($can($key))<a href="{{ route('inpatient.'.$key.'.index') }}" @class(['is-current'=>$page===$key])>{{ $key==='dashboard'?'Dashboard':$title }}</a>@endif @endforeach @if($can('billing'))<a href="{{ route('inpatient.billing.index') }}">IPD Billing</a>@endif</nav>
@if($metrics)<div class="ipd-metrics">@foreach($metrics as $label=>$value)<div class="ipd-metric"><span>{{ $label }}</span><strong>{{ $value }}</strong></div>@endforeach</div>@endif
@if($page==='dashboard')
    <section class="ipd-card"><h2>Room Occupancy</h2><div class="ipd-scroll"><table class="ipd-table"><thead><tr><th>Room</th><th>Type</th><th>Maximum Beds</th><th>Configured</th><th>Available to Assign</th><th>Occupied</th><th>Room Status</th></tr></thead><tbody>
    @forelse($occupancy as $room)<tr><td>{{ $room->room_number }}<small>{{ $room->room_code }} {{ $room->room_name }}</small></td><td>{{ strtoupper($room->room_type)==='VIP'?'VIP':ucfirst($room->room_type) }}</td><td>{{ $room->maximum_beds }}</td><td>{{ $room->beds_count }}</td><td>{{ $room->status!=='active'||($room->exclusive_occupancy&&$room->occupied_count)?0:$room->physically_available_count }}</td><td>{{ $room->occupied_count }}</td><td><span class="ipd-badge">{{ $room->exclusive_occupancy&&$room->occupied_count?'Exclusive · In use':ucfirst($room->status) }}</span></td></tr>@empty<tr><td colspan="7" class="ipd-empty">Configure rooms and beds to begin admissions.</td></tr>@endforelse
    </tbody></table></div><p class="ipd-muted">Occupancy uses physical operational beds. Empty beds in an occupied exclusive room cannot be assigned to another patient.</p></section>
    @if($can('current'))<section class="ipd-card"><h2>Current Inpatients</h2><div class="ipd-scroll"><table class="ipd-table"><thead><tr><th>Admission</th><th>Patient</th><th>Room / Bed</th><th>Status</th><th>Action</th></tr></thead><tbody>@forelse($recent as $a)<tr><td>{{ $a->admission_number }}<small>{{ $a->admission_date->format('d M Y H:i') }}</small></td><td>{{ $a->patient->full_name }}<small>{{ $a->patient->uhid }}</small></td><td>{{ $a->currentBedAssignment?->room?->room_number??'—' }} / {{ $a->currentBedAssignment?->bed?->bed_number??'—' }}</td><td>{{ ucfirst($a->status) }}</td><td><button type="button" data-admission-view="{{ $a->id }}">View</button></td></tr>@empty<tr><td colspan="5" class="ipd-empty">No admissions recorded.</td></tr>@endforelse</tbody></table></div></section>@endif
@else
    @include('inpatient._filters')
    <section class="ipd-card"><div class="ipd-scroll">@include('inpatient._table')</div><div class="ipd-pagination">{{ $records->links() }}</div></section>
@endif
@include('inpatient._dialogs')
</div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/inpatient-ui/jquery.min.js') }}"></script>
<script src="{{ asset('vendor/inpatient-ui/select2.min.js') }}"></script>
<script src="{{ asset('js/inpatient.js').'?v='.filemtime(public_path('js/inpatient.js')) }}" defer></script>
@endpush
