@extends('layouts.app')
@section('title', 'Biometric Devices')
@section('content')
<div class="space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Biometric Devices</h1><p class="text-sm text-slate-500">Device registration, employee mapping and raw attendance reception.</p></div>
    @if($canCreate)<button id="addDevice" class="rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-white">Add Device</button>@endif</div>
    @if($localReceiver && $hasVerifiedMonthlyRead)
    <div class="bio-setup" role="status"><div><strong>Local monthly attendance read verified</strong><p>Sync Missing uses the official SDK date-range function. Open Logs to review saved punches and Mapping to associate them with existing employees.</p><p>ADMS push is separate and {{ $receiverEnabled ? 'enabled' : 'paused' }}. A successful manual SDK read does not create a push heartbeat.</p></div><span class="bio-badge">Local SDK verified</span></div>
    @else
    <div class="bio-setup" role="status"><div><strong>{{ $receiverEnabled ? 'Attendance receiver enabled' : 'Connection setup pending' }}</strong><p>{{ $receiverEnabled ? 'Connection and attendance status below reflect authenticated messages received from each device.' : 'Receiver paused by configuration (BIOMETRIC_RECEIVER_ENABLED=false or unset). Active registry entries cannot receive events while paused.' }}</p><p>@if($localReceiver) Local network installation — no public domain required. {{ $receiverOriginReady ? 'ERP LAN address configured; device routing and authenticated transport still need verification.' : 'Configure the ERP computer’s reachable LAN IP, not localhost.' }} @else {{ $receiverOriginReady ? 'HTTPS origin configured; public listener and device compatibility still need verification.' : 'No public HTTPS receiver origin configured. Localhost is not the online device destination.' }} @endif Open Status for each device’s exact blockers.</p></div><span class="bio-badge">{{ $receiverEnabled ? 'Receiver enabled' : 'Receiver paused' }}</span></div>
    @endif
    <section id="attendanceControls" class="rounded-xl border bg-white p-4 space-y-3"><h2 class="font-semibold">Attendance controls</h2>
        @foreach($controlDevices as $controlDevice)<div class="flex flex-wrap items-center gap-2"><strong class="mr-3 text-sm">{{ $controlDevice->name }}</strong>@if($canEdit)<button class="bio-button bio-primary" data-action="Sync Missing" data-id="{{ $controlDevice->id }}">Sync Missing</button><button class="bio-action" data-action="Test Network" data-id="{{ $controlDevice->id }}">Test Network</button>@endif<button class="bio-action" data-action="Logs" data-id="{{ $controlDevice->id }}">Logs</button><a class="bio-action" href="{{ route('hr.attendance-reports.index',['device_id'=>$controlDevice->id]) }}">Attendance Report</a></div>@endforeach
    </section>
    <section class="min-w-0 rounded-xl border bg-white p-4"><h2 class="mb-4 font-semibold">Device Directory</h2><div class="overflow-x-auto"><table id="devicesTable" class="display w-full"><thead><tr>@foreach(['Device Name','Serial Number','Model','Branch','Protocol','Last Seen','Last Sync','Status','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead></table></div></section>
</div>
<dialog id="deviceEditor" class="bio-dialog rounded-xl p-0" aria-labelledby="editorTitle">
    <div class="bio-panel">
    <div class="bio-heading"><h2 id="editorTitle">Device Registration</h2><button type="button" data-close aria-label="Close">✕</button></div>
    <form id="deviceForm" class="bio-form">@csrf<input type="hidden" name="id"><div class="bio-modal-body space-y-4 p-5">
        <p class="text-sm text-slate-500">Active enables the registry entry; it does not establish connectivity. Reception requires verified identity and security review. PC Device ID is not the serial number. Credentials are never displayed.</p>
        <div class="grid gap-4 sm:grid-cols-2">
        @foreach(['name'=>'Device Name','model'=>'Actual Model (unknown allowed for drafts)','firmware'=>'Firmware','serial_number'=>'Actual Serial Number (not PC Device ID)','location'=>'Location','ip_address'=>'Ethernet IP (informational)','port'=>'TCP Communication Port (not ADMS server port)','timezone'=>'Timezone','allowed_source_ip'=>'Allowed Source IP','client_certificate_sha256'=>'Client Certificate SHA-256 (enter to set or rotate)'] as $key=>$label)
            <label class="text-sm">{{ $label }}<input class="bio-input" name="{{ $key }}" {{ in_array($key,['name','timezone']) ? 'required' : '' }} maxlength="{{ $key === 'location' ? 200 : ($key === 'model' || $key === 'firmware' ? 100 : ($key === 'name' ? 150 : 64)) }}" @if($key === 'client_certificate_sha256') autocomplete="off" @endif></label>
        @endforeach
        <label class="text-sm">Branch<select name="branch_id" class="bio-input"><option value="">Unassigned</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>
        <label class="text-sm">Brand<select name="brand" class="bio-input"><option>ZKTeco</option></select></label>
        <label class="text-sm">Protocol<select name="protocol" class="bio-input"><option value="iclock_attlog_v1">iClock ATTLOG candidate (requires verification)</option></select></label>
        <label class="text-sm">Active<select name="is_active" class="bio-input"><option value="0">No</option><option value="1">Yes</option></select></label>
        <label class="text-sm">Protocol / security reviewed<select name="protocol_verified" class="bio-input"><option value="0">No</option><option value="1">Yes — evidence required</option></select></label>
        <label class="text-sm sm:col-span-2">Verification evidence<textarea name="verification_evidence" class="bio-input" maxlength="4000" rows="3"></textarea></label>
        </div><p id="formError" role="alert" class="text-sm text-red-700"></p></div><div class="bio-footer"><button type="button" data-close class="bio-button">Cancel</button><button class="bio-button bio-primary">Save Device</button></div>
    </form>
    </div>
</dialog>
<dialog id="deviceDetails" class="bio-dialog rounded-xl p-0" aria-labelledby="detailsTitle"><div class="bio-panel"><div class="bio-heading"><h2 id="detailsTitle">Device Details</h2><button data-close aria-label="Close">✕</button></div><div id="detailsBody" class="bio-modal-body bio-details p-5"></div><div class="bio-footer"><button data-close class="bio-button">Close</button></div></div></dialog>
<dialog id="logsDialog" class="bio-dialog rounded-xl p-0" aria-labelledby="logsTitle"><div class="bio-panel bio-panel-wide"><div class="bio-heading"><h2 id="logsTitle">Received Attendance Logs</h2><button data-close aria-label="Close">✕</button></div><div class="bio-modal-body overflow-x-auto p-4"><p class="mb-3 text-sm">Punch report in device-local time. Names from the device are informational; Employee Master links require an approved mapping.</p><form id="logFilters" class="mb-4 flex flex-wrap items-end gap-3"><label>From<input id="logFrom" type="date" class="bio-input" required></label><label>To<input id="logTo" type="date" class="bio-input" required></label><label>Mapping<select id="logMapping" class="bio-input"><option value="all">All</option><option value="mapped">Mapped</option><option value="unmatched">Unmatched</option></select></label><button class="bio-button">Apply Dates</button></form><p id="logSummary" class="mb-3 text-sm"></p><p id="logError" role="alert" class="text-red-700"></p><table id="logsTable" class="display w-full"><thead><tr>@foreach(['Device User','Name on Device','Event Time','Timezone','State Code','Verification Code','Employee Master','Mapping Status','Received (UTC)'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead></table></div><div class="bio-footer"><button data-close class="bio-button">Close</button></div></div></dialog>
@endsection
@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.dataTables.min.css">
<style>
/* Same centered panel, fixed header/footer and scrolling body as other ERP modals. */
.bio-dialog{position:fixed;inset:0;margin:0!important;padding:20px!important;width:100vw;max-width:none;height:100dvh;max-height:none;border:0!important;border-radius:0!important;background:transparent;color:var(--theme-primary-ink);overflow:hidden}
.bio-dialog[open]{display:flex;align-items:center;justify-content:center}.bio-dialog::backdrop{background:rgba(15,23,42,.6)}
.bio-panel{display:flex;flex-direction:column;width:100%;max-width:896px;max-height:calc(100dvh - 40px);min-height:0;overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}.bio-panel-wide{max-width:1120px}
.bio-heading{display:flex;flex-shrink:0;justify-content:space-between;align-items:center;gap:16px;background:var(--theme-primary);color:white;padding:18px 24px}.bio-heading h2{font-size:18px;font-weight:600}.bio-heading button{padding:6px 10px;border-radius:8px}.bio-heading button:hover{background:#ffffff20}
.bio-form{display:flex;flex-direction:column;min-height:0;overflow:hidden}.bio-modal-body{min-height:0;overflow:auto;overscroll-behavior:contain}.bio-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid #e2e8f0;background:#f8fafc;padding:16px 24px}
.bio-button{border:1px solid #cbd5e1;border-radius:8px;padding:10px 20px;font-size:14px;font-weight:500;background:white}.bio-primary{background:var(--theme-secondary);border-color:var(--theme-secondary);color:white}
.bio-input{display:block;width:100%;border:1px solid #cbd5e1;border-radius:.5rem;padding:.6rem;margin-top:.3rem}.bio-dialog button:focus-visible{outline:3px solid var(--theme-secondary);outline-offset:2px}
.bio-details{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 24px}.bio-details>div{min-width:0;padding-bottom:12px;border-bottom:1px solid #f1f5f9}.bio-details strong{font-size:12px;font-weight:600;color:#64748b}.bio-details p{margin-top:4px;font-size:14px;overflow-wrap:anywhere}.bio-details>.bio-mapping{grid-column:1/-1}
.bio-setup{display:flex;align-items:center;justify-content:space-between;gap:16px;border:1px solid #cbd5e1;border-radius:12px;background:#f8fafc;padding:16px 20px;font-size:14px}.bio-setup p{color:#64748b;margin-top:4px}.bio-badge{flex-shrink:0;border-radius:999px;background:#e2e8f0;padding:6px 12px;font-size:12px;font-weight:600}
#devicesTable th{white-space:nowrap;background:#f8fafc;font-size:12px;padding:14px 12px}#devicesTable td{font-size:13px;padding:14px 12px;vertical-align:middle}.bio-actions{display:grid;grid-template-columns:repeat(3,max-content);gap:6px;min-width:220px}.bio-action{border:1px solid #cbd5e1;border-radius:8px;background:#fff;padding:6px 10px;font-size:12px;color:var(--theme-primary-ink)}.bio-action:hover{background:#f1f5f9}
@media(max-width:767px){.bio-dialog{padding:12px!important}.bio-panel{max-height:calc(100dvh - 24px)}.bio-details{grid-template-columns:1fr}.bio-heading,.bio-footer{padding:14px 16px}.bio-setup{align-items:flex-start;flex-direction:column}}
</style>
@endpush
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script>
$(function(){
    const base=@json(url('/hr/biometric-devices')), canEdit=@json($canEdit), canCreate=@json($canCreate);
    const escape=v=>$('<span>').text(v??'—').html(), text=$.fn.dataTable.render.text();
    const editor=document.getElementById('deviceEditor'), details=document.getElementById('deviceDetails'), logs=document.getElementById('logsDialog'), form=document.getElementById('deviceForm');
    let logTable,logDeviceId;
    $('#logFilters').on('submit',function(e){e.preventDefault();$('#logError').text('');if($('#logTo').val()<$('#logFrom').val()){$('#logError').text('End date must follow start date.');return;}logTable?.ajax.reload();});
    const api=async(path,method='GET',body=null)=>{
        const response=await fetch(base+path,{method,headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token())},...(body?{body:JSON.stringify(body)}:{})});
        const data=await response.json(); if(!response.ok)throw new Error(data.errors?Object.values(data.errors).flat().join(' '):(data.message||'Request failed')); return data;
    };
    const notify=e=>Swal.fire({icon:'error',title:'Unable to complete request',text:e.message});
    document.querySelectorAll('[data-close]').forEach(b=>b.onclick=()=>b.closest('dialog').close());
    [editor,details,logs].forEach(modal=>{
        modal.addEventListener('click',e=>{if(e.target===modal)modal.close();});
        modal.addEventListener('close',()=>{document.body.style.overflow='';});
        new MutationObserver(()=>{if(modal.open)document.body.style.overflow='hidden';}).observe(modal,{attributes:true,attributeFilter:['open']});
    });
    const table=$('#devicesTable').DataTable({processing:true,serverSide:true,responsive:true,ajax:base,order:[],columns:[
        {data:'name',render:text},...['serial_number','model'].map(data=>({data,render:v=>escape(v||'Pending confirmation')})),{data:'branch.name',defaultContent:'Unassigned',render:text},{data:'protocol',render:(v,t,row)=> 'ADMS / iClock ('+(row.protocol_verified?'reviewed':'unverified')+')'},
        ...['last_seen_at','last_sync_at'].map(data=>({data,render:v=>escape(v?new Date(v).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'Never')})),
        {data:'connection_status',render:(v,t,row)=>row.observed_settings?.last_monthly_sdk_read?'<span class="font-semibold text-green-700">SDK read verified</span><br><small>ADMS: '+escape(v)+'</small>':'<span class="font-semibold '+(v==='Online'?'text-green-700':'text-slate-500')+'">'+escape(v)+'</span><br><small>'+(row.is_active?'Active':'Inactive')+(row.is_active&&!row.protocol_verified?' · Setup pending':'')+'</small>'},
        {data:'id',orderable:false,searchable:false,render:id=>'<div class="bio-actions">'+['View','Device Users','Instructions','Status','Heartbeat','Logs','Present / Absent',...(canEdit?['Sync Missing','Test Network','Edit']:[])].map(a=>`<button class="bio-action" data-action="${a}" data-id="${Number(id)}">${a}</button>`).join('')+'</div>'}
    ],language:{emptyTable:'No devices registered. Register your verified hospital device to begin.'}});
    function edit(device={}){
        form.reset();form.elements.id.value=device.id||'';
        for(const el of form.elements){if(el.name && Object.hasOwn(device,el.name))el.value=typeof device[el.name]==='boolean'?Number(device[el.name]):(device[el.name]??'');}
        form.elements.timezone.value=device.timezone||'Africa/Mogadishu';form.elements.client_certificate_sha256.value='';$('#formError').text('');editor.showModal();
    }
    $('#addDevice').on('click',()=>edit());
    form.onsubmit=async e=>{e.preventDefault();const data=Object.fromEntries(new FormData(form));const id=data.id;delete data.id;delete data._token;
        if(!data.client_certificate_sha256)delete data.client_certificate_sha256;
        try{await api(id?'/'+id:'',id?'PUT':'POST',data);editor.close();table.ajax.reload(null,false);}catch(e){$('#formError').text(e.message);}
    };
    $('#devicesTable, #attendanceControls').on('click','[data-action]',async function(){
        const id=Number(this.dataset.id),action=this.dataset.action;
        try{
            if(action==='Present / Absent'){
                $('#detailsTitle').text('Present / Absent Report');
                $('#detailsBody').html('<div class="bio-mapping space-y-4"><p>All active employees · Every calendar day. One mapped punch counts as presence for that date. Figures are employee-days; no payroll, shifts, leave or holidays are calculated.</p><form id="presenceForm" class="space-y-3"><div class="grid gap-3 sm:grid-cols-2"><label>From<input id="presenceFrom" type="date" class="bio-input" required></label><label>To<input id="presenceTo" type="date" class="bio-input" required></label></div><label class="block text-sm"><input id="presenceComplete" type="checkbox"> I confirm attendance is imported completely for this device and selected period.</label><button class="bio-button bio-primary">Generate Report</button><p id="presenceError" role="alert" class="text-red-700"></p></form><div id="presenceResults" class="space-y-4"></div></div>');
                const today=@json(now('Africa/Mogadishu')->format('Y-m-d'));
                $('#presenceFrom').val(today.slice(0,7)+'-01');$('#presenceTo').val(today);
                $('#presenceForm').on('submit',async function(e){e.preventDefault();$('#presenceError').text('');$('#presenceResults').empty();const button=this.querySelector('button');button.disabled=true;
                    try{
                        const params=new URLSearchParams({from:$('#presenceFrom').val(),to:$('#presenceTo').val(),workweek:'every_day',population:'all_active',data_complete:$('#presenceComplete').prop('checked')?'1':'0'});
                        const result=await api('/'+id+'/presence?'+params);const target=$('#presenceResults');
                        $('<p class="text-sm text-slate-600">').text(result.notice).appendTo(target);
                        const cards=$('<div class="grid gap-3 sm:grid-cols-2">').appendTo(target);
                        for(const [key,label] of Object.entries({employees:'Active employees',present_days:'Present employee-days',absent_days:'Provisional absent employee-days',pending_days:'Pending / unknown employee-days',unmatched_events:'Unmatched events needing review'}))$('<div class="rounded-lg border p-3">').append($('<strong>').text(label),$('<p class="text-xl font-bold">').text(result.summary[key])).appendTo(cards);
                        if(!result.summary.employees)$('<p>').text('No active employees in Employee Master.').appendTo(target);
                        const drawReport=(caption,headers,rows)=>{const wrap=$('<div class="overflow-x-auto">').appendTo(target);$('<h3 class="font-semibold">').text(caption).appendTo(wrap);const t=$('<table class="display w-full">').appendTo(wrap),head=$('<tr>').appendTo($('<thead>').appendTo(t));headers.forEach(h=>$('<th>').text(h).appendTo(head));const body=$('<tbody>').appendTo(t);rows.forEach(values=>{const row=$('<tr>').appendTo(body);values.forEach(v=>$('<td>').text(v).appendTo(row));});t.DataTable({pageLength:10,order:[],scrollX:true});};
                        drawReport('Daily headcount',['Date','Present','Absent (provisional)','Pending','Excluded'],result.daily.map(d=>[d.date,d.present,d.absent,d.pending,d.excluded]));
                        drawReport('Employee totals',['Employee No','Name','Expected days','Present','Absent (provisional)','Pending','Excluded'],result.employees.map(r=>[r.employee_no,r.name,r.expected_days,r.present_days,r.absent_days,r.pending_days,r.excluded_days]));
                    }catch(error){$('#presenceError').text(error.message);}finally{button.disabled=false;}
                });details.showModal();return;
            }
            if(action==='Sync Missing'){
                this.disabled=true;this.textContent='Reading this month…';
                Swal.fire({title:'Reading this month’s attendance',text:'Requesting this month through the official SDK date-range function. Only the new date range is requested, with a five-minute overlap for duplicate-safe synchronization.',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()});
                try{
                    const result=await api('/'+id+'/read-attendance','POST',{});const summary=result.summary||{};
                    await Swal.fire({icon:'success',title:'This month’s attendance imported',text:(summary.received??0)+' records received; '+(summary.inserted??0)+' new; '+(summary.duplicates??0)+' duplicates skipped. Open Logs to review. Device records were not deleted.'});table.ajax.reload(null,false);
                }catch(e){Swal.close();throw e;}finally{this.disabled=false;this.textContent='Sync Missing';}return;
            }
            if(action==='Device Users'){
                $('#detailsTitle').text('Users Read from Device');
                $('#detailsBody').html('<div class="bio-mapping"><p class="mb-4 text-sm">User IDs and names read from the physical device. These are staged records, not new Employee Master entries. Use Mapping to link each User ID to an existing hospital employee.</p><div class="overflow-x-auto"><table id="deviceUserTable" class="display w-full"><thead><tr><th>Device User ID</th><th>Name on Device</th><th>Last Read (UTC)</th></tr></thead></table></div></div>');
                details.showModal();$('#deviceUserTable').DataTable({serverSide:true,processing:true,ajax:base+'/'+id+'/users',order:[],columns:['device_user_id','name','last_read_at'].map(data=>({data,render:text}))});return;
            }
            if(action==='Test Network'){
                this.disabled=true;
                try{const probe=await api('/'+id+'/network-test','POST',{});$('#detailsTitle').text('Device Network Test');$('#detailsBody').empty();
                    Object.entries({'TCP network result':probe.status,'Device address':probe.address??'Not eligible','TCP port':probe.port??'Not tested','Checked at':probe.checked_at??'Not attempted','Duration':probe.duration_ms===undefined?'Not attempted':probe.duration_ms+' ms','Result':probe.message,'ADMS synchronization':'Unverified — a physical device initialization and punch are still required.'}).forEach(([key,value])=>{const row=$('<div>').appendTo('#detailsBody');$('<strong>').text(key).appendTo(row);$('<p>').text(value).appendTo(row);});details.showModal();
                }finally{this.disabled=false;}return;
            }
            if(action==='Logs'){
                logDeviceId=id;
                if(!$('#logFrom').val()){const today=@json(now('Africa/Mogadishu')->format('Y-m-d'));$('#logFrom').val(today.slice(0,7)+'-01');$('#logTo').val(today);}
                logs.showModal();if(logTable){logTable.ajax.url(base+'/'+id+'/logs').load();return;}
                logTable=$('#logsTable').DataTable({serverSide:true,processing:true,responsive:true,ajax:{url:base+'/'+id+'/logs',data:d=>{d.from=$('#logFrom').val();d.to=$('#logTo').val();d.mapping_status=$('#logMapping').val();},dataSrc:json=>{$('#logSummary').text(json.summary.events+' punches · '+json.summary.users+' device users · '+json.summary.mapped+' mapped · '+json.summary.unmatched+' unmatched');return json.data;}},order:[],columns:[
                    ...['device_user_id','device_user_name','device_local_timestamp','event_timezone','state_code','verification_method'].map(data=>({data,render:text})),
                    {data:'employee',render:e=>escape(e?e.employee_no+' — '+e.first_name+' '+e.last_name:'Unmatched')},
                    ...['import_status','received_at'].map(data=>({data,render:text}))]});return;
            }
            const result=await api('/'+id),d=result.device,m=result.monitoring,c=result.connection_instructions,diagnostics=result.diagnostics;
            if(action==='Edit'){edit(d);return;}
            $('#detailsTitle').text(action==='Heartbeat'?'Verify Device Heartbeat':action==='Mapping'?'Employee Mapping':action==='Status'?'Synchronization Status':action==='Instructions'?'Connection Instructions':'View Device');
            const rows=action==='Instructions'?{
                'Deployment readiness':c.status,'Server Mode':c.server_mode,'Enable Domain Name':c.enable_domain_name??'Pending deployment','Server Address':c.server_address??'Pending verified receiver hostname','Server Port':c.server_port??'Pending verified TLS listener','Transport':c.transport,
                'Port 8081':c.port_note,'DNS':c.dns_note,'Active interface':c.network_note,'Security prerequisite':c.security_note,
                'Protocol':d.protocol,'Serial':d.serial_number,'Status':d.connection_status,'Last communication':d.last_seen_at??'Never',
                'Setup':'Verify ADMS menu, exact model/firmware, HTTPS and mTLS support. Set the verified ERP host and supported TLS port. Enable attendance-only push. Do not enable template uploads. Match the registered serial and source IP. Confirm clock and timezone. Have hosting validate the device client certificate before forwarding to Laravel.',
                'Compatibility':c.deployment_mode==='local'?'Local installation: no public domain is needed. Verify the device and ERP PC can reach each other. Local HTTP settings alone do not satisfy the current receiver authentication checks.':'HTTP-only firmware cannot use this internet receiver directly. A reviewed router-level secure network is required; no public port forwarding. Certificate fingerprints and credentials are never published here.'
            }:action==='View'?{'Name':d.name,'Model':d.model,'Firmware':d.firmware??'Unknown','Serial':d.serial_number,'Branch':d.branch?.name??'Unassigned','Location':d.location,'Timezone':d.timezone,'Active':d.is_active?'Yes':'No','Reviewed':d.protocol_verified?'Yes':'No','Evidence':d.verification_evidence??'None'}:{
                'Status':d.connection_status,'Receiver':m.receiver_enabled?'Enabled':'Disabled','Initialized':d.initialized_at??'Never','Last seen':d.last_seen_at??'Never','Last import':d.last_sync_at??'Never',
                'Heartbeat timeout':m.heartbeat_timeout_seconds+' seconds','Received logs':m.total_logs,'Unmatched logs':m.unmatched_logs,'Last protocol error':d.last_error??'None','Verification':m.hardware_verification,
                'Heartbeat check':'This reads authenticated inbound communication. It does not ping or send commands to the device.'};
            if(action==='View' || action==='Instructions'){
                rows['Ethernet IP (verify on machine)']=d.ip_address;
                rows['TCP communication port']=d.port;
                Object.entries(d.observed_settings||{}).forEach(([key,value])=>{rows['Observed: '+key.replaceAll('_',' ')]=typeof value==='boolean'?(value?'ON':'OFF'):value;});
            }
            $('#detailsBody').html(Object.entries(rows).map(([k,v])=>'<div><strong>'+escape(k)+'</strong><p class="break-words text-sm text-slate-600">'+escape(v)+'</p></div>').join(''));
            if(['Status','Heartbeat','Instructions'].includes(action)){
                const diagnosticArea=$('<div class="bio-mapping space-y-3">').prependTo('#detailsBody');
                $('<h3 class="font-semibold">').text('Connection diagnostics — '+diagnostics.real_connectivity).appendTo(diagnosticArea);
                diagnostics.checks.forEach(check=>{
                    const row=$('<div class="rounded-lg border border-slate-200 bg-slate-50 p-3">').appendTo(diagnosticArea);
                    $('<strong>').text(check.status+' · '+check.code.replaceAll('_',' ')).appendTo(row);
                    $('<p>').text(check.message).appendTo(row);
                });
            }
            if(action==='Mapping'){
                $('#detailsBody').empty();
                const area=$('<div class="bio-mapping space-y-3 border-t pt-4">').appendTo('#detailsBody');
                $('<p>').text('Active and historical mappings (latest 100). Existing logs retain their original employee association.').appendTo(area);
                result.mappings.forEach(x=>$('<p class="text-sm">').text(x.device_user_id+' → '+(x.employee?.employee_no??x.employee_id)+(x.active_slot===1?' (active)':' (historical)')).appendTo(area));
                area.append('<label class="block">Device User ID<input id="mappingPin" class="bio-input" maxlength="32"></label><label class="block">Effective from (UTC, YYYY-MM-DD HH:MM:SS)<input id="mappingEffective" class="bio-input" placeholder="2026-11-08 00:00:00"></label><label class="block">Find existing employee<input id="employeeSearch" class="bio-input" minlength="2" maxlength="100"></label><button id="findEmployee" class="rounded border px-3 py-2">Search Employees</button><select id="mappingEmployee" class="bio-input"><option value="">End active mapping</option></select><label class="block"><input id="replaceMapping" type="checkbox"> Explicitly replace/end existing mapping</label><button id="saveMapping" class="rounded border px-3 py-2">Save Mapping</button>');
                $('#mappingEffective').val(new Date().toISOString().slice(0,19).replace('T',' '));
                $('#mappingEmployee option:first').text('Select an existing employee (blank only to end a mapping)');
                $('<p id="mappingError" role="alert" class="text-sm text-red-700">').appendTo(area);
                $('#findEmployee').on('click',async()=>{try{const found=await api('/employees?q='+encodeURIComponent($('#employeeSearch').val()));$('#mappingEmployee').empty().append(new Option('End active mapping',''));found.forEach(e=>$('#mappingEmployee').append(new Option(e.employee_no+' — '+e.first_name+' '+e.last_name,e.id)));}catch(e){notify(e);}});
                $('#saveMapping').on('click',async function(){
                    $('#mappingError').text('');const pin=$('#mappingPin').val().trim(),effective=$('#mappingEffective').val().trim(),employee=$('#mappingEmployee').val(),replace=$('#replaceMapping').prop('checked');
                    if(!pin){$('#mappingError').text('Enter the employee’s User ID shown on the biometric machine. This is not a connection test.');$('#mappingPin').trigger('focus');return;}
                    if(!effective){$('#mappingError').text('Enter when this mapping takes effect, in UTC.');$('#mappingEffective').trigger('focus');return;}
                    if(!employee&&!replace){$('#mappingError').text('Search and select an existing employee. To end a mapping instead, select the explicit replace/end option.');return;}
                    this.disabled=true;try{await api('/'+id+'/mappings','POST',{device_user_id:pin,employee_id:employee||null,replace,effective_from:effective});details.close();Swal.fire({icon:'success',text:'Mapping saved. Historical logs preserved.'});}catch(e){$('#mappingError').text(e.message);}finally{this.disabled=false;}
                });
            }
            details.showModal();
        }catch(e){notify(e);}
    });
});
</script>
@endpush



