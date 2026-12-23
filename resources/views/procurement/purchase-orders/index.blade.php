@extends('layouts.app')
@section('title', 'Purchase Orders')
@section('content')
<div class="w-full min-w-0 space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-4"><div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Purchase Orders</h1><p class="mt-1 text-sm text-slate-500">Order approved quantities from awarded supplier quotations.</p></div>@if($canCreate)<button id="addPo" class="po-primary inline-flex items-center gap-2"><i data-lucide="plus" class="h-4 w-4"></i>New Purchase Order</button>@endif</div>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">@foreach(['draft','submitted','approved','partially_received'] as $status)<div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs font-medium text-slate-500">{{ ucwords(str_replace('_',' ',$status)) }}</p><p data-po-summary="{{ $status }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>@endforeach</div>
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-5 py-5"><h2 class="flex items-center gap-2 font-bold text-[color:var(--theme-primary-ink)]"><i data-lucide="clipboard-list" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>Purchase Order Directory</h2></div><div class="min-w-0 p-3 md:p-5"><div class="mb-5 flex flex-wrap items-end gap-3"><label class="po-label">Status<select id="filterPoStatus" class="po-input mt-1.5"><option value="">All statuses</option>@foreach(['draft','submitted','approved','partially_received','received','cancelled'] as $status)<option value="{{ $status }}">{{ ucwords(str_replace('_',' ',$status)) }}</option>@endforeach</select></label><label class="po-label">Date From<input id="filterPoFrom" type="date" class="po-input mt-1.5"></label><label class="po-label">Date To<input id="filterPoTo" type="date" class="po-input mt-1.5"></label><button id="resetPoFilters" class="po-secondary">Reset Filters</button></div><table id="purchaseOrdersTable" class="display stripe hover w-full" style="width:100%"><thead><tr>@foreach(['PO Number','PO Date','Supplier','Purchase Request','Quotation','Department','Total','Status','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div></section>
</div>
<div id="poEditModal" class="po-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="poEditTitle"><div class="po-panel"><div class="po-header"><div><h2 id="poEditTitle" class="text-lg font-semibold">New Purchase Order</h2><p class="text-xs text-slate-200">Awarded purchase costs are preserved. Negotiated changes require documented approval.</p></div><button type="button" data-close-po="poEditModal" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button></div><form id="poForm" class="po-form"><input id="poId" type="hidden"><div class="po-body space-y-5 p-5 sm:p-6"><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><label class="po-label sm:col-span-2 lg:col-span-3">Awarded Supplier Quotation *<select id="poQuotation" class="w-full" required><option value="">Search awarded quotation</option></select></label><label class="po-label">PO Number<input class="po-input mt-1.5 w-full" id="poNumber" readonly placeholder="Generated on save"></label><label class="po-label">PO Date *<input id="poDate" type="date" required class="po-input mt-1.5 w-full"></label><label class="po-label">Expected Delivery Date *<input id="poExpected" type="date" required class="po-input mt-1.5 w-full"></label><label class="po-label sm:col-span-2 lg:col-span-3">Delivery Address *<textarea id="poAddress" required maxlength="5000" rows="2" class="po-input mt-1.5 w-full"></textarea></label><label class="po-label sm:col-span-2 lg:col-span-3">Remarks<textarea id="poRemarks" maxlength="5000" rows="2" class="po-input mt-1.5 w-full"></textarea></label></div><dl id="poSourceInfo" class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3"></dl><p id="poEntryHint" role="status" class="text-sm text-slate-500">Select an awarded quotation to load remaining quantities and agreed costs.</p><div class="overflow-x-auto rounded-xl border border-slate-200"><table class="po-lines w-full min-w-[1150px]"><thead><tr>@foreach(['Item','Quantity','Purchase Cost','Selling Price','Discount','Tax','Total Cost'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody id="poItems"></tbody></table></div><div id="poTotals" class="rounded-xl bg-slate-50 p-4 text-right text-sm font-semibold text-[color:var(--theme-primary-ink)]"></div></div><div class="po-footer"><button type="button" data-close-po="poEditModal" class="po-secondary">Cancel</button><button id="savePo" type="submit" class="po-primary">Save Draft</button></div></form></div></div>
<div id="poViewModal" class="po-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="poViewTitle"><div class="po-panel"><div class="po-header"><h2 id="poViewTitle" class="text-lg font-semibold">Purchase Order</h2><button type="button" data-close-po="poViewModal" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button></div><div class="po-body p-5 sm:p-6"><article id="poDocument" class="po-paper">
    <div class="po-letterhead"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="210" height="87"><div class="po-hospital-names"><strong>DR. SUMAIT HOSPITAL</strong><strong>ISBITAALKA DR. SUMAIT</strong></div></div>
    <h2 class="po-document-title">PURCHASE ORDER</h2><p id="poPrintStatus" class="po-document-status"></p>
    <div id="poDocumentInfo" class="po-document-info"></div>
    <div class="po-document-scroll"><table class="po-document-items"><thead><tr><th>No.</th><th>Description</th><th>Unit</th><th>Quantity</th><th>Purchase Cost</th><th>Discount</th><th>Tax</th><th>Amount</th></tr></thead><tbody id="poDocumentItems"></tbody></table></div>
    <div class="po-bottom"><div id="poDocumentTerms" class="po-terms"></div><table class="po-document-totals"><tbody id="poDocumentTotals"></tbody></table></div>
    <p id="poDocumentRemarks" class="po-remarks"></p><div class="po-signatures"><section><strong>Prepared By</strong><p id="poPrepared"></p><p>Signature: __________________</p><p id="poPreparedDate"></p></section><section><strong>Approved By</strong><p id="poApproved"></p><p>Signature: __________________</p><p id="poApprovedDate"></p></section><section><strong>Supplier Acknowledgement</strong><p>Name: __________________</p><p>Signature: __________________</p><p>Date: __________________</p></section></div>
    <p class="po-document-note">Please quote this Purchase Order number on delivery documents and invoices.</p>
</article><section id="poInternalPricing" class="mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4"></section><div id="poAudit" class="mt-5 space-y-2 border-t pt-4 text-xs text-slate-500"></div></div><div class="po-footer"><button data-close-po="poViewModal" class="po-secondary">Close</button><button id="printPo" class="po-primary inline-flex items-center gap-2"><i data-lucide="printer" class="h-4 w-4"></i>Print / Save PDF</button></div></div></div>
<div id="poActionModal" class="po-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="poActionTitle"><div class="po-panel" style="max-width:660px"><div class="po-header"><h2 id="poActionTitle" class="text-lg font-semibold"></h2><button type="button" data-close-po="poActionModal" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button></div><form id="poActionForm" class="po-form"><div class="po-body space-y-4 p-6"><p id="poActionInfo" class="text-sm text-slate-600"></p><label class="po-label">Remarks / Cancellation Reason<textarea id="poActionReason" maxlength="5000" rows="4" class="po-input mt-1.5 w-full"></textarea></label></div><div class="po-footer"><button type="button" data-close-po="poActionModal" class="po-secondary">Close</button><button type="submit" class="po-primary">Confirm</button></div></form></div></div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>


        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #purchaseOrdersTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #purchaseOrdersTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #purchaseOrdersTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #purchaseOrdersTable tbody tr:hover {
            background: #f8fafc;
        }

        #purchaseOrdersTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #purchaseOrdersTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #purchaseOrdersTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #purchaseOrdersTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #purchaseOrdersTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #purchaseOrdersTable_wrapper .dataTables_length,
        #purchaseOrdersTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #purchaseOrdersTable_wrapper .dataTables_length select,
        #purchaseOrdersTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #purchaseOrdersTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #purchaseOrdersTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #purchaseOrdersTable_wrapper .dataTables_info,
        #purchaseOrdersTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #purchaseOrdersTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #purchaseOrdersTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #purchaseOrdersTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #poEditModal .select2-container {
            width: 100% !important;
        }

        #poEditModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #poEditModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #poEditModal .select2-container--default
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
            #purchaseOrdersTable_wrapper .dataTables_length,
            #purchaseOrdersTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #purchaseOrdersTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #purchaseOrdersTable_wrapper .dataTables_info,
            #purchaseOrdersTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    

.po-label{display:block;min-width:0;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}.po-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}.po-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.po-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;background:#0f172a99;align-items:center;justify-content:center}.po-overlay.hidden{display:none}.po-overlay:not(.hidden){display:flex}.po-panel{display:flex;flex-direction:column;width:100%;max-width:1320px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}.po-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0}.po-body{min-height:0;flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain}.po-form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}.po-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}.po-primary,.po-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.po-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.po-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:#fff}.po-overlay button:disabled{opacity:.5;cursor:wait}.po-lines{border-collapse:collapse;font-size:13px}.po-lines th{background:#f8fafc;color:var(--theme-primary-ink);padding:12px;text-align:left;font-size:12px}.po-lines td{padding:12px;border:1px solid var(--theme-border);vertical-align:top;color:var(--theme-primary-ink)}.po-lines input{width:110px}.po-overlay .select2-container{width:100%!important;max-width:100%;margin-top:6px}.po-overlay .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.po-overlay .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.po-overlay .select2-selection__arrow{height:40px!important}.po-overlay .select2-results__options{max-height:220px}.po-overlay .select2-search__field{width:100%!important;min-height:38px;border:1px solid var(--theme-border)!important;border-radius:6px;padding:8px!important}.po-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere;padding:10px 12px;font-size:13px}.po-overlay .select2-container--open{z-index:105}#purchaseOrdersTable_wrapper{max-width:100%;overflow:hidden}#poPrintRoot{display:none}
.po-paper{max-width:190mm;margin:0 auto;background:#fff;color:#111;font:10pt Arial,sans-serif}.po-letterhead img{display:block;width:200px;height:auto;margin:0 auto 12px;object-fit:contain}.po-hospital-names{display:flex;justify-content:space-between;gap:16px;font-size:12pt;padding:10px 0;border-bottom:1px solid #333}.po-document-title{text-align:center;font:bold 15pt Georgia,serif;border-bottom:1px solid #333;padding:9px;margin:0}.po-document-status{text-align:center;font-size:9pt;margin:7px 0 12px;font-weight:bold}.po-document-info{display:grid;grid-template-columns:1fr 1fr;gap:8px 20px;margin:12px 0 18px}.po-document-info p{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.45}.po-document-items{width:100%;border-collapse:collapse;table-layout:fixed}.po-document-items th,.po-document-items td{border:1px solid #444;padding:7px 5px;text-align:right;font-size:9pt;overflow-wrap:anywhere;vertical-align:top}.po-document-items th{background:#f1f5f9;font-weight:bold}.po-document-items th:first-child,.po-document-items td:first-child{width:5%;text-align:center}.po-document-items th:nth-child(2),.po-document-items td:nth-child(2){width:28%;text-align:left}.po-document-items th:nth-child(3),.po-document-items td:nth-child(3){width:8%;text-align:left}.po-bottom{display:grid;grid-template-columns:1fr 44%;gap:20px;margin-top:14px}.po-terms{font-size:9pt;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}.po-document-totals{border-collapse:collapse;width:100%;font-size:10pt}.po-document-totals td,.po-document-totals th{border:1px solid #444;padding:7px;text-align:right}.po-document-totals th:first-child,.po-document-totals td:first-child{text-align:left}.po-signatures{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:28px;font-size:9pt;break-inside:avoid}.po-signatures p{margin:12px 0;overflow-wrap:anywhere}.po-remarks{white-space:pre-wrap;font-size:9pt;margin-top:18px;overflow-wrap:anywhere}.po-document-note{text-align:center;border-top:1px solid #aaa;padding-top:9px;font-size:8pt;margin-top:22px}
@media(max-width:767px){.po-overlay{padding:12px}.po-panel{max-height:calc(100dvh - 24px)}.po-header,.po-footer{padding:16px}#poViewModal .po-body{overflow:auto}}
@media screen and (max-width:767px){.po-paper{width:100%;min-width:0}.po-letterhead img{width:160px}.po-hospital-names{flex-direction:column;text-align:center;font-size:10pt;gap:4px}.po-document-info{grid-template-columns:1fr}.po-document-scroll{overflow-x:auto}.po-document-items{min-width:650px}.po-bottom{grid-template-columns:1fr;gap:14px}.po-signatures{grid-template-columns:1fr}.po-signatures section{padding-top:10px;border-top:1px solid #aaa}}
@media print{@page{size:A4 portrait;margin:13mm}html,body{background:#fff!important;color:#111!important;margin:0!important;padding:0!important}body.po-printing> :not(#poPrintRoot){display:none!important}body.po-printing>#poPrintRoot{display:block!important;position:static!important;height:auto!important;min-height:0!important;background:#fff!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important}#poPrintRoot .po-paper{width:100%;max-width:none;min-width:0;height:auto;min-height:0;padding:0;margin:0;background:#fff;box-shadow:none;border:0}#poPrintRoot .po-document-scroll{overflow:visible!important}#poPrintRoot .po-document-items{min-width:0!important}#poPrintRoot .po-document-items th{background:#fff}#poPrintRoot thead{display:table-header-group}#poPrintRoot tr{break-inside:avoid}#poPrintRoot .po-letterhead,#poPrintRoot .po-document-info,#poPrintRoot .po-bottom,#poPrintRoot .po-signatures{break-inside:avoid}#poPrintRoot .po-letterhead{break-after:avoid}#poPrintRoot .po-signatures{margin-top:22px}#poPrintRoot *{box-shadow:none!important}}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';const base=@json(route('procurement.purchase-orders.index')),csrf=@json(csrf_token()),canCreate=@json($canCreate),canEdit=@json($canEdit),canApprove=@json($canApprove);let table,busy=false,loading=false,version=0,source=null,decision=null,current=null;
const esc=v=>$('<div>').text(v??'').html(),day=v=>String(v||'').slice(0,10),money=v=>Number(v||0).toFixed(4),label=v=>String(v||'').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase());
const today=()=>{return window.HospitalTime.today();};
function notify(text,ok=false){return Swal.fire({icon:ok?'success':'error',text,confirmButtonColor:'var(--theme-secondary)'});}function error(xhr){if(xhr.statusText!=='abort')notify(xhr.responseJSON?.errors?Object.values(xhr.responseJSON.errors).flat().join('\n'):xhr.responseJSON?.message||'The operation could not be completed.');}function ajax(url,method='GET',data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(error);}
function open(id,show){const m=document.getElementById(id);m.classList.toggle('hidden',!show);m.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.po-overlay:not(.hidden)')?'hidden':'';if(show){m.querySelector('button').focus({preventScroll:true});m.querySelector('.po-body').scrollTop=0;}}function setBusy(value){busy=value;$('.po-overlay button').prop('disabled',value);$('#savePo').prop('disabled',value||loading);}
function info(n,v){return `<div><dt class="text-xs text-slate-500">${esc(n)}</dt><dd class="mt-1 whitespace-pre-wrap text-sm font-medium text-[color:var(--theme-primary-ink)]">${esc(v??'—')}</dd></div>`;}
document.querySelectorAll('[data-close-po]').forEach(b=>b.addEventListener('click',()=>{if(!busy)open(b.dataset.closePo,false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!e.target.closest('.select2-container')&&!busy&&!Swal.isVisible()){const m=[...document.querySelectorAll('.po-overlay:not(.hidden)')].pop();if(m)open(m.id,false);}});
if($.fn.select2)$('#poQuotation').select2({width:'100%',dropdownParent:$('#poEditModal'),allowClear:true,placeholder:'Search awarded quotation, supplier, PR or RFQ',ajax:{url:base+'/quotations',delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}});
function reset(){version++;source=null;loading=false;document.getElementById('poForm').reset();$('#poId,#poNumber,#poItems,#poSourceInfo,#poTotals').val('').empty();$('#poDate').val(today()).attr('max',today());$('#poExpected').val(today()).attr('min',today());$('#poQuotation').empty().append(new Option('Search awarded quotation','')).prop('disabled',false).trigger('change.select2');$('#poEntryHint').text('Select an awarded quotation to load remaining quantities and agreed costs.');setBusy(false);}
$('#addPo').on('click',()=>{if(!canCreate||busy)return;reset();$('#poEditTitle').text('New Purchase Order');open('poEditModal',true);});
function portion(line,qty,field){const remaining=Number(line.allocation.remaining_awarded_quantity),unused=Math.max(0,Number(line[field])-Number(line.allocation['used_'+field]));return Math.max(0,Math.min(unused,qty===remaining?unused:Number((Number(line[field])*qty/Number(line.offered_quantity)).toFixed(4))));}
function calculate(){let subtotal=0,discount=0,tax=0;$('#poItems tr').each(function(){const line=source.items.find(l=>Number(l.id)===Number(this.dataset.line)),qty=Number($(this).find('[data-quantity]').val()||0),gross=Number((qty*Number($(this).find('[data-purchase-cost]').val())).toFixed(4)),d=portion(line,qty,'discount'),t=portion(line,qty,'tax');const amended=Number($(this).find('[data-purchase-cost]').val())!==Number(line.unit_purchase_price);$(this).find('[data-amendment-reason]').prop('required',amended).toggle(amended);$(this).find('[data-discount]').text(money(d));$(this).find('[data-tax]').text(money(t));$(this).find('[data-amount]').text(money(gross-d+t));subtotal+=gross;discount+=d;tax+=t;});$('#poTotals').text(`Subtotal: ${money(subtotal)} | Discount: ${money(discount)} | Tax: ${money(tax)} | Grand Total: ${money(subtotal-discount+tax)} ${source?.currency_code||''}`);}
function loadQuotation(id,record=null){const request=++version;source=null;$('#poItems,#poSourceInfo,#poTotals').empty();if(!id){loading=false;setBusy(false);return;}loading=true;$('#savePo').prop('disabled',true);ajax(base+'/quotations/'+id,'GET',{purchase_order_id:record?.id}).done(r=>{if(request!==version)return;source=r.data;const pr=source.rfq.purchase_request;$('#poSourceInfo').html([['Supplier',source.supplier_name],['Purchase Request',pr.request_no],['Department',pr.department?.name],['RFQ',source.rfq.rfq_no],['Currency',source.currency_code],['Payment Terms',source.payment_terms_days+' days'],['Delivery Lead Time',source.lead_time_days+' days'],['Delivery Terms',source.delivery_terms||'—'],['Supplier Reference',source.supplier_reference]].map(([n,v])=>info(n,v)).join(''));$('#poDate').attr('min',day(source.awarded_at||source.quotation_date));if(!record){const expected=new Date($('#poDate').val()+'T12:00:00');expected.setDate(expected.getDate()+Number(source.lead_time_days));$('#poExpected').val(expected.getFullYear()+'-'+String(expected.getMonth()+1).padStart(2,'0')+'-'+String(expected.getDate()).padStart(2,'0'));}const previous=new Map((record?.items||[]).map(l=>[Number(l.supplier_quotation_item_id),l]));source.items.forEach(line=>{const available=Number(line.allocation.available_quantity);if(available<=0&&!previous.has(line.id))return;const row=$('<tr>').attr('data-line',line.id);$('<td>').html('<strong>'+esc(line.item_code)+'</strong><br>'+esc(line.item_name)+' / '+esc(line.unit)+'<br><small>PR approved: '+esc(line.rfq_item.purchase_request_item.approved_quantity)+' · Awarded: '+esc(line.offered_quantity)+' · Remaining: '+esc(line.allocation.available_quantity)+'</small>').appendTo(row);$('<td>').append($('<input data-quantity type="number" class="po-input" min="0" step="0.001">').attr('max',line.allocation.available_quantity).val(previous.get(line.id)?.quantity??line.allocation.available_quantity)).appendTo(row);const purchase=$('<td>').append($('<input data-purchase-cost type="number" class="po-input" min="0" max="9999999999.9999" step="0.0001" required>').prop('readonly',!canApprove).val(previous.get(line.id)?.unit_purchase_price??line.unit_purchase_price)).append($('<small>').text('Awarded: '+line.unit_purchase_price));if(canApprove)purchase.append($('<textarea data-amendment-reason class="po-input" maxlength="2000" placeholder="Negotiated cost amendment reason">').val(previous.get(line.id)?.price_amendment_reason||''));purchase.appendTo(row);$('<td>').append($('<input data-selling-price type="number" class="po-input" min="0" max="9999999999.9999" step="0.0001">').val(previous.has(line.id)?previous.get(line.id).proposed_selling_price:line.default_selling_price)).append($('<small>').text('Proposed only — active pharmacy price unchanged')).appendTo(row);['discount','tax','amount'].forEach(f=>$('<td>').attr('data-'+f,'').appendTo(row));$('#poItems').append(row);});$('#poEntryHint').text('Purchase Cost is per unit. Discount and Tax are allocated quotation amounts, not percentages. Selling Price is an internal proposal only. Set quantity to zero to omit an item.');calculate();}).always(()=>{if(request===version){loading=false;setBusy(false);}});}
$('#poQuotation').on('change',function(){loadQuotation(this.value);});$('#poItems').on('input','input',calculate);$('#poDate').on('change',function(){$('#poExpected').attr('min',this.value);});
$('#poForm').on('submit',function(e){e.preventDefault();if(busy||loading||!source||!this.reportValidity())return;const items=[];let invalid=false;$('#poItems tr').each(function(){const value=$(this).find('[data-quantity]').val(),qty=Number(value),line=source.items.find(l=>Number(l.id)===Number(this.dataset.line));if(!/^\d+(?:\.\d{1,3})?$/.test(value)||qty>Number(line.allocation.available_quantity))invalid=true;if(qty>0)items.push({supplier_quotation_item_id:Number(this.dataset.line),quantity:value,unit_purchase_price:$(this).find('[data-purchase-cost]').val(),proposed_selling_price:$(this).find('[data-selling-price]').val()||null,price_amendment_reason:$(this).find('[data-amendment-reason]').val()||null});});if(invalid||!items.length){notify('Enter valid quantities within the remaining allocation and include at least one item.');return;}const id=$('#poId').val(),payload={supplier_quotation_id:source.id,po_date:$('#poDate').val(),expected_delivery_date:$('#poExpected').val(),delivery_address:$('#poAddress').val(),remarks:$('#poRemarks').val(),items};setBusy(true);ajax(id?base+'/'+id:base,id?'PUT':'POST',payload).done(r=>{open('poEditModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function edit(id){ajax(base+'/'+id).done(r=>{const po=r.data;if(po.status!=='draft'){notify('Only drafts can be edited.');return;}reset();$('#poId').val(po.id);$('#poNumber').val(po.po_no);$('#poDate').val(day(po.po_date));$('#poExpected').val(day(po.expected_delivery_date));$('#poAddress').val(po.delivery_address);$('#poRemarks').val(po.remarks);$('#poQuotation').append(new Option(po.quotation_no+' | '+po.supplier_name,po.supplier_quotation_id,true,true)).prop('disabled',true).trigger('change.select2');$('#poEditTitle').text('Edit '+po.po_no);loadQuotation(po.supplier_quotation_id,po);open('poEditModal',true);});}
function documentView(po,audit=[]){current=po;const internal=po.items.filter(l=>Object.prototype.hasOwnProperty.call(l,'proposed_selling_price'));$('#poInternalPricing').toggle(internal.length>0).html('<h3 class="font-semibold text-[color:var(--theme-primary-ink)]">Internal Pricing — Proposed Selling Prices</h3><p class="text-xs text-slate-500">Excluded from the supplier Purchase Order. Active pharmacy prices are unchanged.</p>'+internal.map(l=>'<p class="mt-2 text-sm">'+esc(l.item_code+' — '+l.item_name)+': '+esc(l.proposed_selling_price??'Not recorded')+(l.price_amendment_reason?'<br>Purchase cost amendment: '+esc(l.awarded_unit_purchase_price)+' → '+esc(l.unit_purchase_price)+' · '+esc(l.price_amendment_reason)+(l.price_amendment_approved_by?' · Approved by user '+esc(l.price_amendment_approved_by):' · Awaiting PO approval'):'')+'</p>').join(''));$('#poViewTitle').text(po.po_no);$('#poPrintStatus').text(label(po.status)+(po.status==='draft'?' — DRAFT / NOT APPROVED':po.status==='submitted'?' — AWAITING APPROVAL':po.status==='cancelled'?' — CANCELLED':''));const fields=[['PO Number',po.po_no],['PO Date',day(po.po_date)],['Supplier',po.supplier_code+' — '+po.supplier_name],['Department',po.department_name],['Supplier Address',po.supplier_address||'—'],['Purchase Request',po.pr_no],['Supplier Contact',[po.supplier_contact,po.supplier_phone,po.supplier_email].filter(Boolean).join(' / ')],['RFQ / Quotation',po.rfq_no+' / '+po.quotation_no],['Delivery Address',po.delivery_address],['Supplier Reference',po.supplier_reference]];$('#poDocumentInfo').html(fields.map(([n,v])=>`<p><strong>${esc(n)}:</strong> ${esc(v)}</p>`).join(''));$('#poDocumentItems').empty();po.items.forEach((line,i)=>{const row=$('<tr>');[i+1,line.item_code+' — '+line.item_name,line.unit,line.quantity,line.unit_purchase_price,line.discount,line.tax,line.line_total].forEach(v=>$('<td>').text(v).appendTo(row));$('#poDocumentItems').append(row);});$('#poDocumentTotals').html([['Subtotal',po.subtotal],['Discount',po.discount],['Tax',po.tax],['Grand Total ('+po.currency_code+')',po.total]].map(([n,v],i)=>`<tr><${i===3?'th':'td'}>${esc(n)}</${i===3?'th':'td'}><${i===3?'th':'td'}>${esc(v)}</${i===3?'th':'td'}></tr>`).join(''));$('#poDocumentTerms').text('Currency: '+po.currency_code+'\nPayment Terms: '+po.payment_terms_days+' days\nExpected Delivery: '+day(po.expected_delivery_date)+'\nDelivery Lead Time: '+po.lead_time_days+' days\nDelivery Terms: '+(po.delivery_terms||'—'));$('#poDocumentRemarks').text([po.remarks?'Remarks: '+po.remarks:'',po.approval_remarks?'Approval Remarks: '+po.approval_remarks:'',po.cancellation_reason?'Cancellation Reason: '+po.cancellation_reason:''].filter(Boolean).join('\n'));$('#poPrepared').text(po.prepared_by_name);$('#poPreparedDate').text('Date: '+day(po.created_at));$('#poApproved').text(po.approved_by_name||'__________________');$('#poApprovedDate').text('Date: '+(day(po.approved_at)||'__________________'));$('#poAudit').empty();audit.forEach(a=>$('<p>').text(label(a.action)+' | User '+a.user_id+' | '+new Date(a.created_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'})).appendTo('#poAudit'));open('poViewModal',true);}
function show(id){ajax(base+'/'+id).done(r=>documentView(r.data,r.audit));}
function action(id,type){ajax(base+'/'+id).done(r=>{decision={id,type};const po=r.data;$('#poActionTitle').text(label(type)+' '+po.po_no);$('#poActionInfo').text(po.supplier_name+' | '+po.currency_code+' '+po.total+' | '+label(po.status));const amended=po.items.some(l=>l.price_amendment_reason);$('#poActionReason').val('').prop('required',type==='cancel'||(type==='approve'&&amended));if(type==='approve'&&amended)$('#poActionInfo').append(document.createTextNode(' — Confirm negotiated cost amendments in approval remarks.')); open('poActionModal',true);});}
$('#poActionForm').on('submit',async function(e){e.preventDefault();if(busy||!decision||!this.reportValidity())return;setBusy(true);const result=await Swal.fire({title:label(decision.type)+' Purchase Order?',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!result.isConfirmed){setBusy(false);return;}ajax(base+'/'+decision.id+'/'+decision.type,'POST',{reason:$('#poActionReason').val()}).done(r=>{open('poActionModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function cleanupPrint(){document.body.classList.remove('po-printing');document.getElementById('poPrintRoot')?.remove();}window.addEventListener('afterprint',cleanupPrint);$('#printPo').on('click',async()=>{if(!current)return;cleanupPrint();const root=document.createElement('div');root.id='poPrintRoot';root.append(document.getElementById('poDocument').cloneNode(true));root.querySelectorAll('[id]').forEach(e=>e.removeAttribute('id'));document.body.append(root);try{await Promise.all([...root.querySelectorAll('img')].map(img=>img.decode()));document.body.classList.add('po-printing');window.print();}catch(e){cleanupPrint();notify('The hospital logo could not load. Reload and print again.');}});
if(!$.fn.DataTable){notify('The Purchase Order directory could not load. Reload this page.');return;}const text=$.fn.dataTable.render.text();table=$('#purchaseOrdersTable').DataTable({processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'desc']],ajax:{url:base,data:d=>{d.status=$('#filterPoStatus').val();d.date_from=$('#filterPoFrom').val();d.date_to=$('#filterPoTo').val();},dataSrc:r=>{document.querySelectorAll('[data-po-summary]').forEach(e=>e.textContent=Number(r.summary?.[e.dataset.poSummary]||0));return r.data;},error},columns:[{data:'po_no',render:text},{data:'po_date',render:day},{data:'supplier_name',render:text},{data:'pr_no',render:text},{data:'quotation_no',render:text},{data:'department_name',render:text},{data:null,render:p=>esc(p.currency_code+' '+money(p.total))},{data:'status',render:s=>`<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">${esc(label(s))}</span>`},{data:null,orderable:false,searchable:false,render:p=>{const b=(a,n)=>`<button data-po-action="${a}" data-id="${Number(p.id)}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]">${n}</button>`;let h=b('view','View / Print');if(p.status==='draft'&&canEdit)h+=b('edit','Edit')+b('submit','Submit');if(p.status==='submitted'&&canApprove)h+=b('approve','Approve');if((p.status==='draft'&&canEdit)||(['submitted','approved'].includes(p.status)&&canEdit&&canApprove))h+=b('cancel','Cancel');return `<div class="flex gap-2">${h}</div>`;}}],drawCallback:()=>window.lucide?.createIcons()});
$('#purchaseOrdersTable').on('click','[data-po-action]',function(){if(busy)return;const id=Number(this.dataset.id),type=this.dataset.poAction;if(type==='view')show(id);else if(type==='edit')edit(id);else action(id,type);});$('#filterPoStatus,#filterPoFrom,#filterPoTo').on('change',()=>table.ajax.reload());$('#resetPoFilters').on('click',()=>{$('#filterPoStatus,#filterPoFrom,#filterPoTo').val('');table.search('').ajax.reload();});
});
</script>
@endsection
