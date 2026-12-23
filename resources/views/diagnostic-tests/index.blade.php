@extends('layouts.app')
@section('title', 'Diagnostic Tests')
@section('content')
@php
    $fields = [
 ['section'=>'Examination Details'],
 ['name'=>'diagnostic_group_id','label'=>'Diagnostic Group','type'=>'lookup','lookup'=>'groups','required'=>true],
 ['name'=>'test_name','label'=>'Test Name','type'=>'text','max'=>200,'required'=>true],
 ['name'=>'service_code','label'=>'Service Code','type'=>'text','max'=>50,'required'=>true],
 ['name'=>'sort_order','label'=>'Sort Order','type'=>'number','step'=>'1','limit'=>'4294967295','default'=>'0'],
 ['section'=>'Reporting Configuration'],
 ['name'=>'diagnostic_template_id','label'=>'Reporting Template','type'=>'lookup','lookup'=>'templates'],
 ['name'=>'doctor_required','label'=>'Doctor Request Required','type'=>'select','options'=>[1=>'Yes',0=>'No']],
 ['name'=>'is_supplementary','label'=>'Supplementary Examination','type'=>'select','options'=>[0=>'No',1=>'Yes']],
 ['name'=>'is_confidential','label'=>'Confidential','type'=>'select','options'=>[0=>'No',1=>'Yes'],'help'=>'Configuration for future result-access enforcement.'],
 ['section'=>'Patient Eligibility'],
 ['name'=>'gender','label'=>'Gender','type'=>'select','options'=>['all'=>'All','male'=>'Male','female'=>'Female']],
 ['section'=>'Financial Configuration'],
 ['name'=>'standard_price','label'=>'Standard Patient Price (USD)','type'=>'number','step'=>'0.01','default'=>'0.00','required'=>true],
 ['name'=>'doctor_amount','label'=>'Doctor Amount (USD)','type'=>'number','step'=>'0.01','default'=>'0.00','help'=>'Optional configuration only. Does not create commissions or journals.'],
 ['name'=>'doctor_amount_percent','label'=>'Doctor Amount (%)','type'=>'number','step'=>'0.01','limit'=>'100','default'=>'0.00','help'=>'Use a fixed amount or a percentage; both cannot apply together.'],
 ['section'=>'External Identification & Status'],
 ['name'=>'sac_code','label'=>'SAC Code','type'=>'text','max'=>50],
 ['name'=>'third_party_code','label'=>'Third-Party Code','type'=>'text','max'=>50],
 ['name'=>'is_active','label'=>'Status','type'=>'select','options'=>[1=>'Active',0=>'Inactive']],
];
    $columns = [['key'=>'service_code','label'=>'Service Code'],['key'=>'test_name','label'=>'Test Name'],['key'=>'group.group_name','label'=>'Diagnostic Group'],['key'=>'template.template_name','label'=>'Reporting Template'],['key'=>'standard_price','label'=>'Standard Price (USD)'],['key'=>'doctor_required','label'=>'Doctor Required','boolean'=>true]];
@endphp
<div class="w-full min-w-0 space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Diagnostic Tests</h1><p class="mt-1 text-sm text-slate-500">Manage radiology and imaging examinations, prices, and reporting configurations.</p></div>
        @if($canCreate)<button id="addDiagnostic" type="button" class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white"><i data-lucide="plus" class="h-4 w-4"></i>Add Diagnostic Test</button>@endif
    </div>
    <div id="diagnosticFeedback" class="hidden rounded-xl border p-4 text-sm" role="status"></div>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-bold text-[color:var(--theme-primary-ink)]">Search & Filters</h2>
        <form id="diagnosticFilters" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div><label for="filterGroup" class="diagnostic-label">Diagnostic Group</label><select id="filterGroup" name="diagnostic_group_id" class="diagnostic-input"><option value="">All groups</option></select></div>
<div><label for="filterTestName" class="diagnostic-label">Test Name</label><input id="filterTestName" name="test_name" maxlength="200" class="diagnostic-input"></div>
<div><label for="filterServiceCode" class="diagnostic-label">Service Code</label><input id="filterServiceCode" name="service_code" maxlength="50" class="diagnostic-input"></div>
<div><label for="filterModality" class="diagnostic-label">Modality</label><input id="filterModality" name="modality" maxlength="30" class="diagnostic-input"></div>
            <div><label for="filterStatus" class="diagnostic-label">Status</label><select id="filterStatus" name="is_active" class="diagnostic-input"><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select></div>
            <div class="flex gap-2"><button class="rounded-lg bg-[var(--theme-primary)] px-4 py-2.5 text-sm font-semibold text-white">Search</button><button id="resetDiagnosticFilters" type="button" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm">Reset</button></div>
        </form>
    </section>
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold text-[color:var(--theme-primary-ink)]">Diagnostic Tests Directory</h2></div>
        <div class="min-w-0 p-4"><table id="diagnosticTable" class="display w-full" style="width:100%"><thead><tr><th>No.</th>@foreach($columns as $column)<th>{{ $column['label'] }}</th>@endforeach<th>Status</th><th>Actions</th></tr></thead><tbody></tbody></table></div>
    </section>
</div>
<div id="diagnosticModal" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="diagnosticModalTitle" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-3">
    <div class="flex max-h-[94vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white"><h2 id="diagnosticModalTitle" class="text-lg font-bold"></h2><button type="button" data-close-modal aria-label="Close dialog" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button></div>
        <form id="diagnosticForm" class="flex min-h-0 flex-1 flex-col" novalidate>
            <div class="min-h-0 overflow-y-auto p-5">
                <div id="diagnosticFormError" class="mb-4 hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert"></div>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach($fields as $field)
                        @if(isset($field['section']))<h3 class="border-b border-slate-200 pb-2 pt-2 text-sm font-bold text-[color:var(--theme-primary-ink)] md:col-span-2 xl:col-span-3">{{ $field['section'] }}</h3>@continue @endif
                        <div class="{{ ($field['type'] ?? '') === 'textarea' ? 'md:col-span-2 xl:col-span-3' : '' }}">
                            <label for="field_{{ $field['name'] }}" class="diagnostic-label">{{ $field['label'] }} @if($field['required'] ?? false)<span class="text-red-600">*</span>@endif</label>
                            @if(in_array($field['type'], ['select', 'lookup']))
                                <select id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" class="diagnostic-input" @if($field['required'] ?? false) required @endif>
                                    @foreach($field['options'] ?? ['' => 'Select an option'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            @elseif($field['type'] === 'textarea')
                                <textarea id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" rows="14" maxlength="{{ $field['max'] ?? 100000 }}" class="diagnostic-input font-mono" placeholder="Examination:&#10;&#10;Clinical Indication:&#10;&#10;Technique:&#10;&#10;Comparison:&#10;&#10;Findings:&#10;&#10;Impression:&#10;&#10;Recommendations:" required></textarea>
                                <p class="mt-2 text-xs text-slate-500">Plain text only. Use section headings to structure the report. This master template is not a patient report.</p>
                            @else
                                <input id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] }}" class="diagnostic-input" @if(isset($field['max'])) maxlength="{{ $field['max'] }}" @endif @if(isset($field['step'])) min="0" step="{{ $field['step'] }}" max="{{ $field['limit'] ?? '9999999999.99' }}" @endif @if(isset($field['default'])) value="{{ $field['default'] }}" @endif @if($field['required'] ?? false) required @endif>
                            @endif
                            @if(isset($field['help']))<p class="mt-2 text-xs text-slate-500">{{ $field['help'] }}</p>@endif
                            <p data-error="{{ $field['name'] }}" class="mt-1 hidden text-xs text-red-600"></p>
                        </div>
                    @endforeach
                </div>
                <pre id="diagnosticTemplatePreview" class="mt-4 hidden whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-slate-50 p-5 text-sm leading-7 text-slate-700"></pre>
            </div>
            <div class="flex shrink-0 justify-end gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4"><button type="button" data-close-modal class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold">Close</button><button id="saveDiagnostic" class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5 text-sm font-semibold text-white">Save</button></div>
        </form>
    </div>
</div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>
.diagnostic-label{display:block;margin-bottom:6px;font-size:12px;font-weight:600;color:var(--theme-primary-ink)}.diagnostic-input{width:100%;min-width:0;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:9px 11px;color:var(--theme-primary-ink);font-size:13px}.diagnostic-input:disabled{background:#f8fafc;color:var(--theme-primary-ink)}.diagnostic-input[aria-invalid=true]{border-color:var(--theme-accent)}.select2-container{max-width:100%}.select2-container .select2-selection--single{height:42px;border-color:var(--theme-border);border-radius:8px;padding:6px}.select2-container--default .select2-selection--single .select2-selection__arrow{height:40px}#diagnosticTable_wrapper .dataTables_scrollHead th{background:#f1f5f9;color:var(--theme-primary-ink);font-size:12px;white-space:nowrap}#diagnosticTable td{font-size:13px;vertical-align:middle;padding:12px 10px}#diagnosticTable_wrapper .dataTables_filter input,#diagnosticTable_wrapper .dataTables_length select{border:1px solid var(--theme-border);border-radius:7px;padding:7px}#diagnosticTable_wrapper .dataTables_filter,#diagnosticTable_wrapper .dataTables_length{margin-bottom:14px;font-size:13px}.diagnostic-action{border:1px solid var(--theme-border);border-radius:7px;padding:6px 9px;font-size:12px;font-weight:600;color:var(--theme-primary-ink);background:white}.diagnostic-action:hover{background:#f1f5f9}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    const $ = window.jQuery, byId = id => document.getElementById(id);
    const canCreate = @json($canCreate), canEdit = @json($canEdit), fields = @json($fields), columns = @json($columns);
    const indexUrl = @json(route('diagnostic-tests.index')), storeUrl = @json(route('diagnostic-tests.store'));
    const updateUrl = @json(route('diagnostic-tests.update', ['diagnosticTest' => '__ID__']));
    const statusUrl = @json(route('diagnostic-tests.status', ['diagnosticTest' => '__ID__']));
    const lookupUrl = @json(route('diagnostic-tests.lookups', ['type'=>'__TYPE__']));
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const form = byId('diagnosticForm'), modal = byId('diagnosticModal');
    let selected = null, readonly = false, saving = false, statusBusy = false, trigger = null;
    const escapeHtml = value => $('<div>').text(String(value ?? '')).html();
    function notify(message, success = false) {
        const feedback = byId('diagnosticFeedback'); feedback.textContent = message;
        feedback.className = 'rounded-xl border p-4 text-sm ' + (success ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-700');
        if (window.Swal) Swal.fire({icon:success ? 'success' : 'error', title:success ? 'Saved' : 'Unable to complete', text:message, confirmButtonColor:'var(--theme-primary)'});
    }
    function safeError(xhr) {
        if (xhr.status === 403) return 'You do not have permission to perform this action.';
        if ([401,419].includes(xhr.status)) return 'Your session has expired. Please sign in again.';
        return [409,422].includes(xhr.status) ? (xhr.responseJSON?.message || 'Please check the entered values.') : 'Unable to process this diagnostic record. Please try again.';
    }
    function setupLookup(select, type, parent = null) {
        $(select).select2({width:'100%', dropdownParent:parent ? $(parent) : $(document.body), allowClear:true,
            placeholder:type === 'groups' ? 'Search diagnostic groups' : 'Search reporting templates',
            ajax:{url:lookupUrl.replace('__TYPE__', type), dataType:'json', delay:250,
                data:params => ({q:params.term || '', page:params.page || 1, test_id:parent ? (selected?.id || '') : '', include_inactive:parent ? 0 : 1}),
                processResults:response => response,
                transport:(params, success, failure) => { const request = $.ajax(params); request.then(success).fail(xhr => { if (xhr.statusText !== 'abort') notify(safeError(xhr)); failure(xhr); }); return request; }
            }
        });
    }
    fields.filter(field => field.type === 'lookup').forEach(field => setupLookup(form.elements[field.name], field.lookup, modal));
    if (lookupUrl && byId('filterGroup')) setupLookup(byId('filterGroup'), 'groups');
    $.fn.dataTable.ext.errMode = 'none';
    const tableColumns = [{data:null, orderable:false, searchable:false, render:(data,type,row,meta) => meta.settings._iDisplayStart + meta.row + 1}];
    columns.forEach(column => tableColumns.push({data:column.key, defaultContent:'—', render:value => column.boolean ? (value ? 'Yes' : 'No') : escapeHtml(value ?? '—')}));
    tableColumns.push({data:'is_active', render:value => '<span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold '+(value ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600')+'">'+(value ? 'Active' : 'Inactive')+'</span>'});
    tableColumns.push({data:null, orderable:false, searchable:false, render:(data,type,row) => '<div class="flex flex-wrap gap-1.5"><button type="button" class="diagnostic-action" data-action="view">View</button>'+(canEdit ? '<button type="button" class="diagnostic-action" data-action="edit">Edit</button><button type="button" class="diagnostic-action" data-action="status">'+(row.is_active ? 'Deactivate' : 'Activate')+'</button>' : '')+'</div>'});
    const table = $('#diagnosticTable').DataTable({processing:true, serverSide:true, scrollX:true, autoWidth:false, searchDelay:300,
        pageLength:10, lengthMenu:[10,25,50,100], order:[[1,'asc']], columns:tableColumns,
        ajax:{url:indexUrl, headers:{Accept:'application/json'}, data:data => { new FormData(byId('diagnosticFilters')).forEach((value,key) => data[key] = value); },
            error:xhr => { notify(safeError(xhr)); $('#diagnosticTable_processing').hide(); }},
        language:{emptyTable:'No radiology records have been configured.', zeroRecords:'No records match these filters.', processing:'Loading diagnostic records…'},
        drawCallback:() => window.lucide?.createIcons()
    });
    function clearErrors() {
        form.querySelectorAll('[data-error]').forEach(node => {node.textContent=''; node.classList.add('hidden');});
        form.querySelectorAll('[aria-invalid]').forEach(node => node.removeAttribute('aria-invalid'));
        byId('diagnosticFormError').classList.add('hidden');
    }
    function openModal(row = null, viewMode = false) {
        if (!viewMode && !(row ? canEdit : canCreate)) return;
        trigger = document.activeElement; selected=row; readonly=viewMode; form.reset(); clearErrors();
        fields.filter(field => field.name).forEach(field => {
            const input = form.elements[field.name]; input.disabled=readonly;
            if (field.type === 'lookup') {
                const related = field.lookup === 'groups' ? row?.group : row?.template;
                $(input).empty().append(new Option('', '', true, true));
                if (related) { const label = field.lookup === 'groups' ? related.group_code+' — '+related.group_name : related.template_code+' — '+related.template_name; $(input).append(new Option(label+(related.is_active ? '' : ' (inactive, existing assignment)'), related.id, true, true)); }
                $(input).trigger('change');
            } else if (row) input.value = typeof row[field.name] === 'boolean' ? (row[field.name] ? '1' : '0') : (row[field.name] ?? '');
        });
        const content = form.elements.template_content;
        if (content) { content.classList.toggle('hidden', readonly); byId('diagnosticTemplatePreview').textContent = row?.template_content || ''; byId('diagnosticTemplatePreview').classList.toggle('hidden', !readonly); }
        byId('diagnosticModalTitle').textContent = (readonly ? 'View ' : row ? 'Edit ' : 'Add ') + 'Diagnostic Test';
        byId('saveDiagnostic').classList.toggle('hidden', readonly);
        modal.classList.remove('hidden'); modal.classList.add('flex'); modal.setAttribute('aria-hidden','false'); document.body.style.overflow='hidden';
        modal.querySelector('[data-close-modal]').focus();
    }
    function closeModal() { if(saving)return; modal.classList.add('hidden'); modal.classList.remove('flex'); modal.setAttribute('aria-hidden','true'); document.body.style.overflow=''; trigger?.focus(); }
    document.querySelectorAll('[data-close-modal]').forEach(button => button.addEventListener('click',closeModal));
    modal.addEventListener('click',event => {if(event.target===modal)closeModal();});
    document.addEventListener('keydown',event => {
        if(modal.classList.contains('hidden'))return;
        if(event.key==='Escape')closeModal();
        if(event.key==='Tab') { const nodes=Array.from(modal.querySelectorAll('button,input,select,textarea,a[href]')).filter(node=>!node.disabled&&node.getClientRects().length); const first=nodes[0],last=nodes[nodes.length-1]; if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();} }
    });
    byId('addDiagnostic')?.addEventListener('click',() => openModal());
    byId('diagnosticFilters').addEventListener('submit',event => {event.preventDefault();table.ajax.reload();});
    byId('resetDiagnosticFilters').addEventListener('click',() => {byId('diagnosticFilters').reset(); if(byId('filterGroup'))$('#filterGroup').val('').trigger('change'); table.search('').ajax.reload();});
    $('#diagnosticTable tbody').on('click','button[data-action]',async function () {
        const row=table.row($(this).closest('tr')).data(); if(!row)return;
        if(this.dataset.action==='view')return openModal(row,true);
        if(this.dataset.action==='edit')return openModal(row);
        if(!canEdit||statusBusy)return;
        if(!window.Swal)return notify('Status confirmation is unavailable. Please reload the page.');
        statusBusy=true;
        const confirm=await Swal.fire({icon:'question', title:row.is_active ? 'Deactivate this record?' : 'Activate this record?', text:'Existing test assignments and historical records will be preserved.', showCancelButton:true, confirmButtonText:row.is_active ? 'Deactivate' : 'Activate', confirmButtonColor:'var(--theme-primary)'});
        if(!confirm.isConfirmed){statusBusy=false;return;}
        $.ajax({url:statusUrl.replace('__ID__',row.id),method:'PATCH',headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}})
            .done(response=>{notify(response.message,true);table.ajax.reload(null,false);}).fail(xhr=>notify(safeError(xhr))).always(()=>statusBusy=false);
    });
    form.addEventListener('submit',event => {
        event.preventDefault();if(readonly||saving)return;clearErrors();
        const data=$(form).serialize();saving=true;byId('saveDiagnostic').disabled=true;byId('saveDiagnostic').textContent='Saving…';
        $.ajax({url:selected ? updateUrl.replace('__ID__',selected.id) : storeUrl, method:selected ? 'PUT' : 'POST',data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}})
            .done(response=>{saving=false;closeModal();notify(response.message,true);table.ajax.reload(null,false);})
            .fail(xhr=>{ const errors=xhr.responseJSON?.errors || {}; Object.entries(errors).forEach(([name,messages])=>{const node=Array.from(form.querySelectorAll('[data-error]')).find(item=>item.dataset.error===name);if(node){node.textContent=messages[0];node.classList.remove('hidden');form.elements[name]?.setAttribute('aria-invalid','true');}});byId('diagnosticFormError').textContent=safeError(xhr);byId('diagnosticFormError').classList.remove('hidden');})
            .always(()=>{saving=false;byId('saveDiagnostic').disabled=false;byId('saveDiagnostic').textContent='Save';});
    });
});
</script>
@endsection
