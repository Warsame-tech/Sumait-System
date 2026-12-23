@extends('layouts.app')
@section('title','Purchase Requests')
@section('content')
<div class="w-full min-w-0 max-w-none space-y-5 pb-8 procurement-page">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Purchase Requests</h1>
            <p class="mt-1 text-sm text-slate-500">Prepare requests and review procurement approvals.</p>
        </div>
        @if($canCreate)<button type="button" id="addPurchaseRequestButton" class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--theme-secondary)]">
            <i data-lucide="plus" class="inline h-4 w-4"></i> New Purchase Request</button>
        @endif
    </div>
    <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-5">
            <h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]">
                <i data-lucide="clipboard-list" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                Purchase Requests Directory
            </h2>
        </div>
        <div class="w-full min-w-0 p-3 md:p-5">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <select id="filterStatus" class="form-input">
                    <option value="">All statuses</option>
                    @foreach(['draft','submitted','approved','partially_approved','rejected','cancelled'] as $status)<option value="{{ $status }}">{{ ucwords(str_replace('_',' ',$status)) }}</option>
                    @endforeach</select>
                <select id="filterDepartment" class="w-64">
                    <option value="">All departments</option>
                    @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach</select>
                <select id="filterPriority" class="form-input">
                    <option value="">All priorities</option>
                    <option value="normal">Normal</option>
                    <option value="urgent">Urgent</option>
                </select>
                <button id="resetRequestFilters" class="rounded-lg border px-3">Reset</button>
            </div>
            <div class="overflow-x-auto">
                <table id="purchaseRequestsTable" class="display stripe hover w-full" style="width:100%">
                    <thead>
                        <tr>
                            @foreach(['Request Number','Request Date','Department','Requested By','Priority','Items','Estimated Amount (USD)','Status','Actions'] as $heading)<th>{{ $heading }}</th>
                            @endforeach</tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<div id="purchaseRequestModal" class="procurement-modal fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="purchaseRequestModalTitle">
    <div class="flex max-h-[94vh] w-full max-w-7xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10">
                    <i data-lucide="clipboard-list" class="h-5 w-5"></i>
                </div>
                <div>
                    <h2 id="purchaseRequestModalTitle" class="text-lg font-semibold">New Purchase Request</h2>
                    <p class="text-xs text-slate-200">Request information and requested items</p>
                </div>
            </div>
            <button type="button" data-close="purchaseRequestModal" aria-label="Close" class="rounded-lg p-2 transition hover:bg-white/10">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>
        <form id="purchaseRequestForm" class="flex min-h-0 flex-1 flex-col overflow-hidden">@csrf
            <input type="hidden" id="purchaseRequestId">
            <div class="min-h-0 flex-1 space-y-5 overflow-y-auto p-5 sm:p-6">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <label>Request Number<input id="requestNumber" class="form-input w-full" value="Generated on save" disabled>
                    </label>
                    <label>Request Date *<input id="requestDate" class="form-input w-full" type="date" required>
                    </label>
                    <label>Department *<select id="requestDepartment" class="w-full" required>
                            <option value="">Select Department</option>
                            @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach</select>
                    </label>
                    <label>Requested By<input class="form-input w-full" value="{{ auth()->user()->name }}" disabled>
                    </label>
                    <label>Priority<select id="requestPriority" class="form-input w-full">
                            <option value="normal">Normal</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </label>
                    <label>Required Date<input id="requiredDate" type="date" class="form-input w-full">
                    </label>
                </div>
                <label class="block">Remarks<textarea id="requestRemarks" maxlength="5000" class="form-input w-full" rows="2"></textarea>
                </label>
                <section class="overflow-hidden rounded-xl border border-slate-200">
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                        <h3 class="font-semibold text-[color:var(--theme-primary-ink)]">Requested Items</h3>
                        <button type="button" id="addRequestItem" class="rounded-lg bg-[var(--theme-primary)] px-4 py-2 text-sm text-white">+ Add Item</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1000px] text-sm">
                            <thead class="bg-slate-100 text-left">
                                <tr>
                                    @foreach(['Item *','Unit','Requested Quantity *','Estimated Unit Cost','Total','Remarks','Action'] as $heading)<th class="p-3">{{ $heading }}</th>
                                    @endforeach</tr>
                            </thead>
                            <tbody id="purchaseRequestItems">
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t bg-slate-50 p-4 text-right font-semibold text-[color:var(--theme-primary-ink)]">Estimated Total (USD): <span id="requestEstimatedTotal">0.0000</span>
                    </div>
                </section>
            </div>
            <div class="flex shrink-0 justify-end gap-3 border-t bg-slate-50 p-4">
                <button type="button" data-close="purchaseRequestModal" class="rounded-lg border px-5 py-2">Cancel</button>
                <button id="savePurchaseRequestButton" type="submit" class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2 text-white disabled:opacity-50">Save Draft</button>
            </div>
        </form>
    </div>
</div>
<div id="purchaseApprovalModal" class="procurement-modal fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-3 sm:p-5" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="purchaseApprovalTitle">
    <div class="flex max-h-[94vh] w-full max-w-6xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10"><i data-lucide="clipboard-check" class="h-5 w-5"></i></div>
                <div><h2 id="purchaseApprovalTitle" class="text-lg font-semibold">Purchase Request Details</h2><p class="text-xs text-slate-200">Request details and approval decisions</p></div>
            </div>
            <button type="button" data-close="purchaseApprovalModal" aria-label="Close" class="rounded-lg p-2 transition hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button>
        </div>
        <form id="purchaseApprovalForm" class="flex min-h-0 flex-1 flex-col overflow-hidden">

            <div class="min-h-0 space-y-4 overflow-y-auto p-5">
                <div id="purchaseRequestSummary" class="rounded-lg bg-slate-50 p-4 text-sm">
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[950px] text-sm">
                        <thead class="bg-slate-100 text-left">
                            <tr>
                                @foreach(['Item / Unit','Requested','Unit Cost','Estimated Total','Approved','Request Remarks','Approval Remarks'] as $heading)<th class="p-3">{{ $heading }}</th>
                                @endforeach</tr>
                        </thead>
                        <tbody id="purchaseApprovalItems">
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t bg-slate-50 p-4">
                <button type="button" data-close="purchaseApprovalModal" class="rounded-lg border px-5 py-2">Close</button>
            </div>
        </form>
    </div>
</div>
<template id="purchaseRequestItemTemplate">
    <tr class="border-t">
        <td class="p-3" style="min-width:280px">
            <select data-field="item_id" class="purchase-item-select w-full">
                <option value="">Search Item</option>
            </select>
        </td>
        <td class="purchase-unit p-3">—</td>
        <td class="p-3">
            <input type="number" data-field="quantity" min="0.001" max="99999999999.999" step="0.001" class="form-input w-28" value="1" required>
        </td>
        <td class="p-3">
            <input type="number" data-field="estimated_unit_cost" min="0" max="9999999999.9999" step="0.0001" class="form-input w-32">
        </td>
        <td class="purchase-line-total p-3">0.0000</td>
        <td class="p-3">
            <input data-field="remarks" maxlength="2000" class="form-input">
        </td>
        <td class="p-3">
            <button type="button" class="remove-purchase-item text-red-700">Remove</button>
        </td>
    </tr>
</template>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>

        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #purchaseRequestsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #purchaseRequestsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #purchaseRequestsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #purchaseRequestsTable tbody tr:hover {
            background: #f8fafc;
        }

        #purchaseRequestsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #purchaseRequestsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #purchaseRequestsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #purchaseRequestsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #purchaseRequestsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #purchaseRequestsTable_wrapper .dataTables_length,
        #purchaseRequestsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #purchaseRequestsTable_wrapper .dataTables_length select,
        #purchaseRequestsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #purchaseRequestsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #purchaseRequestsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #purchaseRequestsTable_wrapper .dataTables_info,
        #purchaseRequestsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #purchaseRequestsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #purchaseRequestsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #purchaseRequestsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #purchaseRequestModal .select2-container {
            width: 100% !important;
        }

        #purchaseRequestModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #purchaseRequestModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #purchaseRequestModal .select2-container--default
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
            #purchaseRequestsTable_wrapper .dataTables_length,
            #purchaseRequestsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #purchaseRequestsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #purchaseRequestsTable_wrapper .dataTables_info,
            #purchaseRequestsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }

        /* Keep the viewport overlay distinct from global ERP dialog-panel styles. */
        #purchaseRequestModal, #purchaseApprovalModal {
            position: fixed;
            inset: 0;
            z-index: 100;
            width: 100%;
            max-width: none;
            height: 100dvh;
            max-height: none;
            margin: 0;
            padding: 20px;
            overflow: hidden;
            border-radius: 0;
            background: rgba(15, 23, 42, .6);
            transform: none;
            align-items: center;
            justify-content: center;
        }
        #purchaseRequestModal.hidden, #purchaseApprovalModal.hidden { display: none; }
        #purchaseRequestModal:not(.hidden), #purchaseApprovalModal:not(.hidden) { display: flex; }
        #purchaseRequestModal > div, #purchaseApprovalModal > div {
            display: flex;
            flex-direction: column;
            width: 100%;
            max-width: 1280px;
            max-height: calc(100dvh - 40px);
            overflow: hidden;
            border: 1px solid var(--theme-border);
            border-radius: 16px;
            background: #fff;
        }
        #purchaseApprovalModal > div { max-width: 1152px; }
        #purchaseRequestModal form, #purchaseApprovalModal form { display: flex; flex: 1 1 auto; min-height: 0; flex-direction: column; overflow: hidden; }
        #purchaseRequestModal .overflow-y-auto, #purchaseApprovalModal .overflow-y-auto { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
        #purchaseRequestModal label, #purchaseApprovalModal label { display: block; font-size: 13px; font-weight: 500; color:var(--theme-primary-ink); }
        #purchaseRequestModal label > .select2-container { display: block; margin-top: 6px; }
        #purchaseRequestModal label > input, #purchaseRequestModal label > select, #purchaseRequestModal label > textarea { margin-top: 6px; }
        #purchaseRequestModal input:not([type="hidden"]), #purchaseRequestModal textarea, #purchaseRequestModal select,
        #purchaseApprovalModal input:not([type="hidden"]), #purchaseApprovalModal textarea,
        .procurement-page select {
            min-height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 10px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }
        #purchaseRequestModal input:disabled { background: #f8fafc; color:var(--theme-primary-ink); }
        #purchaseRequestModal input:focus, #purchaseRequestModal textarea:focus, #purchaseApprovalModal input:focus { border-color: var(--theme-secondary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent); }
        #purchaseRequestModal .border, #purchaseRequestModal .border-t, #purchaseRequestModal .border-b, #purchaseApprovalModal .border-t { border-color: var(--theme-border); }
        #purchaseRequestModal form > div:last-child, #purchaseApprovalModal form > div:last-child { flex-shrink: 0; border-color: var(--theme-border); padding: 16px 24px; }
        #purchaseRequestModal form > div:last-child button, #purchaseApprovalModal form > div:last-child button { border-radius: 8px; padding: 10px 20px; font-size: 13px; font-weight: 600; }
        .procurement-page button.border, #purchaseRequestModal button.border, #purchaseApprovalModal button.border { border-color: var(--theme-border); }
        #purchaseRequestModal .select2-container, .procurement-page .select2-container { max-width: 100%; }
        .procurement-page .select2-selection--single { height: 42px; border: 1px solid var(--theme-border); border-radius: 8px; }
        .procurement-page .select2-selection__rendered { line-height: 40px !important; padding-left: 12px !important; font-size: 13px; }
        .procurement-page .select2-selection__arrow { height: 40px !important; }
        #purchaseRequestItems td { vertical-align: top; padding: 12px; }
        #purchaseRequestItems input { width: 100%; }
        #purchaseRequestItems td:nth-child(3), #purchaseRequestItems td:nth-child(4) { min-width: 135px; }
        #purchaseRequestItems td:nth-child(6) { min-width: 170px; }
        #purchaseRequestItems td:first-child { width: 30%; }
        @media (max-width: 767px) {
            #purchaseRequestModal, #purchaseApprovalModal { padding: 12px; }
            #purchaseRequestModal > div, #purchaseApprovalModal > div { max-height: calc(100dvh - 24px); }
            .procurement-page > div:first-child { align-items: flex-start; }
        }
    </style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js">
</script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js">
</script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js">
</script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';
const base=@json(route('procurement.purchase-requests.index')), optionsUrl=@json(route('procurement.purchase-requests.item-options')), csrf=@json(csrf_token());
const canCreate=@json($canCreate),canEdit=@json($canEdit);
const form=document.getElementById('purchaseRequestForm');let table=null,busy=false,submissionToken=crypto.randomUUID();
const money=v=>Number(v||0).toFixed(4),escape=v=>$('<div>').text(v??'').html(),label=v=>String(v||'').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase());
function notify(message,success=false){Swal.fire({icon:success?'success':'error',text:message,confirmButtonColor:'var(--theme-secondary)'});}
function setModal(id,show){const modal=document.getElementById(id);modal.classList.toggle('hidden',!show);modal.classList.toggle('flex',show);modal.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.procurement-modal.flex')?'hidden':'';}
function resetForm(){form.reset();submissionToken=crypto.randomUUID();$('#purchaseRequestId').val('');$('#requestNumber').val('Generated on save');$('#requestDepartment').val('').trigger('change');$('#requestDate').val(window.HospitalTime.today());$('#purchaseRequestItems').empty();$('#purchaseRequestModalTitle').text('New Purchase Request');addLine();}
// Register modal controls before initializing the directory.
document.getElementById('addPurchaseRequestButton')?.addEventListener('click',()=>{if(canCreate){resetForm();setModal('purchaseRequestModal',true);}});
document.querySelectorAll('[data-close]').forEach(button=>button.addEventListener('click',()=>{if(!busy)setModal(button.dataset.close,false);}));document.querySelectorAll('.procurement-modal').forEach(modal=>modal.addEventListener('click',e=>{if(e.target===modal&&!busy)setModal(modal.id,false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!busy)document.querySelectorAll('.procurement-modal').forEach(m=>setModal(m.id,false));});
function total(){let sum=0;$('#purchaseRequestItems tr').each(function(){const amount=Number($(this).find('[data-field="quantity"]').val()||0)*Number($(this).find('[data-field="estimated_unit_cost"]').val()||0);$(this).find('.purchase-line-total').text(money(amount));sum+=amount;});$('#requestEstimatedTotal').text(money(sum));}
function addLine(item={}){const row=document.getElementById('purchaseRequestItemTemplate').content.firstElementChild.cloneNode(true),$row=$(row);$('#purchaseRequestItems').append(row);const $select=$row.find('[data-field="item_id"]');if($.fn.select2)$select.select2({width:'100%',dropdownParent:$('#purchaseRequestModal'),placeholder:'Search code or item name',ajax:{url:optionsUrl,delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}});
if(item.item_id)$select.append(new Option((item.item_code||'')+' — '+item.item_name,item.item_id,true,true));$row.find('.purchase-unit').text(item.unit||'—');$row.find('[data-field="quantity"]').val(item.quantity??1);$row.find('[data-field="estimated_unit_cost"]').val(item.estimated_unit_cost??'');$row.find('[data-field="remarks"]').val(item.remarks||'');$select.on('select2:select',function(e){const item=e.params.data;if($('#purchaseRequestItems [data-field="item_id"]').not(this).toArray().some(s=>String(s.value)===String(item.id))){$(this).val('').trigger('change');$row.find('.purchase-unit').text('—');notify('The same item cannot be selected twice.');return;}$row.find('.purchase-unit').text(item.unit||'—');$row.find('[data-field="estimated_unit_cost"]').val(item.purchase_cost??'0');total();});total();}
$('#addRequestItem').on('click',()=>addLine());$('#purchaseRequestItems').on('input','input',total).on('click','.remove-purchase-item',function(){const $row=$(this).closest('tr'),$select=$row.find('select');if($select.hasClass('select2-hidden-accessible'))$select.select2('destroy');$row.remove();if(!$('#purchaseRequestItems tr').length)addLine();total();});
if($.fn.select2){$('#requestDepartment').select2({width:'100%',dropdownParent:$('#purchaseRequestModal')});$('#filterDepartment').select2({width:'250px'});}
function request(url,method,data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(xhr=>{const r=xhr.responseJSON;notify(r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||'Unable to complete the operation.');});}
function mutate(url,method,data,callback){if(busy)return;busy=true;$('#savePurchaseRequestButton').prop('disabled',true);return request(url,method,data).done(r=>{table?.ajax.reload(null,false);callback?.(r);notify(r.message,true);}).always(()=>{busy=false;$('#savePurchaseRequestButton').prop('disabled',false);});}
form.addEventListener('submit',e=>{e.preventDefault();if(busy)return;const items=$('#purchaseRequestItems tr').map(function(){const line={};$(this).find('[data-field]').each(function(){line[this.dataset.field]=this.value||null;});return line;}).get();if(!items.length||items.some(i=>!i.item_id||Number(i.quantity)<=0)){notify('Select an item and enter a positive quantity for every line.');return;}if(new Set(items.map(i=>i.item_id)).size!==items.length){notify('The same item cannot be selected twice.');return;}const id=$('#purchaseRequestId').val();mutate(id?base+'/'+id:base,id?'PUT':'POST',{submission_token:submissionToken,request_date:$('#requestDate').val(),department_id:$('#requestDepartment').val(),priority:$('#requestPriority').val(),required_date:$('#requiredDate').val()||null,remarks:$('#requestRemarks').val(),items},()=>setModal('purchaseRequestModal',false));});
function edit(id){request(base+'/'+id,'GET').done(r=>{const record=r.data;if(record.status!=='draft'){notify('Only drafts can be edited.');return;}resetForm();$('#purchaseRequestId').val(id);$('#requestNumber').val(record.request_no);$('#purchaseRequestModalTitle').text('Edit '+record.request_no);$('#requestDate').val(String(record.request_date).slice(0,10));if(!$('#requestDepartment option[value="'+Number(record.department_id)+'"]').length)$('#requestDepartment').append(new Option(record.department?.name||'Historical department',record.department_id));$('#requestDepartment').val(record.department_id).trigger('change');$('#requestPriority').val(record.priority);$('#requiredDate').val(String(record.required_date||'').slice(0,10));$('#requestRemarks').val(record.remarks);$('#purchaseRequestItems').empty();record.items.forEach(addLine);setModal('purchaseRequestModal',true);});}
function details(id){request(base+'/'+id,'GET').done(r=>{const record=r.data;$('#purchaseApprovalTitle').text('View '+record.request_no);const summary=[['Request',record.request_no],['Date',String(record.request_date).slice(0,10)],['Department',record.department?.name],['Requested by',record.requester?.username],['Priority',label(record.priority)],['Status',label(record.status)],['Required date',String(record.required_date||'').slice(0,10)],['Remarks',record.remarks],['Submitted at',record.submitted_at?new Date(record.submitted_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):null],['Approver',record.approver?.username],['Approved at',record.approved_at?new Date(record.approved_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):null],['Approval remarks',record.approval_remarks],['Rejected by',record.rejecter?.username],['Rejection reason',record.rejection_reason],['Cancelled by',record.canceller?.username],['Cancellation reason',record.cancellation_reason]];$('#purchaseRequestSummary').html(summary.filter(x=>x[1]).map(([key,value])=>`<div class="mb-1"><strong>${escape(key)}:</strong> ${escape(value)}</div>`).join(''));$('#purchaseApprovalItems').empty();record.items.forEach(item=>{const row=$('<tr class="border-t">').attr('data-id',item.id);const cell=value=>$('<td class="p-3">').text(value??'—').appendTo(row);cell((item.item_code||'')+' — '+item.item_name+' / '+(item.unit||'—'));cell(item.quantity);cell(money(item.estimated_unit_cost));cell(money(Number(item.quantity)*Number(item.estimated_unit_cost)));cell(item.approved_quantity??'Pending');cell(item.remarks);cell(item.approval_remarks);$('#purchaseApprovalItems').append(row);});setModal('purchaseApprovalModal',true);});}
async function confirmation(title,reason=false){return Swal.fire({title,icon:'question',input:reason?'textarea':undefined,inputLabel:reason?'Reason *':undefined,inputValidator:reason?v=>!v?.trim()?'A reason is required.':undefined:undefined,showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});}
if(!$.fn.DataTable){notify('The directory could not load. Please reload the page.');return;}const text=$.fn.dataTable.render.text(),statusColors={draft:'bg-slate-100 text-slate-700',submitted:'bg-blue-100 text-blue-700',approved:'bg-green-100 text-green-700',partially_approved:'bg-amber-100 text-amber-800',rejected:'bg-red-100 text-red-700',cancelled:'bg-slate-200 text-slate-700'};
table=$('#purchaseRequestsTable').DataTable({processing:true,serverSide:true,autoWidth:false,scrollX:true,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'desc']],ajax:{url:base,data:d=>{d.status=$('#filterStatus').val();d.department_id=$('#filterDepartment').val();d.priority=$('#filterPriority').val();},error:()=>notify('Unable to load purchase requests.')},columns:[{data:'request_no',render:text},{data:'request_date',render:text},{data:'department_name',render:text,orderable:false},{data:'requested_by_name',render:text,orderable:false},{data:'priority',render:text},{data:'items_count',orderable:false},{data:'estimated_amount',render:money,orderable:false},{data:'status',render:v=>`<span class="rounded-full ${statusColors[v]||statusColors.draft} px-3 py-1 text-xs font-semibold">${escape(label(v))}</span>`},{data:null,orderable:false,searchable:false,render:r=>{const button=(action,name)=>`<button type="button" data-id="${Number(r.id)}" data-action="${action}" class="rounded-lg border px-3 py-1.5 text-xs text-[color:var(--theme-primary-ink)]">${name}</button>`;let buttons=button('view','View');if(canEdit&&r.can_manage&&r.status==='draft')buttons+=button('edit','Edit Draft')+button('submit','Submit');if(canEdit&&r.can_manage&&['draft','submitted'].includes(r.status))buttons+=button('cancel','Cancel');return `<div class="flex gap-2">${buttons}</div>`;}}]});
$('#purchaseRequestsTable').on('click','button[data-action]',async function(){if(busy)return;const id=this.dataset.id,action=this.dataset.action;if(action==='edit'){edit(id);return;}if(action==='view'){details(id);return;}const reason=action==='cancel';const result=await confirmation(label(action)+' purchase request?',reason);if(!result.isConfirmed)return;const data=action==='cancel'?{cancellation_reason:result.value}:{};mutate(base+'/'+id+'/'+action,'POST',data);});$('#filterStatus,#filterDepartment,#filterPriority').on('change',()=>table.ajax.reload());$('#resetRequestFilters').on('click',()=>{$('#filterStatus,#filterPriority,#filterDepartment').val('').trigger('change');});window.addEventListener('resize',()=>table.columns.adjust());window.lucide?.createIcons();
});
</script>
@endsection
