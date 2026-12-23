@extends('layouts.app')
@section('title', 'Diagnostic Templates')
@section('content')
@php
    $fields = [
 ['name'=>'template_code','label'=>'Template Code','type'=>'text','max'=>50,'required'=>true],
 ['name'=>'template_name','label'=>'Template Name','type'=>'text','max'=>150,'required'=>true],
 ['name'=>'modality','label'=>'Modality','type'=>'text','max'=>30,'help'=>'Optional imaging classification, such as CT, MRI, US or XR.'],
 ['name'=>'is_active','label'=>'Status','type'=>'select','options'=>[1=>'Active',0=>'Inactive']],
 ['name'=>'template_content','label'=>'Reporting Template Content','type'=>'textarea','required'=>true,'max'=>100000],
];
    $columns = [['key'=>'template_code','label'=>'Template Code'],['key'=>'template_name','label'=>'Template Name'],['key'=>'modality','label'=>'Modality'],['key'=>'tests_count','label'=>'Assigned Tests']];
@endphp
<div class="w-full min-w-0 space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Diagnostic Templates</h1><p class="mt-1 text-sm text-slate-500">Manage reusable structured reporting templates for medical imaging.</p></div>
        @if($canCreate)<button id="addDiagnostic" type="button" class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white"><i data-lucide="plus" class="h-4 w-4"></i>Add Diagnostic Template</button>@endif
    </div>
    <div id="diagnosticFeedback" class="hidden rounded-xl border p-4 text-sm" role="status"></div>
    <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <h2 class="mb-4 font-bold text-[color:var(--theme-primary-ink)]">Search & Filters</h2>
        <form id="diagnosticFilters" class="grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div><label for="filterModality" class="diagnostic-label">Modality</label><input id="filterModality" name="modality" maxlength="30" class="diagnostic-input" placeholder="CT, MRI, US, XR"></div>
            <div><label for="filterStatus" class="diagnostic-label">Status</label><select id="filterStatus" name="is_active" class="diagnostic-input"><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select></div>
            <div class="flex gap-2"><button class="rounded-lg bg-[var(--theme-primary)] px-4 py-2.5 text-sm font-semibold text-white">Search</button><button id="resetDiagnosticFilters" type="button" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm">Reset</button></div>
        </form>
    </section>
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4"><h2 class="font-bold text-[color:var(--theme-primary-ink)]">Diagnostic Templates Directory</h2></div>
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
                        @if($field['name'] === 'template_content')
                        <div class="md:col-span-2 xl:col-span-3"><label for="assignedDiagnosticTests" class="diagnostic-label">Assigned Diagnostic Tests</label><select id="assignedDiagnosticTests" multiple class="diagnostic-input" @disabled(!$canAssign)></select><p class="mt-2 text-xs text-slate-500">Select imaging tests that should use this reporting template. Replacing another template requires confirmation.</p><p data-error="assigned_test_ids" class="mt-1 hidden text-xs text-red-600"></p></div>
                        @endif
                        @if(isset($field['section']))<h3 class="border-b border-slate-200 pb-2 pt-2 text-sm font-bold text-[color:var(--theme-primary-ink)] md:col-span-2 xl:col-span-3">{{ $field['section'] }}</h3>@continue @endif
                        <div class="{{ ($field['type'] ?? '') === 'textarea' ? 'md:col-span-2 xl:col-span-3' : '' }}">
                            <label for="field_{{ $field['name'] }}" class="diagnostic-label">{{ $field['label'] }} @if($field['required'] ?? false)<span class="text-red-600">*</span>@endif</label>
                            @if(in_array($field['type'], ['select', 'lookup']))
                                <select id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" class="diagnostic-input" @if($field['required'] ?? false) required @endif>
                                    @foreach($field['options'] ?? ['' => 'Select an option'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                            @elseif($field['type'] === 'textarea')
                                <textarea id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" rows="14" maxlength="{{ $field['max'] ?? 100000 }}" class="diagnostic-input font-mono" placeholder="Examination:&#10;&#10;Clinical Indication:&#10;&#10;Technique:&#10;&#10;Comparison:&#10;&#10;Findings:&#10;&#10;Impression:&#10;&#10;Recommendations:" required></textarea>
                                <p class="mt-2 text-xs text-slate-500">Formatted master template only. Paste formatting is cleaned and all content is sanitized on the server. No patient findings are supplied.</p>
                            @else
                                <input id="field_{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] }}" class="diagnostic-input" @if(isset($field['max'])) maxlength="{{ $field['max'] }}" @endif @if(isset($field['step'])) min="0" step="{{ $field['step'] }}" max="{{ $field['limit'] ?? '9999999999.99' }}" @endif @if(isset($field['default'])) value="{{ $field['default'] }}" @endif @if($field['required'] ?? false) required @endif>
                            @endif
                            @if(isset($field['help']))<p class="mt-2 text-xs text-slate-500">{{ $field['help'] }}</p>@endif
                            <p data-error="{{ $field['name'] }}" class="mt-1 hidden text-xs text-red-600"></p>
                        </div>
                    @endforeach
                </div>
                <section id="assignedTestsPanel" class="mt-4 hidden rounded-xl border p-4"><h3 class="font-semibold text-[color:var(--theme-primary-ink)]">Assigned Tests: <span id="assignedTestsCount">0</span></h3><ul id="assignedTestsList" class="mt-2 space-y-1 text-sm"></ul><button id="assignedTestsMore" type="button" class="mt-3 hidden rounded-lg border px-3 py-2 text-sm">Load more tests</button></section>
                <div id="reportPreviewPanel" class="mt-4 hidden"><p class="mb-3 text-xs font-semibold uppercase text-slate-500">Master template preview — no patient data</p><div id="diagnosticTemplatePreview" class="report-preview"></div></div>
            </div>
            <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4"><button id="previewReport" type="button" class="rounded-lg border px-4 py-2.5 text-sm">Preview</button><button id="backToEditor" type="button" class="hidden rounded-lg border px-4 py-2.5 text-sm">Back to Editing</button><button id="printReport" type="button" class="rounded-lg border px-4 py-2.5 text-sm">Print Preview</button><button type="button" data-close-modal class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold">Close</button><button id="saveDiagnostic" class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5 text-sm font-semibold text-white">Save</button></div>
        </form>
    </div>
</div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<link rel="stylesheet" href="{{ asset('vendor/summernote/summernote-lite.min.css') }}">
<style>
.note-editor .note-editable,.report-preview{font-family:Arial,Helvetica,sans-serif;font-size:12pt;line-height:1.5;color:var(--theme-primary-ink);background:white}.note-editor .note-editable h1,.report-preview h1{font-size:18pt;font-weight:bold}.note-editor .note-editable h2,.report-preview h2{font-size:14pt;font-weight:bold}.note-editor .note-editable h3,.report-preview h3{font-size:13pt;font-weight:bold}.report-preview{padding:18mm;max-width:210mm;min-height:240mm;margin:auto;border:1px solid var(--theme-border);overflow-wrap:anywhere}.report-preview table{border-collapse:collapse;width:100%}.report-preview td,.report-preview th{border:1px solid #94a3b8;padding:6px}.report-preview ul,.report-preview ol{padding-left:24px;list-style:revert}.note-editor .note-toolbar{position:sticky;top:0;z-index:5}.note-editor .note-editable{max-height:50vh}.note-editor .note-dropdown-menu{z-index:20}.note-editable table td,.note-editable table th{border:1px solid #94a3b8}.report-preview tr{break-inside:avoid}
@page{size:A4 portrait;margin:15mm}
@media print{
 html:has(body.report-printing),body.report-printing{background:#fff!important;margin:0!important;padding:0!important;height:auto!important;min-height:0!important;overflow:visible!important}
 body.report-printing> :not(#radiologyPrintRoot){display:none!important}
 body.report-printing>#radiologyPrintRoot{display:block!important;position:static!important;background:#fff!important;border:0!important;box-shadow:none!important;margin:0!important;padding:0!important;min-height:0!important;height:auto!important;overflow:visible!important}
 #radiologyPrintRoot .report-preview{position:static!important;width:auto!important;max-width:none!important;min-height:0!important;height:auto!important;overflow:visible!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;background:#fff!important}
 #radiologyPrintRoot h1,#radiologyPrintRoot h2,#radiologyPrintRoot h3{break-after:avoid}
 #radiologyPrintRoot table{border-collapse:collapse;max-width:100%;width:100%}
 #radiologyPrintRoot tr{break-inside:avoid}
 #radiologyPrintRoot thead{display:table-header-group}
 #radiologyPrintRoot .report-preview{-webkit-print-color-adjust:exact;print-color-adjust:exact}
}
.diagnostic-label{display:block;margin-bottom:6px;font-size:12px;font-weight:600;color:var(--theme-primary-ink)}.diagnostic-input{width:100%;min-width:0;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:9px 11px;color:var(--theme-primary-ink);font-size:13px}.diagnostic-input:disabled{background:#f8fafc;color:var(--theme-primary-ink)}.diagnostic-input[aria-invalid=true]{border-color:var(--theme-accent)}.select2-container{max-width:100%}.select2-container .select2-selection--single{height:42px;border-color:var(--theme-border);border-radius:8px;padding:6px}.select2-container--default .select2-selection--single .select2-selection__arrow{height:40px}#diagnosticTable_wrapper .dataTables_scrollHead th{background:#f1f5f9;color:var(--theme-primary-ink);font-size:12px;white-space:nowrap}#diagnosticTable td{font-size:13px;vertical-align:middle;padding:12px 10px}#diagnosticTable_wrapper .dataTables_filter input,#diagnosticTable_wrapper .dataTables_length select{border:1px solid var(--theme-border);border-radius:7px;padding:7px}#diagnosticTable_wrapper .dataTables_filter,#diagnosticTable_wrapper .dataTables_length{margin-bottom:14px;font-size:13px}.diagnostic-action{border:1px solid var(--theme-border);border-radius:7px;padding:6px 9px;font-size:12px;font-weight:600;color:var(--theme-primary-ink);background:white}.diagnostic-action:hover{background:#f1f5f9}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="{{ asset('vendor/summernote/summernote-lite.min.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    const $ = window.jQuery, byId = id => document.getElementById(id);
    const canCreate = @json($canCreate), canEdit = @json($canEdit), fields = @json($fields), columns = @json($columns);
    const indexUrl = @json(route('diagnostic-templates.index')), storeUrl = @json(route('diagnostic-templates.store'));
    const updateUrl = @json(route('diagnostic-templates.update', ['diagnosticTemplate' => '__ID__']));
    const statusUrl = @json(route('diagnostic-templates.status', ['diagnosticTemplate' => '__ID__']));
    const lookupUrl = null;
    const canAssign=@json($canAssign), assignmentOptionsUrl=@json(route('diagnostic-templates.assignment-options'));
    let assignmentsLoaded=true, assignmentGeneration=0;
    const $assignments=$('#assignedDiagnosticTests');
    $assignments.select2({width:'100%',multiple:true,dropdownParent:$('#diagnosticModal'),placeholder:'Search service code, test name or diagnostic group',ajax:{url:assignmentOptionsUrl,dataType:'json',delay:250,data:params=>({q:params.term||'',page:params.page||1}),processResults:response=>response}});
    function loadSelections(row){const generation=++assignmentGeneration;$assignments.empty().trigger('change');assignmentsLoaded=!row||!canAssign;if(!row||!canAssign)return;
        function next(page){$.getJSON(assignedUrl.replace('__ID__',row.id),{page}).done(response=>{if(generation!==assignmentGeneration)return;response.data.forEach(test=>$assignments.append(new Option(test.service_code+' — '+test.test_name+' ('+(test.group?.group_name||'')+')',test.id,true,true)));$assignments.trigger('change');if(response.has_more)next(page+1);else assignmentsLoaded=true;}).fail(xhr=>{if(generation===assignmentGeneration)notify('Assigned tests could not load. Saving is blocked to preserve assignments.');});}next(1);
    }
    const previewUrl = @json(route('diagnostic-templates.preview'));
    const assignedUrl = @json(route('diagnostic-templates.assigned-tests', ['diagnosticTemplate'=>'__ID__']));
    let editorReady=false, assignedPage=1, previewRequest=null, editorGeneration=0, pastePending=false;
    const $editor=$('#field_template_content');
    const skeleton=['EXAMINATION','CLINICAL INDICATION','TECHNIQUE','COMPARISON','FINDINGS','IMPRESSION','RECOMMENDATIONS'].map(section=>'<h2>'+section+'</h2><p>[Enter '+section.toLowerCase()+']</p>').join('');
    function editorCode(){return editorReady?$editor.summernote('code'):form.elements.template_content.value;}
    function initializeEditor(html){ const generation=++editorGeneration;
        if(editorReady){$editor.summernote('destroy');editorReady=false;}
        if(!$.fn.summernote){form.elements.template_content.value=html;byId('saveDiagnostic').disabled=true;byId('diagnosticFormError').textContent='The report editor could not load. Your stored content is preserved. Reload before editing or saving.';byId('diagnosticFormError').classList.remove('hidden');return;}
        $editor.summernote({height:450,minHeight:250,dialogsInBody:false,disableDragAndDrop:true,fontNames:['Arial','Helvetica','Times New Roman','Georgia'],fontSizes:['10','11','12','14','16','18','24'],styleTags:['p','h1','h2','h3'],
            toolbar:[['history',['undo','redo']],['style',['style']],['font',['bold','italic','underline','clear']],['size',['fontsize']],['color',['color']],['paragraph',['ul','ol','paragraph']],['table',['table']],['insert',['hr']]],
            callbacks:{onImageUpload:()=>notify('Embedded images are not supported in report templates.'),onPaste:function(event){const clipboard=event.originalEvent?.clipboardData;if(!clipboard)return;event.preventDefault();pastePending=true;const html=clipboard.getData('text/html'),text=clipboard.getData('text/plain');$editor.summernote('saveRange');byId('saveDiagnostic').disabled=true;$.ajax({url:previewUrl,method:'POST',data:{template_content:html||escapeHtml(text).replace(/\r?\n/g,'<br>')},headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).done(response=>{if(editorReady&&generation===editorGeneration){$editor.summernote('restoreRange');$editor.summernote('pasteHTML',response.html);}}).fail(xhr=>notify(safeError(xhr))).always(()=>{if(generation===editorGeneration){pastePending=false;byId('saveDiagnostic').disabled=false;}});}}
        });editorReady=true;$editor.summernote('code',html);byId('saveDiagnostic').disabled=false;
    }
    function loadAssignedTests(reset=false){if(!selected)return;if(reset){assignedPage=1;byId('assignedTestsList').replaceChildren();}const id=selected.id;$.getJSON(assignedUrl.replace('__ID__',id),{page:assignedPage}).done(response=>{if(selected?.id!==id)return;byId('assignedTestsCount').textContent=response.total;response.data.forEach(test=>{const li=document.createElement('li');li.textContent=test.service_code+' — '+test.test_name+' ('+(test.group?.group_name||'')+')'+(test.is_active?'':' (inactive)');byId('assignedTestsList').append(li);});if(!response.total)byId('assignedTestsList').textContent='No diagnostic tests use this template.';byId('assignedTestsMore').classList.toggle('hidden',!response.has_more);}).fail(xhr=>notify(safeError(xhr)));}
    function cleanupReportPrint(){document.body.classList.remove('report-printing');document.getElementById('radiologyPrintRoot')?.remove();}
    async function printSanitizedReport(){
        cleanupReportPrint();
        // Clone only the server-sanitized report. The modal and ERP layout never enter print flow.
        const root=document.createElement('div');root.id='radiologyPrintRoot';root.style.display='none';
        const report=byId('diagnosticTemplatePreview').cloneNode(true);report.removeAttribute('id');
        const brand=document.createElement('div');brand.innerHTML=`<div style="text-align:center;margin-bottom:14px;break-inside:avoid"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="200" height="83" style="display:block;width:200px;height:auto;margin:0 auto 10px"><div style="display:flex;justify-content:space-between;gap:16px;font-size:12px;font-weight:bold"><span>DR. SUMAIT HOSPITAL</span><span>ISBITAALKA DR. SUMAIT</span></div></div>`;root.append(brand,report);document.body.append(root);document.body.classList.add('report-printing');
        try{await Promise.all([...root.querySelectorAll('img')].map(img=>img.decode()));window.print();}catch(error){cleanupReportPrint();notify('Unable to open print preview. Please try again.');}
    }
    function previewReport(print=false){const html=readonly?selected.template_content:editorCode();if(previewRequest)previewRequest.abort();byId('previewReport').disabled=true;byId('printReport').disabled=true;previewRequest=$.ajax({url:previewUrl,method:'POST',data:{template_content:html},headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).done(response=>{byId('diagnosticTemplatePreview').innerHTML=response.html;byId('reportPreviewPanel').classList.remove('hidden');$('.note-editor').hide();$editor.addClass('hidden');byId('backToEditor').classList.toggle('hidden',readonly);if(print){printSanitizedReport();}}).fail(xhr=>{if(xhr.statusText!=='abort')notify(safeError(xhr));}).always(()=>{byId('previewReport').disabled=false;byId('printReport').disabled=false;});}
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
                data:params => ({q:params.term || '', page:params.page || 1, test_id:parent ? (selected?.id || '') : ''}),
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
    tableColumns.push({data:null, orderable:false, searchable:false, render:(data,type,row) => '<div class="flex flex-wrap gap-1.5"><button type="button" class="diagnostic-action" data-action="view">View</button><button type="button" class="diagnostic-action" data-action="assignments">View Assigned Tests</button>'+(canEdit ? '<button type="button" class="diagnostic-action" data-action="edit">Edit</button><button type="button" class="diagnostic-action" data-action="status">'+(row.is_active ? 'Deactivate' : 'Activate')+'</button>' : '')+'</div>'});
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
        loadSelections(row);$assignments.prop('disabled',readonly||!canAssign);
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
        if(editorReady){$editor.summernote('destroy');editorReady=false;}
        content.classList.remove('hidden');
        byId('reportPreviewPanel').classList.add('hidden');byId('backToEditor').classList.add('hidden');
        byId('assignedTestsPanel').classList.toggle('hidden',!readonly);
        if(readonly){content.classList.add('hidden');byId('diagnosticTemplatePreview').innerHTML=row.template_content;byId('reportPreviewPanel').classList.remove('hidden');loadAssignedTests(true);}
        byId('diagnosticModalTitle').textContent = (readonly ? 'View ' : row ? 'Edit ' : 'Add ') + 'Diagnostic Template';
        byId('saveDiagnostic').classList.toggle('hidden', readonly);
        modal.classList.remove('hidden'); modal.classList.add('flex'); modal.setAttribute('aria-hidden','false'); document.body.style.overflow='hidden';
        if(!readonly)initializeEditor(row?.template_content||skeleton);
        modal.querySelector('[data-close-modal]').focus();
    }
    function closeModal() { if(saving)return;++editorGeneration;pastePending=false;if(previewRequest)previewRequest.abort();if(editorReady){$editor.summernote('destroy');editorReady=false;}cleanupReportPrint();modal.classList.add('hidden'); modal.classList.remove('flex'); modal.setAttribute('aria-hidden','true'); document.body.style.overflow=''; trigger?.focus(); }
    byId('previewReport').addEventListener('click',()=>previewReport());
    byId('printReport').addEventListener('click',()=>previewReport(true));
    byId('backToEditor').addEventListener('click',()=>{byId('reportPreviewPanel').classList.add('hidden');byId('backToEditor').classList.add('hidden');if(editorReady)$('.note-editor').show();else $editor.removeClass('hidden');});
    byId('assignedTestsMore').addEventListener('click',()=>{assignedPage++;loadAssignedTests();});
    window.addEventListener('afterprint',cleanupReportPrint);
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
        if(this.dataset.action==='view'||this.dataset.action==='assignments')return openModal(row,true);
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
        if(pastePending)return notify('Please wait while pasted formatting is cleaned.');if(!editorReady)return notify('The report editor is unavailable. Reload before saving to preserve formatting.');
        form.elements.template_content.value=editorCode();
        if(canAssign&&!assignmentsLoaded)return notify('Please wait until assigned tests finish loading.');
        let data=$(form).serialize();if(canAssign){data+='&assignments_present=1';($assignments.val()||[]).forEach(id=>data+='&assigned_test_ids[]='+encodeURIComponent(id));}saving=true;byId('saveDiagnostic').disabled=true;byId('saveDiagnostic').textContent='Saving…';
        $.ajax({url:selected ? updateUrl.replace('__ID__',selected.id) : storeUrl, method:selected ? 'PUT' : 'POST',data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}})
            .done(response=>{saving=false;closeModal();notify(response.message,true);table.ajax.reload(null,false);})
            .fail(async xhr=>{ if(xhr.status===409&&xhr.responseJSON?.assignment_conflicts){saving=false;byId('saveDiagnostic').disabled=false;byId('saveDiagnostic').textContent='Save';if(!window.Swal)return notify('Replacement confirmation is unavailable. No assignments were changed.');const conflicts=xhr.responseJSON.assignment_conflicts;const confirmation=await Swal.fire({icon:'warning',title:'Replace existing template assignments?',text:conflicts.map(item=>item.label).join(', '),showCancelButton:true,confirmButtonText:'Replace assignments',confirmButtonColor:'var(--theme-primary)'});if(confirmation.isConfirmed){const hidden=[];conflicts.forEach(item=>{const input=document.createElement('input');input.type='hidden';input.name='confirmed_reassign_ids[]';input.value=item.id;form.append(input);hidden.push(input);});form.requestSubmit();hidden.forEach(input=>input.remove());}return;} const errors=xhr.responseJSON?.errors || {}; Object.entries(errors).forEach(([name,messages])=>{const node=Array.from(form.querySelectorAll('[data-error]')).find(item=>item.dataset.error===name);if(node){node.textContent=messages[0];node.classList.remove('hidden');form.elements[name]?.setAttribute('aria-invalid','true');}});byId('diagnosticFormError').textContent=safeError(xhr);byId('diagnosticFormError').classList.remove('hidden');})
            .always(()=>{saving=false;byId('saveDiagnostic').disabled=false;byId('saveDiagnostic').textContent='Save';});
    });
});
</script>
@endsection
