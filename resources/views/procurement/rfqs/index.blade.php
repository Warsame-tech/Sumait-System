@extends('layouts.app')

@section('title', 'RFQ Management')

@section('content')
    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">RFQ Management</h1><p class="mt-1 text-sm text-slate-500">Prepare and issue requests for quotation from approved purchase requests.</p></div>
            @if($canCreate)<button id="addRfqButton" type="button" class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[var(--theme-secondary)]"><i data-lucide="plus" class="h-4 w-4"></i>New RFQ</button>@endif
        </div>
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach(['draft'=>'Draft','issued'=>'Issued','closed'=>'Closed','cancelled'=>'Cancelled'] as $value=>$text)<div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs font-medium text-slate-500">{{ $text }}</p><p data-summary="{{ $value }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>@endforeach
        </div>
        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-5"><h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]"><i data-lucide="file-question" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>RFQ Directory</h2></div>
            <div class="min-w-0 p-3 md:p-5">
                <div class="mb-5 flex flex-wrap items-end gap-3">
                    <label class="rfq-label">Status<select id="rfqStatusFilter" class="rfq-input mt-1.5 w-44"><option value="">All statuses</option>@foreach(['draft','issued','closed','cancelled'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></label>
                    <label class="rfq-label">Date From<input id="rfqDateFrom" class="rfq-input mt-1.5" type="date"></label>
                    <label class="rfq-label">Date To<input id="rfqDateTo" class="rfq-input mt-1.5" type="date"></label>
                    <button id="resetRfqFilters" type="button" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-[color:var(--theme-primary-ink)]">Reset Filters</button>
                </div>
                <table id="rfqsTable" class="display stripe hover w-full" style="width:100%" aria-label="Requests for quotation"><thead><tr>@foreach(['RFQ Number','RFQ Date','Purchase Request','Quotation Deadline','Items','Suppliers','Status','Actions'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead><tbody></tbody></table>
            </div>
        </section>
    </div>

    <div id="rfqEditModal" class="rfq-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="rfqEditTitle">
        <div class="rfq-panel">
            <div class="rfq-modal-header"><div class="flex items-center gap-3"><div class="rounded-lg bg-white/10 p-2.5"><i data-lucide="file-question" class="h-5 w-5"></i></div><div><h2 id="rfqEditTitle" class="text-lg font-semibold">New RFQ</h2><p class="text-xs text-slate-200">Approved items and supplier invitations</p></div></div><button type="button" data-close-rfq="rfqEditModal" aria-label="Close modal" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button></div>
            <form id="rfqForm" class="rfq-modal-form" novalidate>@csrf<input type="hidden" id="rfqId">
                <div class="rfq-modal-body space-y-5 p-5 sm:p-6">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="rfq-label">RFQ Number<input id="rfqNumber" class="rfq-input mt-1.5 w-full" value="Generated on save" disabled></label>
                        <label class="rfq-label">RFQ Date <span class="text-red-500">*</span><input id="rfqDate" class="rfq-input mt-1.5 w-full" type="date" required></label>
                        <label class="rfq-label">Quotation Deadline <span class="text-red-500">*</span><input id="rfqDeadline" class="rfq-input mt-1.5 w-full" type="date" required></label>
                        <label class="rfq-label sm:col-span-2 lg:col-span-3">Approved Purchase Request <span class="text-red-500">*</span><select id="rfqPurchaseRequest" class="mt-1.5 w-full"><option value="">Search approved purchase request</option></select></label>
                        <label class="rfq-label sm:col-span-2 lg:col-span-3">Suppliers <span class="text-red-500">*</span><select id="rfqSuppliers" class="mt-1.5 w-full" multiple></select></label>
                        <label class="rfq-label sm:col-span-2 lg:col-span-3">Remarks<textarea id="rfqRemarks" rows="2" maxlength="5000" class="rfq-input mt-1.5 w-full"></textarea></label>
                    </div>
                    <dl id="rfqPrSummary" class="hidden grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-4"></dl>
                    <section class="overflow-hidden rounded-xl border border-slate-200">
                        <div class="border-b border-slate-200 bg-slate-50 px-4 py-3"><h3 class="text-sm font-semibold text-[color:var(--theme-primary-ink)]">Approved Items</h3><p id="rfqAllocationMessage" class="mt-1 text-xs text-slate-500" role="status">Select an approved Purchase Request to load its available items.</p></div>
                        <div class="overflow-x-auto"><table class="rfq-lines w-full min-w-[1000px] text-sm"><thead><tr>@foreach(['Include','Item','Unit','Approved','Other RFQs','Available','Est. Unit Cost','Approved Est. Total','RFQ Quantity','Remarks'] as $heading)<th>{{ $heading }}</th>@endforeach</tr></thead><tbody id="rfqEditItems"></tbody></table></div>
                    </section>
                </div>
                <div class="rfq-modal-footer"><button type="button" data-close-rfq="rfqEditModal" class="rfq-secondary">Cancel</button><button id="saveRfqButton" type="submit" class="rfq-primary">Save Draft</button></div>
            </form>
        </div>
    </div>

    <div id="rfqViewModal" class="rfq-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="rfqViewTitle">
        <div class="rfq-panel">
            <div class="rfq-modal-header"><div class="flex items-center gap-3"><div class="rounded-lg bg-white/10 p-2.5"><i data-lucide="file-text" class="h-5 w-5"></i></div><h2 id="rfqViewTitle" class="text-lg font-semibold">RFQ Details</h2></div><button type="button" data-close-rfq="rfqViewModal" aria-label="Close modal" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button></div>
            <div class="rfq-modal-body p-5 sm:p-6"><article id="rfqReport" class="rfq-report">
                <div class="erp-document-letterhead" style="text-align:center;margin-bottom:14px;break-inside:avoid"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="200" height="83" style="display:block;width:200px;height:auto;margin:0 auto 10px"><div style="display:flex;justify-content:space-between;gap:16px;font-size:12px;font-weight:bold"><span>DR. SUMAIT HOSPITAL</span><span>ISBITAALKA DR. SUMAIT</span></div></div><header class="mb-5 border-b border-slate-200 pb-4"><p class="text-xs font-bold uppercase tracking-wider text-[color:var(--theme-secondary-ink)]">Dr. Sumait Hospital</p><h2 class="mt-1 text-2xl font-bold text-[color:var(--theme-primary-ink)]">Request for Quotation</h2><p id="reportNumber" class="mt-1 text-sm font-semibold text-[color:var(--theme-primary-ink)]"></p></header>
                <dl id="rfqReportInfo" class="mb-5 grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3"></dl>
                <h3 class="mb-2 text-sm font-bold text-[color:var(--theme-primary-ink)]">Requested Items</h3><div class="overflow-x-auto"><table class="rfq-lines w-full text-sm"><thead><tr><th>Item Code / Name</th><th>Unit</th><th>Quantity</th><th>Remarks</th></tr></thead><tbody id="rfqReportItems"></tbody></table></div>
                <h3 class="mb-2 mt-5 text-sm font-bold text-[color:var(--theme-primary-ink)]">Selected Suppliers</h3><div id="rfqReportSuppliers" class="grid gap-3 sm:grid-cols-2"></div>
                <section class="mt-5"><h3 class="text-sm font-bold text-[color:var(--theme-primary-ink)]">Remarks</h3><p id="rfqReportRemarks" class="mt-1 whitespace-pre-wrap text-sm text-slate-700"></p></section>
                <section id="rfqDecisionDetails" class="mt-5 rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm"></section>
            </article></div>
            <div class="rfq-modal-footer"><button type="button" data-close-rfq="rfqViewModal" class="rfq-secondary">Close</button><button id="printRfqButton" type="button" class="rfq-primary inline-flex items-center gap-2"><i data-lucide="printer" class="h-4 w-4"></i>Print RFQ</button></div>
        </div>
    </div>

    <div id="rfqActionModal" class="rfq-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="rfqActionTitle">
        <div class="rfq-panel" style="max-width:640px">
            <div class="rfq-modal-header"><h2 id="rfqActionTitle" class="text-lg font-semibold"></h2><button type="button" data-close-rfq="rfqActionModal" aria-label="Close modal" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button></div>
            <form id="rfqActionForm" class="rfq-modal-form" novalidate><div class="rfq-modal-body space-y-4 p-5 sm:p-6"><dl id="rfqActionInfo" class="space-y-3"></dl><p id="rfqActionHint" class="text-sm text-slate-600"></p><label id="rfqCancelReasonField" class="rfq-label">Cancellation Reason <span class="text-red-500">*</span><textarea id="rfqCancelReason" rows="3" maxlength="5000" class="rfq-input mt-1.5 w-full"></textarea></label></div><div class="rfq-modal-footer"><button type="button" data-close-rfq="rfqActionModal" class="rfq-secondary">Close</button><button id="confirmRfqAction" type="submit" class="rfq-primary"></button></div></form>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>

        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #rfqsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #rfqsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #rfqsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #rfqsTable tbody tr:hover {
            background: #f8fafc;
        }

        #rfqsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #rfqsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #rfqsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #rfqsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #rfqsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #rfqsTable_wrapper .dataTables_length,
        #rfqsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #rfqsTable_wrapper .dataTables_length select,
        #rfqsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #rfqsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #rfqsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #rfqsTable_wrapper .dataTables_info,
        #rfqsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #rfqsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #rfqsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #rfqsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #rfqEditModal .select2-container {
            width: 100% !important;
        }

        #rfqEditModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #rfqEditModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #rfqEditModal .select2-container--default
        .select2-selection--single
        .select2-selection__arrow {
            height: 40px;
        }

        /*
        |--------------------------------------------------------------------------
        | RESPONSIVE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 767px) {
            #rfqsTable_wrapper .dataTables_length,
            #rfqsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #rfqsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #rfqsTable_wrapper .dataTables_info,
            #rfqsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }

        #rfqEditModal .select2-dropdown{border:1px solid var(--theme-border);box-shadow:0 8px 24px #23699A1a}
        #rfqEditModal .select2-results__options{max-height:220px;overflow-y:auto}
        #rfqEditModal .select2-results__option{padding:10px 12px;white-space:normal;overflow-wrap:anywhere}
        #rfqEditModal .select2-search__field{min-height:36px;border-radius:6px}
        #rfqEditModal .rfq-pr-result{line-height:1.5}
        #rfqEditModal .select2-container--open{z-index:105}
        .rfq-label{display:block;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}
        .rfq-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}
        .rfq-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.rfq-input:disabled{background:#f8fafc;color:var(--theme-primary-ink)}
        .rfq-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;align-items:center;justify-content:center;background:#0f172a99}
        .rfq-overlay.hidden{display:none}.rfq-overlay:not(.hidden){display:flex}.rfq-panel{display:flex;flex-direction:column;width:100%;max-width:1280px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}
        .rfq-modal-header{display:flex;flex-shrink:0;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);padding:16px 24px;color:var(--theme-primary-text)}.rfq-modal-form{display:flex;min-height:0;flex:1 1 auto;flex-direction:column;overflow:hidden}.rfq-modal-body{min-height:0;flex:1 1 auto;overflow-y:auto}.rfq-modal-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}
        .rfq-primary,.rfq-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.rfq-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.rfq-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:#fff}.rfq-overlay button:disabled{opacity:.5;cursor:wait}
        .rfq-lines{border-collapse:collapse}.rfq-lines th{background:#f8fafc;color:var(--theme-primary-ink);text-align:left;padding:12px;font-size:12px;font-weight:700}.rfq-lines td{padding:12px;border-top:1px solid var(--theme-border);color:var(--theme-primary-ink);vertical-align:top}.rfq-lines input[type=number]{width:135px}.rfq-lines .line-remarks{min-width:170px}
        #rfqEditModal .select2-container{width:100%!important;max-width:100%;margin-top:6px}#rfqEditModal .select2-selection--multiple{min-height:44px;border:1px solid var(--theme-border);border-radius:8px;padding:4px}#rfqEditModal .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}#rfqEditModal .select2-selection__rendered{font-size:13px}#rfqEditModal .select2-selection--single .select2-selection__rendered{line-height:40px;padding-left:12px}#rfqEditModal .select2-selection__arrow{height:40px}
        #rfqsTable_wrapper{max-width:100%;overflow:hidden}#rfqsTable_wrapper .dataTables_scrollBody{overflow-x:auto!important}#rfqPrintRoot{display:none}
        @media(max-width:767px){.rfq-overlay{padding:12px}.rfq-panel{max-height:calc(100dvh - 24px)}.rfq-modal-header,.rfq-modal-footer{padding:16px}}
        @media print{
            @page{size:A4 portrait;margin:15mm}html,body{margin:0!important;padding:0!important;background:#fff!important;color:#111!important}body> :not(#rfqPrintRoot){display:none!important}#rfqPrintRoot{display:block!important;position:static!important;height:auto!important;min-height:0!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important;background:#fff!important;font:10pt Arial,sans-serif}#rfqPrintRoot *{box-shadow:none!important}#rfqPrintRoot h2{font-size:18pt}#rfqPrintRoot h3{margin:14pt 0 6pt}#rfqPrintRoot dl{display:grid;grid-template-columns:1fr 1fr;gap:8pt;margin-bottom:14pt}#rfqPrintRoot dt{color:#555;font-size:9pt}#rfqPrintRoot dd{margin:2pt 0 0}#rfqPrintRoot table{border-collapse:collapse;width:100%}#rfqPrintRoot th,#rfqPrintRoot td{padding:7pt 5pt;text-align:left;border:1px solid #ccc;font-size:9pt}#rfqPrintRoot th{background:white;color:#111}#rfqPrintRoot thead{display:table-header-group}#rfqPrintRoot tr{break-inside:avoid}#rfqPrintRoot .overflow-x-auto{overflow:visible!important}#rfqPrintRoot p{white-space:pre-wrap}#rfqPrintRoot header{border-bottom:1px solid #aaa;padding-bottom:10pt;margin-bottom:12pt}
        }
    </style>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded',function(){
            'use strict';
            const base=@json(route('procurement.rfqs.index')),csrf=@json(csrf_token());
            const canCreate=@json($canCreate),canEdit=@json($canEdit),canApprove=@json($canApprove);
            let table,busy=false,loading=false,allocationLoading=false,editSequence=0,allocationRequest=null,lastFocus=null,currentAction=null,currentRecord=null;
            const escape=v=>$('<div>').text(v??'').html(), title=v=>String(v||'').replace(/\b\w/g,c=>c.toUpperCase()),date=v=>v?new Date(v).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'—';
            const notify=(message,success=false)=>Swal.fire({icon:success?'success':'error',text:message,confirmButtonColor:'var(--theme-secondary)'});
            const colors={draft:'bg-slate-100 text-slate-700',issued:'bg-blue-100 text-blue-700',closed:'bg-green-100 text-green-700',cancelled:'bg-red-100 text-red-700'};
            function open(id,show){const modal=document.getElementById(id);modal.classList.toggle('hidden',!show);modal.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.rfq-overlay:not(.hidden)')?'hidden':'';if(show){modal.querySelector('button').focus({preventScroll:true});modal.querySelector('.rfq-modal-body').scrollTop=0;}else lastFocus?.focus({preventScroll:true});}
            function setBusy(value){busy=value;$('.rfq-overlay button').prop('disabled',value);$('#saveRfqButton').prop('disabled',value||allocationLoading);}
            function error(xhr){if(xhr.statusText==='abort')return;const r=xhr.responseJSON;notify(r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||'The RFQ operation could not be completed. Please refresh and try again.');}
            function ajax(url,method,data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(error);}
            function info(name,value){return `<div><dt class="text-xs text-slate-500">${escape(name)}</dt><dd class="mt-1 text-sm font-medium text-[color:var(--theme-primary-ink)]">${escape(value||'—')}</dd></div>`;}
            function today(){return window.HospitalTime.today();}
            function reset(){if(allocationRequest)allocationRequest.abort();editSequence++;allocationLoading=false;$('#saveRfqButton').prop('disabled',busy);loading=true;document.getElementById('rfqForm').reset();$('#rfqId').val('');$('#rfqNumber').val('Generated on save');$('#rfqDate').val(today());$('#rfqDeadline').val('');$('#rfqPurchaseRequest').empty().append(new Option('Search approved purchase request','')).trigger('change');$('#rfqSuppliers').empty().trigger('change');$('#rfqEditItems').empty();$('#rfqPrSummary').empty().addClass('hidden');$('#rfqAllocationMessage').text('Select an approved Purchase Request to load its available items.');loading=false;}
            // Register modal controls before DataTables initializes.
            document.getElementById('addRfqButton')?.addEventListener('click',function(){if(!canCreate||busy)return;lastFocus=this;reset();$('#rfqEditTitle').text('New RFQ');open('rfqEditModal',true);});
            document.querySelectorAll('[data-close-rfq]').forEach(button=>button.addEventListener('click',()=>{if(!busy)open(button.dataset.closeRfq,false);}));
            document.querySelectorAll('.rfq-overlay').forEach(modal=>modal.addEventListener('click',e=>{if(e.target===modal&&!busy)open(modal.id,false);}));
            document.addEventListener('keydown',event=>{const modal=document.querySelector('.rfq-overlay:not(.hidden)');if(!modal||Swal.isVisible())return;if(event.key==='Escape'&&!busy)open(modal.id,false);if(event.key==='Tab'){const list=[...modal.querySelectorAll('button:not(:disabled),input:not(:disabled):not([type=hidden]),textarea:not(:disabled),select:not(:disabled)')].filter(e=>e.offsetParent!==null);if(event.shiftKey&&document.activeElement===list[0]){event.preventDefault();list[list.length-1].focus();}else if(!event.shiftKey&&document.activeElement===list[list.length-1]){event.preventDefault();list[0].focus();}}});
            if($.fn.select2){$('#rfqPurchaseRequest').select2({width:'100%',dropdownParent:$('#rfqEditModal'),placeholder:'Search approved purchase request',ajax:{url:base+'/purchase-requests',delay:250,data:p=>({q:p.term,page:p.page||1,rfq_id:$('#rfqId').val()||undefined}),processResults:r=>r},templateResult:pr=>{if(pr.loading)return pr.text;const result=$('<div class="rfq-pr-result">');$('<div class="font-medium">').text(pr.text).appendTo(result);if(pr.requester)$('<div class="text-xs opacity-80">').text('Requested by: '+pr.requester).appendTo(result);return result;}});$('#rfqSuppliers').select2({width:'100%',dropdownParent:$('#rfqEditModal'),placeholder:'Search active suppliers',ajax:{url:base+'/suppliers',delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}});}
            function loadItems(prId,existing=[]){
                const sequence=++editSequence;if(allocationRequest)allocationRequest.abort();$('#rfqEditItems').empty();if(!prId){$('#rfqAllocationMessage').text('Select an approved Purchase Request.');return;}
                allocationLoading=true;$('#saveRfqButton').prop('disabled',true);$('#rfqAllocationMessage').text('Loading approved quantities…');
                allocationRequest=ajax(base+'/purchase-requests/'+prId+'/items','GET',{rfq_id:$('#rfqId').val()||undefined}).done(response=>{
                    if(sequence!==editSequence)return;const pr=response.purchase_request;$('#rfqPrSummary').html([['Department',pr.department],['Requested By',pr.requester],['PR Items',String(pr.items_count)],['PR Estimated Total (USD)','$'+pr.estimated_total]].map(([n,v])=>info(n,v)).join('')).removeClass('hidden');const option=$('#rfqPurchaseRequest option:selected');option.text(pr.text);$('#rfqPurchaseRequest').trigger('change.select2');const selected=new Map(existing.map(l=>[Number(l.purchase_request_item_id),l]));
                    response.items.forEach(line=>{const previous=selected.get(Number(line.purchase_request_item_id)),available=Number(line.available_quantity),include=existing.length?!!previous:available>0;const row=$('<tr>').attr('data-line',line.purchase_request_item_id).attr('data-available',line.available_quantity);const cell=v=>$('<td>').text(v??'—').appendTo(row);
                        $('<td>').append($('<input type="checkbox" class="include-line">').prop('checked',include).prop('disabled',available<=0)).appendTo(row);cell((line.item_code||'')+' — '+line.item_name);cell(line.unit);cell(line.approved_quantity);cell(line.committed_quantity);cell(line.available_quantity);cell(Number(line.estimated_unit_cost||0).toFixed(4));cell(Number(line.approved_estimated_total||0).toFixed(4));
                        $('<td>').append($('<input type="number" min="0.001" step="0.001" class="rfq-input line-quantity">').attr('max',line.available_quantity).val(previous?.quantity??line.available_quantity).prop('disabled',!include||available<=0)).appendTo(row);
                        $('<td>').append($('<input class="rfq-input line-remarks" maxlength="2000">').val(previous?.remarks||'')).appendTo(row);$('#rfqEditItems').append(row);
                    });
                    $('#rfqAllocationMessage').text(response.items.length?'Available quantities exclude allocations to other Draft, Issued and Closed RFQs. Cancelled RFQs release their allocations.':'This Purchase Request has no positive approved items.');
                }).always(()=>{if(sequence===editSequence){allocationLoading=false;$('#saveRfqButton').prop('disabled',busy);}});
            }
            $('#rfqPurchaseRequest').on('change',function(){if(!loading)loadItems(this.value);});
            $('#rfqEditItems').on('change','.include-line',function(){$(this).closest('tr').find('.line-quantity').prop('disabled',!this.checked);});
            function edit(id){ajax(base+'/'+id,'GET').done(response=>{const record=response.data;if(record.status!=='draft'){notify('Only draft RFQs can be edited.');return;}reset();loading=true;$('#rfqId').val(id);$('#rfqNumber').val(record.rfq_no);$('#rfqDate').val(String(record.rfq_date).slice(0,10));$('#rfqDeadline').val(String(record.quotation_deadline).slice(0,10));$('#rfqRemarks').val(record.remarks);$('#rfqPurchaseRequest').append(new Option(record.purchase_request.request_no,record.purchase_request_id,true,true)).trigger('change');record.invitations.forEach(s=>$('#rfqSuppliers').append(new Option(s.supplier_code+' — '+s.supplier_name,s.supplier_id,true,true)));$('#rfqSuppliers').trigger('change');loading=false;$('#rfqEditTitle').text('Edit '+record.rfq_no);loadItems(record.purchase_request_id,record.items);open('rfqEditModal',true);});}
            document.getElementById('rfqForm').addEventListener('submit',event=>{event.preventDefault();if(busy||allocationLoading)return;const items=[];let invalid=false;$('#rfqEditItems tr').each(function(){if(!$(this).find('.include-line').prop('checked'))return;const raw=$(this).find('.line-quantity').val();if(!/^\d+(?:\.\d{1,3})?$/.test(raw)||Number(raw)<=0||Number(raw)>Number(this.dataset.available))invalid=true;items.push({purchase_request_item_id:Number(this.dataset.line),quantity:raw,remarks:$(this).find('.line-remarks').val()});});if(invalid||!items.length){notify('Select approved items and enter positive quantities within their available limits.');return;}const suppliers=$('#rfqSuppliers').val()||[];if(!suppliers.length){notify('Select at least one active supplier.');return;}setBusy(true);const id=$('#rfqId').val();ajax(id?base+'/'+id:base,id?'PUT':'POST',{rfq_date:$('#rfqDate').val(),quotation_deadline:$('#rfqDeadline').val(),purchase_request_id:$('#rfqPurchaseRequest').val(),supplier_ids:suppliers,remarks:$('#rfqRemarks').val(),items}).done(r=>{open('rfqEditModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
            function report(record){currentRecord=record;$('#rfqViewTitle').text(record.rfq_no);$('#reportNumber').text(record.rfq_no);$('#rfqReportInfo').html([['RFQ Date',String(record.rfq_date).slice(0,10)],['Quotation Deadline',String(record.quotation_deadline).slice(0,10)],['Purchase Request',record.purchase_request?.request_no],['Status',title(record.status)],['Prepared By',record.creator?.username]].map(([n,v])=>info(n,v)).join(''));$('#rfqReportItems').empty();record.items.forEach(line=>{const row=$('<tr>');[line.item_code+' — '+line.item_name,line.unit,line.quantity,line.remarks||'—'].forEach(value=>$('<td>').text(value).appendTo(row));$('#rfqReportItems').append(row);});$('#rfqReportSuppliers').empty();record.invitations.forEach(s=>{const card=$('<section class="rounded-lg border border-slate-200 p-3">');$('<p class="text-sm font-semibold text-[color:var(--theme-primary-ink)]">').text(s.supplier_code+' — '+s.supplier_name).appendTo(card);[s.contact_person,s.phone,s.email,s.address].filter(Boolean).forEach(v=>$('<p class="mt-1 whitespace-pre-wrap text-sm text-slate-600">').text(v).appendTo(card));$('#rfqReportSuppliers').append(card);});$('#rfqReportRemarks').text(record.remarks||'—');const decisions=[];if(record.issued_at)decisions.push(['Issued By',record.issuer?.username],['Issued At',date(record.issued_at)]);if(record.closed_at)decisions.push(['Closed By',record.closer?.username],['Closed At',date(record.closed_at)]);if(record.cancelled_at)decisions.push(['Cancelled By',record.canceller?.username],['Cancelled At',date(record.cancelled_at)],['Cancellation Reason',record.cancellation_reason]);$('#rfqDecisionDetails').html(decisions.map(([n,v])=>`<p class="mb-1"><strong>${escape(n)}:</strong> ${escape(v||'—')}</p>`).join('')).toggle(decisions.length>0);open('rfqViewModal',true);}
            function action(id,type){ajax(base+'/'+id,'GET').done(response=>{currentRecord=response.data;currentAction=type;$('#rfqActionTitle').text(title(type)+' '+currentRecord.rfq_no);$('#confirmRfqAction').text(title(type)+' RFQ');$('#rfqActionInfo').html([['RFQ Number',currentRecord.rfq_no],['Purchase Request',currentRecord.purchase_request?.request_no],['Quotation Deadline',String(currentRecord.quotation_deadline).slice(0,10)],['Selected Suppliers',currentRecord.invitations.map(s=>s.supplier_name).join(', ')]].map(([n,v])=>info(n,v)).join(''));$('#rfqCancelReasonField').toggle(type==='cancel');$('#rfqCancelReason').val('');$('#rfqActionHint').text(type==='issue'?'Issue this RFQ for the selected suppliers. Draft editing will be locked.':type==='close'?'Close the quotation request. Its allocated quantities remain reserved for this sourcing request.':'Cancel this RFQ and release its allocated quantities.');open('rfqActionModal',true);});}
            document.getElementById('rfqActionForm').addEventListener('submit',async event=>{event.preventDefault();if(busy||!currentRecord)return;const reason=$('#rfqCancelReason').val().trim();if(currentAction==='cancel'&&!reason){notify('Enter a cancellation reason.');return;}setBusy(true);const confirmation=await Swal.fire({title:title(currentAction)+' RFQ?',text:currentRecord.rfq_no,icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!confirmation.isConfirmed){setBusy(false);return;}ajax(base+'/'+currentRecord.id+'/'+currentAction,'POST',{reason:currentAction==='cancel'?reason:undefined}).done(r=>{open('rfqActionModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
            function cleanPrint(){document.getElementById('rfqPrintRoot')?.remove();}
            $('#printRfqButton').on('click',async()=>{cleanPrint();const root=document.createElement('div');root.id='rfqPrintRoot';const content=document.getElementById('rfqReport').cloneNode(true);content.removeAttribute('id');content.querySelectorAll('[id]').forEach(e=>e.removeAttribute('id'));root.append(content);document.body.append(root);try{await Promise.all([...root.querySelectorAll('img')].map(img=>img.decode()));window.print();}catch(e){cleanPrint();notify('The hospital logo could not load. Reload and try again.');}});window.addEventListener('afterprint',cleanPrint);
            if(!$.fn.DataTable){notify('The RFQ directory could not load. Please reload the page.');return;}const text=$.fn.dataTable.render.text();
            table=$('#rfqsTable').DataTable({processing:true,serverSide:true,autoWidth:false,scrollX:true,paging:true,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'desc']],ajax:{url:base,data:d=>{d.status=$('#rfqStatusFilter').val();d.date_from=$('#rfqDateFrom').val();d.date_to=$('#rfqDateTo').val();},dataSrc:r=>{document.querySelectorAll('[data-summary]').forEach(e=>e.textContent=Number(r.summary?.[e.dataset.summary]||0).toLocaleString());return r.data;},error},columns:[{data:'rfq_no',render:text},{data:'rfq_date',render:text},{data:'purchase_request_no',render:text},{data:'quotation_deadline',render:text},{data:'items_count'},{data:'suppliers_count'},{data:'status',render:v=>`<span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold ${colors[v]||''}">${escape(title(v))}</span>`},{data:null,orderable:false,searchable:false,render:r=>{const button=(action,label,icon)=>`<button type="button" data-action="${action}" data-id="${Number(r.id)}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]"><i data-lucide="${icon}" class="h-3.5 w-3.5"></i>${label}</button>`;let buttons=button('view','View / Print','eye');if(r.status==='draft'&&canEdit)buttons+=button('edit','Edit','pencil');if(r.status==='draft'&&canApprove)buttons+=button('issue','Issue','send');if(r.status==='issued'&&canApprove)buttons+=button('close','Close','check-circle');if((r.status==='draft'&&canEdit)||(r.status==='issued'&&canApprove))buttons+=button('cancel','Cancel','ban');return `<div class="flex gap-2">${buttons}</div>`;}}],drawCallback:()=>{window.lucide?.createIcons();document.querySelectorAll('#rfqsTable_wrapper .dataTables_scrollBody,#rfqsTable_wrapper .dataTables_scrollHead').forEach(e=>e.scrollLeft=0);},language:{emptyTable:'No RFQs match the selected filters.'}});
            $('#rfqsTable').on('click','button[data-action]',function(){if(busy)return;lastFocus=this;const id=this.dataset.id,type=this.dataset.action;if(type==='edit'){edit(id);return;}if(type==='view'){ajax(base+'/'+id,'GET').done(r=>report(r.data));return;}action(id,type);});$('#rfqStatusFilter,#rfqDateFrom,#rfqDateTo').on('change',()=>table.ajax.reload());$('#resetRfqFilters').on('click',()=>{$('#rfqStatusFilter,#rfqDateFrom,#rfqDateTo').val('');table.search('').ajax.reload();});window.addEventListener('resize',()=>table.columns.adjust());window.lucide?.createIcons();
        });
    </script>
@endsection
