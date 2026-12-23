<form method="get" class="ipd-card ipd-filters ipd-controls">
<label>Search<input name="search" value="{{ request('search') }}" placeholder="{{ $page==='current'?'Patient / UHID / admission':'Code / number / name' }}"></label>
@if($page==='current')
<label>Patient UHID<input name="uhid" value="{{ request('uhid') }}"></label><label>Patient Name<input name="patient" value="{{ request('patient') }}"></label>
<label>Admission Number<input name="admission_number" value="{{ request('admission_number') }}"></label>
<label>Primary Doctor<select name="doctor_id" data-searchable><option value="">All doctors</option>@foreach($doctors as $doctor)<option value="{{ $doctor->id }}" @selected(request('doctor_id')==$doctor->id)>{{ $doctor->employee->full_name }}</option>@endforeach</select></label>
<label>Clinical Department<select name="department_id" data-searchable><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department->id }}" @selected(request('department_id')==$department->id)>{{ $department->name }}</option>@endforeach</select></label>
<label>Priority<select name="priority"><option value="">All priorities</option>@foreach(['routine','urgent','emergency'] as $priority)<option @selected(request('priority')===$priority)>{{ $priority }}</option>@endforeach</select></label>
<label>Room<select name="room_id" data-searchable><option value="">All rooms</option>@foreach($rooms as $room)<option value="{{ $room->id }}" @selected(request('room_id')==$room->id)>{{ $room->room_number }} · {{ $room->room_code }}</option>@endforeach</select></label>
<label>From Date<input type="date" name="date_from" value="{{ request('date_from') }}"></label><label>To Date<input type="date" name="date_to" value="{{ request('date_to') }}"></label>
@endif
@if($page==='rooms')<label>Room Type<select name="room_type"><option value="">All types</option>@foreach(['shared'=>'Shared','double'=>'Double','vip'=>'VIP'] as $value=>$label)<option value="{{ $value }}" @selected(request('room_type')===$value)>{{ $label }}</option>@endforeach</select></label>@endif
@if($page!=='current')<label>Status<select name="status">@foreach(match($page){'rooms'=>[''=>'All','active'=>'Active','maintenance'=>'Maintenance','blocked'=>'Blocked','inactive'=>'Inactive'],'policies'=>[''=>'All','active'=>'Active','inactive'=>'Inactive'],default=>['all'=>'All','active'=>'Active','discharged'=>'Discharged','cancelled'=>'Cancelled']} as $value=>$label)<option value="{{ $value }}" @selected(request('status','')===$value)>{{ $label }}</option>@endforeach</select></label>@endif
<label>Per Page<select name="per_page">@foreach([10,25,50,100] as $n)<option @selected((int)request('per_page',25)===$n)>{{ $n }}</option>@endforeach</select></label>
<div class="ipd-actions"><button type="submit" class="ipd-primary">Filter</button><a class="ipd-link" href="{{ route('inpatient.'.$page.'.index') }}">Reset</a></div>
</form>
