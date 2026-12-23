@extends('layouts.app')
@section('title','Goods Receipts')
@section('content')
<div class="w-full min-w-0 space-y-5 pb-8">
<div class="flex flex-wrap items-center justify-between gap-4"><div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Goods Receipts</h1><p class="mt-1 text-sm text-slate-500">Receive Purchase Orders, verify deliveries and post accepted stock.</p></div>@if($canCreate)<button id="addGrn" class="grn-primary">+ New Goods Receipt</button>@endif</div>
<div class="grid grid-cols-2 gap-4 lg:grid-cols-4">@foreach(['draft','verified','posted','reversed'] as $status)<div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs text-slate-500">{{ ucfirst($status) }}</p><p data-summary="{{ $status }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>@endforeach</div>
<section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b p-5"><h2 class="font-bold text-[color:var(--theme-primary-ink)]">Goods Receipt Directory</h2></div><div class="min-w-0 p-5"><div class="mb-5 flex flex-wrap items-end gap-3"><label class="grn-label">Status<select id="filterStatus" class="grn-input"><option value="">All statuses</option>@foreach(['draft','verified','posted','cancelled','reversed'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></label><label class="grn-label" style="width:230px">Store<select id="filterStore"><option value="">All stores</option></select></label><label class="grn-label">From<input id="filterFrom" type="date" class="grn-input"></label><label class="grn-label">To<input id="filterTo" type="date" class="grn-input"></label><button id="resetFilters" class="grn-secondary">Reset Filters</button></div><table id="goodsReceiptsTable" class="display stripe hover w-full"><thead><tr>@foreach(['GRN Number','Receipt Date','PO Number','Supplier','Receiving Store','Items','Accepted Value','Status','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div></section>
</div>
<div id="grnEditModal" class="grn-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true"><div class="grn-panel"><div class="grn-header"><h2 id="editTitle">New Goods Receipt</h2><button type="button" data-close="grnEditModal" aria-label="Close">×</button></div><form id="grnForm" class="grn-form"><input id="grnId" type="hidden"><div class="grn-body space-y-5 p-6"><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><label class="grn-label sm:col-span-2 lg:col-span-3">Purchase Order *<select id="sourcePo"><option value="">Search approved Purchase Order</option></select></label><label class="grn-label">GRN Number<input id="grnNo" readonly class="grn-input w-full" placeholder="Generated on save"></label><label class="grn-label">Receipt Date *<input id="receiptDate" type="date" required class="grn-input w-full"></label><label class="grn-label">Delivery Reference *<input id="deliveryReference" required maxlength="150" class="grn-input w-full"></label><label class="grn-label sm:col-span-2 lg:col-span-3">Receiving Store *<select id="receivingStore"><option value="">Select receiving store</option></select></label><label class="grn-label sm:col-span-2 lg:col-span-3">Remarks<textarea id="remarks" maxlength="5000" class="grn-input w-full"></textarea></label></div><dl id="sourceInfo" class="grid gap-3 rounded-xl bg-slate-50 p-4 sm:grid-cols-3"></dl><p class="text-xs text-slate-500">Acquisition cost includes allocated PO discounts and taxes. Actual cost changes require a reason. Stock and accounting change only on posting. Use Add Batch for additional lots.</p><div class="overflow-x-auto"><table class="grn-lines w-full" style="min-width:2250px"><thead><tr>@foreach(['Item / Unit','Ordered','Posted','Available','Received','Accepted','Rejected','Agreed Cost','Actual Cost','Value','Batch','Expiry','Rejection Reason','Cost Variance Reason','Remarks','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody id="receiptItems"></tbody></table></div><p id="receiptTotal" class="text-right font-semibold text-[color:var(--theme-primary-ink)]"></p></div><div class="grn-footer"><button type="button" data-close="grnEditModal" class="grn-secondary">Cancel</button><button type="submit" id="saveGrn" class="grn-primary">Save Draft</button></div></form></div></div>
<div id="grnViewModal" class="grn-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true"><div class="grn-panel"><div class="grn-header"><h2 id="viewTitle">Goods Receipt</h2><button data-close="grnViewModal" aria-label="Close">×</button></div><div class="grn-body p-6"><article id="receiptDocument" class="grn-paper"><div class="grn-letterhead"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" width="200" height="83"><div class="grn-hospital-names"><strong>DR. SUMAIT HOSPITAL</strong><strong>ISBITAALKA DR. SUMAIT</strong></div></div><h2 class="grn-document-title">GOODS RECEIVED NOTE</h2><p id="printStatus" class="grn-document-status"></p><div id="documentInfo" class="grn-document-info"></div><div class="grn-document-scroll"><table class="grn-document-items"><thead><tr><th>No.</th><th>Description / Unit</th><th>Ordered</th><th>Received</th><th>Accepted</th><th>Rejected</th><th>Batch / Expiry</th><th>Unit Cost</th><th>Value</th></tr></thead><tbody id="documentItems"></tbody></table></div><p id="documentTotal" style="text-align:right;font-weight:bold;margin:14px 0"></p><p id="documentRemarks" class="grn-remarks"></p><div class="grn-signatures"><section><strong>Received By</strong><p id="receivedBy"></p><p>Signature: __________________</p><p id="receivedDate"></p></section><section><strong>Verified By</strong><p id="verifiedBy"></p><p>Signature: __________________</p><p id="verifiedDate"></p></section><section><strong>Posted By</strong><p id="postedBy"></p><p>Signature: __________________</p><p id="postedDate"></p></section></div><p class="grn-document-note">Only accepted posted quantities enter this store’s inventory. Rejected goods are excluded.</p></article><section class="mt-6 border-t pt-4"><h3 class="font-semibold">Stock and Accounting</h3><div id="postingInfo" class="space-y-2 py-3 text-sm"></div><div id="stockInfo" class="overflow-x-auto text-sm"></div><h3 class="mt-5 font-semibold">Audit Trail</h3><div id="auditInfo" class="space-y-2 py-3 text-xs text-slate-500"></div></section></div><div class="grn-footer"><button data-close="grnViewModal" class="grn-secondary">Close</button><button id="printGrn" class="grn-primary">Print / Save PDF</button></div></div></div>
<div id="grnActionModal" class="grn-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true"><div class="grn-panel" style="max-width:680px"><div class="grn-header"><h2 id="actionTitle"></h2><button data-close="grnActionModal" aria-label="Close">×</button></div><form id="actionForm" class="grn-form"><div class="grn-body space-y-4 p-6"><p id="actionInfo" class="text-sm text-slate-600"></p><p id="actionHint" class="rounded-xl bg-slate-50 p-4 text-sm"></p><label id="reversalField" class="grn-label hidden">Reversal Date<input id="reversalDate" type="date" class="grn-input w-full"></label><label class="grn-label">Remarks / Correction Reason<textarea id="actionReason" maxlength="5000" class="grn-input w-full" rows="4"></textarea></label></div><div class="grn-footer"><button type="button" data-close="grnActionModal" class="grn-secondary">Close</button><button type="submit" class="grn-primary">Confirm</button></div></form></div></div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>


        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #goodsReceiptsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #goodsReceiptsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #goodsReceiptsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #goodsReceiptsTable tbody tr:hover {
            background: #f8fafc;
        }

        #goodsReceiptsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #goodsReceiptsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #goodsReceiptsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #goodsReceiptsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #goodsReceiptsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #goodsReceiptsTable_wrapper .dataTables_length,
        #goodsReceiptsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #goodsReceiptsTable_wrapper .dataTables_length select,
        #goodsReceiptsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #goodsReceiptsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #goodsReceiptsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #goodsReceiptsTable_wrapper .dataTables_info,
        #goodsReceiptsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #goodsReceiptsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #goodsReceiptsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #goodsReceiptsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #grnEditModal .select2-container {
            width: 100% !important;
        }

        #grnEditModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #grnEditModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #grnEditModal .select2-container--default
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
            #goodsReceiptsTable_wrapper .dataTables_length,
            #goodsReceiptsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #goodsReceiptsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #goodsReceiptsTable_wrapper .dataTables_info,
            #goodsReceiptsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    

.grn-label{display:block;min-width:0;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}.grn-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}.grn-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.grn-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;background:#0f172a99;align-items:center;justify-content:center}.grn-overlay.hidden{display:none}.grn-overlay:not(.hidden){display:flex}.grn-panel{display:flex;flex-direction:column;width:100%;max-width:1320px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}.grn-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0}.grn-body{min-height:0;flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain}.grn-form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}.grn-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}.grn-primary,.grn-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.grn-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.grn-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:#fff}.grn-overlay button:disabled{opacity:.5;cursor:wait}.grn-lines{border-collapse:collapse;font-size:13px}.grn-lines th{background:#f8fafc;color:var(--theme-primary-ink);padding:12px;text-align:left;font-size:12px}.grn-lines td{padding:12px;border:1px solid var(--theme-border);vertical-align:top;color:var(--theme-primary-ink)}.grn-lines input{width:110px}.grn-overlay .select2-container{width:100%!important;max-width:100%;margin-top:6px}.grn-overlay .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.grn-overlay .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.grn-overlay .select2-selection__arrow{height:40px!important}.grn-overlay .select2-results__options{max-height:220px}.grn-overlay .select2-search__field{width:100%!important;min-height:38px;border:1px solid var(--theme-border)!important;border-radius:6px;padding:8px!important}.grn-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere;padding:10px 12px;font-size:13px}.grn-overlay .select2-container--open{z-index:105}#goodsReceiptsTable_wrapper{max-width:100%;overflow:hidden}#grnPrintRoot{display:none}
.grn-paper{max-width:190mm;margin:0 auto;background:#fff;color:#111;font:10pt Arial,sans-serif}.grn-letterhead img{display:block;width:200px;height:auto;margin:0 auto 12px;object-fit:contain}.grn-hospital-names{display:flex;justify-content:space-between;gap:16px;font-size:12pt;padding:10px 0;border-bottom:1px solid #333}.grn-document-title{text-align:center;font:bold 15pt Georgia,serif;border-bottom:1px solid #333;padding:9px;margin:0}.grn-document-status{text-align:center;font-size:9pt;margin:7px 0 12px;font-weight:bold}.grn-document-info{display:grid;grid-template-columns:1fr 1fr;gap:8px 20px;margin:12px 0 18px}.grn-document-info p{margin:0;white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.45}.grn-document-items{width:100%;border-collapse:collapse;table-layout:fixed}.grn-document-items th,.grn-document-items td{border:1px solid #444;padding:7px 5px;text-align:right;font-size:9pt;overflow-wrap:anywhere;vertical-align:top}.grn-document-items th{background:#f1f5f9;font-weight:bold}.grn-document-items th:first-child,.grn-document-items td:first-child{width:5%;text-align:center}.grn-document-items th:nth-child(2),.grn-document-items td:nth-child(2){width:28%;text-align:left}.grn-document-items th:nth-child(3),.grn-document-items td:nth-child(3){width:8%;text-align:left}.grn-bottom{display:grid;grid-template-columns:1fr 44%;gap:20px;margin-top:14px}.grn-terms{font-size:9pt;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere}.grn-document-totals{border-collapse:collapse;width:100%;font-size:10pt}.grn-document-totals td,.grn-document-totals th{border:1px solid #444;padding:7px;text-align:right}.grn-document-totals th:first-child,.grn-document-totals td:first-child{text-align:left}.grn-signatures{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:28px;font-size:9pt;break-inside:avoid}.grn-signatures p{margin:12px 0;overflow-wrap:anywhere}.grn-remarks{white-space:pre-wrap;font-size:9pt;margin-top:18px;overflow-wrap:anywhere}.grn-document-note{text-align:center;border-top:1px solid #aaa;padding-top:9px;font-size:8pt;margin-top:22px}
@media(max-width:767px){.grn-overlay{padding:12px}.grn-panel{max-height:calc(100dvh - 24px)}.grn-header,.grn-footer{padding:16px}#grnViewModal .grn-body{overflow:auto}}
@media screen and (max-width:767px){.grn-paper{width:100%;min-width:0}.grn-letterhead img{width:160px}.grn-hospital-names{flex-direction:column;text-align:center;font-size:10pt;gap:4px}.grn-document-info{grid-template-columns:1fr}.grn-document-scroll{overflow-x:auto}.grn-document-items{min-width:650px}.grn-bottom{grid-template-columns:1fr;gap:14px}.grn-signatures{grid-template-columns:1fr}.grn-signatures section{padding-top:10px;border-top:1px solid #aaa}}
@media print{@page{size:A4 portrait;margin:13mm}html,body{background:#fff!important;color:#111!important;margin:0!important;padding:0!important}body.grn-printing> :not(#grnPrintRoot){display:none!important}body.grn-printing>#grnPrintRoot{display:block!important;position:static!important;height:auto!important;min-height:0!important;background:#fff!important;margin:0!important;padding:0!important;border:0!important;box-shadow:none!important}#grnPrintRoot .grn-paper{width:100%;max-width:none;min-width:0;height:auto;min-height:0;padding:0;margin:0;background:#fff;box-shadow:none;border:0}#grnPrintRoot .grn-document-scroll{overflow:visible!important}#grnPrintRoot .grn-document-items{min-width:0!important}#grnPrintRoot .grn-document-items th{background:#fff}#grnPrintRoot thead{display:table-header-group}#grnPrintRoot tr{break-inside:avoid}#grnPrintRoot .grn-letterhead,#grnPrintRoot .grn-document-info,#grnPrintRoot .grn-bottom,#grnPrintRoot .grn-signatures{break-inside:avoid}#grnPrintRoot .grn-letterhead{break-after:avoid}#grnPrintRoot .grn-signatures{margin-top:22px}#grnPrintRoot *{box-shadow:none!important}}

.grn-overlay .grn-lines input{width:115px}.grn-lines input[type=text]{width:180px}.grn-lines input[type=date]{width:150px}.grn-document-items th:nth-child(2),.grn-document-items td:nth-child(2){width:23%}.grn-document-items td{white-space:pre-wrap}.grn-document-items th:nth-child(7),.grn-document-items td:nth-child(7){width:15%;text-align:left}.grn-document-items td,.grn-document-items th{font-size:8pt}.grn-overlay .select2-search__field{min-height:38px;width:100%!important;border:1px solid var(--theme-border)!important;padding:8px!important;border-radius:6px}.grn-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere}.grn-overlay .select2-results__options{max-height:220px}#filterStore+.select2-container{min-width:220px}#grnActionModal{z-index:110}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';const base=@json(route('procurement.goods-receipts.index')),csrf=@json(csrf_token()),canCreate=@json($canCreate),canEdit=@json($canEdit),canVerify=@json($canVerify),canPost=@json($canPost),canReverse=@json($canReverse),defaultStore=@json($defaultStore);let table,busy=false,loading=false,version=0,source=null,current=null,decision=null;
const esc=v=>$('<div>').text(v??'').html(),day=v=>String(v||'').slice(0,10),label=v=>v==='return'?'Return to Draft':String(v||'').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase()),today=()=>{return window.HospitalTime.today();};
const scaled=(value,places)=>{const v=String(value||'0');if(!/^\d+(?:\.\d+)?$/.test(v))return 0n;const [w,f='']=v.split('.');return BigInt(w)*10n**BigInt(places)+BigInt((f+'0'.repeat(places)).slice(0,places));},cents=v=>(v/100n).toString()+'.'+(v%100n).toString().padStart(2,'0');
function notify(text,ok=false){return Swal.fire({icon:ok?'success':'error',text,confirmButtonColor:'var(--theme-secondary)'});}function error(xhr){if(xhr.statusText!=='abort')notify(xhr.responseJSON?.errors?Object.values(xhr.responseJSON.errors).flat().join('\n'):xhr.responseJSON?.message||'The receipt operation could not be completed.');}function ajax(url,method='GET',data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(error);}
function open(id,show){const m=document.getElementById(id);m.classList.toggle('hidden',!show);m.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.grn-overlay:not(.hidden)')?'hidden':'';if(show){m.querySelector('button').focus({preventScroll:true});m.querySelector('.grn-body').scrollTop=0;}}function setBusy(v){busy=v;$('.grn-overlay button').prop('disabled',v);$('#saveGrn').prop('disabled',v||loading);}function info(n,v){return `<div><dt class="text-xs text-slate-500">${esc(n)}</dt><dd class="mt-1 whitespace-pre-wrap text-sm font-medium text-[color:var(--theme-primary-ink)]">${esc(v??'—')}</dd></div>`;}
document.querySelectorAll('[data-close]').forEach(b=>b.addEventListener('click',()=>{if(!busy)open(b.dataset.close,false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!e.target.closest('.select2-container')&&!busy&&!Swal.isVisible()){const m=[...document.querySelectorAll('.grn-overlay:not(.hidden)')].pop();if(m)open(m.id,false);}});
function remote(selector,path,parent,extra={}){if($.fn.select2)$(selector).select2({width:'100%',dropdownParent:parent?$(parent):undefined,allowClear:true,placeholder:'Search',ajax:{url:base+'/'+path,delay:250,data:p=>({q:p.term,page:p.page||1,...extra}),processResults:r=>r}});}remote('#sourcePo','purchase-orders','#grnEditModal');remote('#receivingStore','stores','#grnEditModal');remote('#filterStore','stores',null,{history:1});
function reset(){version++;source=null;loading=false;document.getElementById('grnForm').reset();$('#grnId,#grnNo').val('');$('#receiptItems,#sourceInfo,#receiptTotal').empty();$('#receiptDate').val(today()).attr('max',today());$('#sourcePo').empty().append(new Option('Search approved Purchase Order','')).prop('disabled',false).trigger('change.select2');$('#receivingStore').empty().append(new Option('Select receiving store',''));if(defaultStore)$('#receivingStore').append(new Option(defaultStore.store_code+' — '+defaultStore.name,defaultStore.id,true,true));$('#receivingStore').trigger('change');setBusy(false);}
$('#addGrn').on('click',()=>{if(!canCreate||busy)return;reset();$('#editTitle').text('New Goods Receipt');open('grnEditModal',true);});
function appendLine(line,saved=null,empty=false){const row=$('<tr>').attr('data-source',line.id);[line.item_code+' — '+line.item_name+' / '+line.unit,line.quantity,line.allocation.posted_quantity,line.allocation.available_quantity].forEach(v=>$('<td>').text(v).appendTo(row));const input=(field,value,type='number',readOnly=false)=>{const e=$('<input>').attr({type,'data-field':field,class:'grn-input'}).val(value);if(type==='number')e.attr({min:0,step:field==='actual_unit_cost'?'0.0001':'0.001'});if(type==='text')e.attr('maxlength',field==='batch_no'?100:2000);if(readOnly)e.prop('readonly',true);$('<td>').append(e).appendTo(row);};const qty=empty?'0.000':line.allocation.available_quantity;input('received_quantity',saved?.received_quantity??qty);input('accepted_quantity',saved?.accepted_quantity??qty);input('rejected_quantity',saved?.rejected_quantity??'0.000','number',true);$('<td>').text(line.agreed_unit_cost).appendTo(row);input('actual_unit_cost',saved?.actual_unit_cost??line.agreed_unit_cost);$('<td data-value>').appendTo(row);input('batch_no',saved?.batch_no??'','text');input('expiry_date',day(saved?.expiry_date),'date');input('rejection_reason',saved?.rejection_reason??'','text');input('cost_variance_reason',saved?.cost_variance_reason??'','text');input('remarks',saved?.remarks??'','text');const actions=$('<td>');$('<button type="button" class="grn-secondary">').text('Add Batch').on('click',()=>{appendLine(line,null,true);calculate();}).appendTo(actions);$('<button type="button" class="grn-secondary mt-2">').text('Remove').on('click',()=>{row.remove();calculate();}).appendTo(actions);row.append(actions);if(line.item.track_batch)row.find('[data-field=batch_no]').attr('placeholder','Required');if(line.item.track_expiry)row.find('[data-field=expiry_date]').attr('title','Expiry date required');$('#receiptItems').append(row);}
function calculate(){let total=0n;$('#receiptItems tr').each(function(){const qty=scaled($(this).find('[data-field=accepted_quantity]').val(),3),cost=scaled($(this).find('[data-field=actual_unit_cost]').val(),4),value=(qty*cost+50000n)/100000n;$(this).find('[data-value]').text(cents(value));total+=value;});$('#receiptTotal').text('Accepted acquisition value: USD '+cents(total));}
function loadPo(id,record=null){const request=++version;source=null;$('#receiptItems,#sourceInfo,#receiptTotal').empty();if(!id){loading=false;setBusy(false);return;}loading=true;$('#saveGrn').prop('disabled',true);ajax(base+'/purchase-orders/'+id,'GET',{goods_receipt_id:record?.id}).done(r=>{if(request!==version)return;source=r.data;$('#sourceInfo').html([['Supplier',source.supplier_name],['Purchase Request',source.pr_no],['Department',source.department_name],['PO Number',source.po_no],['Currency',source.currency_code],['Payment Terms',source.payment_terms_days+' days']].map(([n,v])=>info(n,v)).join(''));$('#receiptDate').attr('min',day(source.approved_at||source.po_date));if(record){record.items.forEach(saved=>{const line=source.items.find(l=>Number(l.id)===Number(saved.purchase_order_item_id));if(line)appendLine(line,saved);});}else source.items.filter(l=>l.item?.is_stock_item&&Number(l.allocation.available_quantity)>0).forEach(l=>appendLine(l));calculate();}).always(()=>{if(request===version){loading=false;setBusy(false);}});}
$('#sourcePo').on('change',function(){loadPo(this.value);});$('#receiptItems').on('input change','input',function(){const row=$(this).closest('tr');if(['received_quantity','accepted_quantity'].includes(this.dataset.field)){let received=scaled(row.find('[data-field=received_quantity]').val(),3),accepted=scaled(row.find('[data-field=accepted_quantity]').val(),3);if(accepted>received){row.find('[data-field=accepted_quantity]').val((Number(received)/1000).toFixed(3));accepted=received;}row.find('[data-field=rejected_quantity]').val((Number(received-accepted)/1000).toFixed(3));}calculate();});
$('#grnForm').on('submit',function(e){e.preventDefault();if(busy||loading||!source)return;if(!$('#sourcePo').val()||!$('#receivingStore').val()||!$('#deliveryReference').val().trim()||!$('#receiptDate').val()){notify('Select the PO and store, receipt date and delivery reference.');return;}const items=[],totals=new Map();let invalid='';$('#receiptItems tr').each(function(){const line={purchase_order_item_id:Number(this.dataset.source)};$(this).find('[data-field]').each(function(){line[this.dataset.field]=this.value;});if(scaled(line.received_quantity,3)===0n)return;const item=source.items.find(l=>Number(l.id)===line.purchase_order_item_id);for(const f of ['received_quantity','accepted_quantity','rejected_quantity','actual_unit_cost']){const places=f==='actual_unit_cost'?4:3;if(!new RegExp('^\\d+(?:\\.\\d{1,'+places+'})?$').test(line[f]))invalid='Use non-negative quantities with at most 3 decimals and costs with at most 4 decimals.';}if(scaled(line.received_quantity,3)!==scaled(line.accepted_quantity,3)+scaled(line.rejected_quantity,3))invalid='Received must equal accepted plus rejected.';if(scaled(line.rejected_quantity,3)>0n&&!line.rejection_reason.trim())invalid='Enter the rejection reason.';if(item.item.track_batch&&!line.batch_no.trim())invalid='Enter required batch numbers.';if(item.item.track_expiry&&!line.expiry_date)invalid='Enter required expiry dates.';if(scaled(line.accepted_quantity,3)>0n&&line.expiry_date&&line.expiry_date<=$('#receiptDate').val())invalid='Expired stock must be rejected.';if(scaled(line.actual_unit_cost,4)!==scaled(item.agreed_unit_cost,4)&&!line.cost_variance_reason.trim())invalid='Explain the acquisition cost change.';totals.set(line.purchase_order_item_id,(totals.get(line.purchase_order_item_id)||0n)+scaled(line.accepted_quantity,3));items.push(line);});totals.forEach((qty,id)=>{if(qty>scaled(source.items.find(l=>Number(l.id)===id).allocation.available_quantity,3))invalid='Accepted quantities across batches exceed the available PO allocation.';});if(invalid||!items.length){notify(invalid||'Enter at least one received item.');return;}if(!this.reportValidity())return;const id=$('#grnId').val();setBusy(true);ajax(id?base+'/'+id:base,id?'PUT':'POST',{purchase_order_id:source.id,store_id:$('#receivingStore').val(),receipt_date:$('#receiptDate').val(),delivery_reference:$('#deliveryReference').val(),remarks:$('#remarks').val(),items}).done(r=>{open('grnEditModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function edit(id){ajax(base+'/'+id).done(r=>{const g=r.data;if(g.status!=='draft'){notify('Only drafts can be edited.');return;}reset();$('#grnId').val(g.id);$('#grnNo').val(g.grn_no);$('#receiptDate').val(day(g.receipt_date));$('#deliveryReference').val(g.delivery_reference);$('#remarks').val(g.remarks);$('#sourcePo').append(new Option(g.po_no,g.purchase_order_id,true,true)).prop('disabled',true).trigger('change.select2');$('#receivingStore').empty().append(new Option(g.store_code+' — '+g.store_name,g.store_id,true,true)).trigger('change');$('#editTitle').text('Edit '+g.grn_no);loadPo(g.purchase_order_id,g);open('grnEditModal',true);});}
function view(id){ajax(base+'/'+id).done(r=>{const g=r.data;current=g;$('#viewTitle').text(g.grn_no);$('#printStatus').text(label(g.status)+(['draft','verified'].includes(g.status)?' — NOT POSTED':''));$('#documentInfo').html([['GRN Number',g.grn_no],['Receipt Date',day(g.receipt_date)],['PO Number',g.po_no],['Supplier',g.supplier_code+' — '+g.supplier_name],['Receiving Store',g.store_code+' — '+g.store_name],['Department',g.department_name],['Delivery Reference',g.delivery_reference],['Journal',g.journal?.journal_number||'Not posted']].map(([n,v])=>`<p><strong>${esc(n)}:</strong> ${esc(v)}</p>`).join(''));$('#documentItems').empty();g.items.forEach((l,i)=>{const tr=$('<tr>');[i+1,l.item_code+' — '+l.item_name+' / '+l.unit+(l.rejection_reason?'\nRejected: '+l.rejection_reason:''),l.ordered_quantity,l.received_quantity,l.accepted_quantity,l.rejected_quantity,(l.batch_no||'—')+'\n'+(day(l.expiry_date)||'—'),l.actual_unit_cost,l.accepted_value].forEach(v=>$('<td>').text(v).appendTo(tr));$('#documentItems').append(tr);});$('#documentTotal').text('Accepted acquisition value: '+g.currency_code+' '+g.accepted_value);$('#documentRemarks').text([g.remarks,g.verification_remarks?'Verification: '+g.verification_remarks:'',g.cancellation_reason?'Cancellation: '+g.cancellation_reason:'',g.reversal_reason?'Reversed '+day(g.reversal_date)+': '+g.reversal_reason+' | '+(g.reversal_journal?.journal_number||'No monetary journal'):''].filter(Boolean).join('\n'));$('#receivedBy').text(g.received_by_name);$('#receivedDate').text('Date: '+day(g.receipt_date));$('#verifiedBy').text(g.verified_by_name||'__________________');$('#verifiedDate').text('Date: '+(day(g.verified_at)||'__________________'));$('#postedBy').text(g.posted_by_name||'__________________');$('#postedDate').text('Date: '+(day(g.posted_at)||'__________________'));$('#postingInfo').empty();if(g.journal){$('<p>').text('Journal: '+g.journal.journal_number+' | Debit '+g.journal.total_debit+' | Credit '+g.journal.total_credit).appendTo('#postingInfo');g.journal.lines.forEach(l=>$('<p>').text(l.account.account_code+' — '+l.account.account_name+' | Debit '+l.debit+' | Credit '+l.credit).appendTo('#postingInfo'));}else $('<p>').text(g.posted_at?'No monetary journal: accepted value is zero.':'No stock or journal posting yet.').appendTo('#postingInfo');if(g.reversal_journal)$('<p>').text('Reversal journal: '+g.reversal_journal.journal_number).appendTo('#postingInfo');r.movements.forEach(m=>$('<p>').text(label(m.movement)+' | '+m.item_code+' | '+m.quantity+' | '+m.date+' | Batch '+(m.batch_no||'—')).appendTo('#postingInfo'));$('#stockInfo').empty();if(!r.stock_balances.length)$('#stockInfo').text(r.stock_balances_access===false?'Store inventory balances are outside your access.':'No accepted posted receipt stock in this store.');else{const t=$('<table class="grn-lines w-full">').append('<thead><tr><th>Item</th><th>Batch</th><th>Expiry</th><th>Quantity</th><th>Value (USD)</th></tr></thead>'),body=$('<tbody>');r.stock_balances.forEach(b=>{const row=$('<tr>');[b.item_code+' — '+b.item_name,b.batch_no||'—',b.expiry_date||'—',b.quantity,b.acquisition_value].forEach(v=>$('<td>').text(v).appendTo(row));body.append(row);});$('#stockInfo').append(t.append(body));}$('#auditInfo').empty();r.audit.forEach(a=>$('<p>').text(label(a.action)+' | User '+a.user_id+' | '+new Date(a.created_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'})+(a.after_data?.decision_reason?' | '+a.after_data.decision_reason:'')).appendTo('#auditInfo'));open('grnViewModal',true);});}
function action(id,type){ajax(base+'/'+id).done(r=>{const g=r.data;decision={id,type};$('#actionTitle').text(label(type)+' '+g.grn_no);$('#actionInfo').text(g.po_no+' | '+g.store_name+' | USD '+g.accepted_value);$('#actionHint').text({verify:'Confirm quantities, batch details and acquisition costs. Verification creates no stock or journal entries.',post:'Post accepted quantities to this store and create the balanced Inventory / GRNI journal atomically.',return:'Return this unposted verified receipt to draft. Its verification remains in the audit trail.',cancel:'Cancel this draft and release its PO allocation.',reverse:'Reverse accepted stock and the original journal together. Original records remain intact.'}[type]);$('#actionReason').val('').prop('required',['return','cancel','reverse'].includes(type));$('#reversalField').toggleClass('hidden',type!=='reverse');$('#reversalDate').val(today()).attr({min:day(g.receipt_date),max:today()}).prop('required',type==='reverse');open('grnActionModal',true);});}
$('#actionForm').on('submit',async function(e){e.preventDefault();if(busy||!decision||!this.reportValidity())return;setBusy(true);const answer=await Swal.fire({title:label(decision.type)+' Goods Receipt?',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!answer.isConfirmed){setBusy(false);return;}const data={reason:$('#actionReason').val()};if(decision.type==='reverse')data.reversal_date=$('#reversalDate').val();ajax(base+'/'+decision.id+'/'+decision.type,'POST',data).done(r=>{open('grnActionModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function cleanupPrint(){document.body.classList.remove('grn-printing');document.getElementById('grnPrintRoot')?.remove();}window.addEventListener('afterprint',cleanupPrint);$('#printGrn').on('click',async()=>{if(!current)return;cleanupPrint();const root=document.createElement('div');root.id='grnPrintRoot';root.append(document.getElementById('receiptDocument').cloneNode(true));root.querySelectorAll('[id]').forEach(e=>e.removeAttribute('id'));document.body.append(root);try{await Promise.all([...root.querySelectorAll('img')].map(img=>img.decode()));document.body.classList.add('grn-printing');window.print();}catch(e){cleanupPrint();notify('The hospital logo could not load. Reload and try again.');}});
if(!$.fn.DataTable){notify('The Goods Receipt Directory could not load. Reload this page.');return;}const text=$.fn.dataTable.render.text();table=$('#goodsReceiptsTable').DataTable({processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'desc']],ajax:{url:base,data:d=>{d.status=$('#filterStatus').val();d.store_id=$('#filterStore').val();d.date_from=$('#filterFrom').val();d.date_to=$('#filterTo').val();},dataSrc:r=>{document.querySelectorAll('[data-summary]').forEach(e=>e.textContent=Number(r.summary?.[e.dataset.summary]||0));return r.data;},error},columns:[{data:'grn_no',render:text},{data:'receipt_date',render:day},{data:'po_no',render:text},{data:'supplier_name',render:text},{data:'store_name',render:text},{data:'items_count'},{data:'accepted_value',render:v=>'USD '+esc(v)},{data:'status',render:v=>`<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">${esc(label(v))}</span>`},{data:null,orderable:false,searchable:false,render:g=>{const b=(a,n)=>`<button data-action="${a}" data-id="${Number(g.id)}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]">${n}</button>`;let h=b('view','View / Print');if(g.status==='draft'){if(canEdit)h+=b('edit','Edit')+b('cancel','Cancel');if(canVerify)h+=b('verify','Verify');}if(g.status==='verified'){if(canPost)h+=b('post','Post');if(canVerify)h+=b('return','Return to Draft');}if(g.status==='posted'&&canReverse)h+=b('reverse','Reverse');return `<div class="flex gap-2">${h}</div>`;}}],drawCallback:()=>window.lucide?.createIcons()});$('#goodsReceiptsTable').on('click','[data-action]',function(){if(busy)return;const id=Number(this.dataset.id),type=this.dataset.action;if(type==='view')view(id);else if(type==='edit')edit(id);else action(id,type);});$('#filterStatus,#filterStore,#filterFrom,#filterTo').on('change',()=>table.ajax.reload());$('#resetFilters').on('click',()=>{$('#filterStatus,#filterFrom,#filterTo').val('');$('#filterStore').val(null).trigger('change.select2');table.search('').ajax.reload();});
});
</script>
@endsection
