@extends('layouts.app')
@section('title','Supplier Quotations')
@section('content')
<div class="w-full min-w-0 max-w-none space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-4"><div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Supplier Quotations</h1><p class="mt-1 text-sm text-slate-500">Record supplier offers, compare prices and terms, and authorize an RFQ award.</p></div><div class="flex flex-wrap gap-3"><button id="openComparison" class="quote-secondary inline-flex items-center gap-2"><i data-lucide="columns-3" class="h-4 w-4"></i>Compare / RFQ Collection</button>@if($canCreate)<button id="addQuotation" class="quote-primary inline-flex items-center gap-2"><i data-lucide="plus" class="h-4 w-4"></i>Add Quotation</button>@endif</div></div>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">@foreach(['draft','submitted','evaluated','awarded'] as $status)<div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs font-medium text-slate-500">{{ ucfirst($status) }}</p><p data-summary="{{ $status }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>@endforeach</div>
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-5 py-5"><h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]"><i data-lucide="file-spreadsheet" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>Supplier Quotation Directory</h2></div><div class="min-w-0 p-3 md:p-5"><div class="mb-5 flex flex-wrap items-end gap-3">
    <label class="quote-label">RFQ<select id="filterQuoteRfq" class="w-56"><option value="">All RFQs</option></select></label><label class="quote-label">Supplier<select id="filterQuoteSupplier" class="w-56"><option value="">All suppliers</option></select></label><label class="quote-label">Status<select id="filterQuoteStatus" class="quote-input mt-1.5"><option value="">All statuses</option>@foreach(['draft','submitted','evaluated','awarded','rejected','cancelled'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select></label><label class="quote-label">Date From<input id="filterQuoteFrom" type="date" class="quote-input mt-1.5"></label><label class="quote-label">Date To<input id="filterQuoteTo" type="date" class="quote-input mt-1.5"></label><button id="resetQuotationFilters" class="quote-secondary">Reset Filters</button></div>
    <table id="quotationsTable" class="display stripe hover w-full" style="width:100%"><thead><tr>@foreach(['Quotation Number','RFQ Number','Supplier','Quotation Date','Valid Until','Total Amount','Currency','Status','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div></section>
</div>
<div id="quoteEditModal" class="quote-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="quoteEditTitle"><div class="quote-panel"><div class="quote-header"><div><h2 id="quoteEditTitle" class="text-lg font-semibold">Add Supplier Quotation</h2><p class="text-xs text-slate-200">Supplier prices and terms; discounts and taxes are absolute line amounts.</p></div><button data-close-quote="quoteEditModal" aria-label="Close modal"><i data-lucide="x" class="h-5 w-5"></i></button></div>
<form id="quotationForm" class="quote-form" novalidate>@csrf<input id="quotationId" type="hidden"><div class="quote-body space-y-5 p-5 sm:p-6"><div class="grid gap-4 sm:grid-cols-2"><label class="quote-label">Issued RFQ<select id="quoteRfq" class="w-full"><option value="">Select issued RFQ</option></select></label><label class="quote-label">Invited Supplier<select id="quoteSupplier" class="w-full"><option value="">Select invited supplier</option></select></label><label class="quote-label ">Supplier Original Reference<div class="mt-1.5"><input id="quote_supplier_reference" class="quote-input w-full" type="text" maxlength="150"></div></label>
<label class="quote-label ">Quotation Date<div class="mt-1.5"><input id="quote_quotation_date" class="quote-input w-full" type="date" maxlength="150"></div></label>
<label class="quote-label ">Actual Received Date<div class="mt-1.5"><input id="quote_received_date" class="quote-input w-full" type="date" maxlength="150"></div></label>
<label class="quote-label ">Valid Until<div class="mt-1.5"><input id="quote_valid_until" class="quote-input w-full" type="date" maxlength="150"></div></label>
<label class="quote-label ">Currency<div class="mt-1.5"><select id="quote_currency_code" class="quote-input w-full">@foreach($currencies as $currency)<option value="{{ $currency->code }}">{{ $currency->code }} — {{ $currency->name }}</option>@endforeach</select></div></label>
<label class="quote-label ">Delivery Lead Time (days)<div class="mt-1.5"><input id="quote_lead_time_days" class="quote-input w-full" type="number" min="0" max="3650" step="1"></div></label>
<label class="quote-label ">Payment Terms (days)<div class="mt-1.5"><input id="quote_payment_terms_days" class="quote-input w-full" type="number" min="0" max="3650" step="1"></div></label>
<label class="quote-label sm:col-span-2">Delivery Terms<div class="mt-1.5"><textarea id="quote_delivery_terms" class="quote-input w-full" rows="2" maxlength="5000"></textarea></div></label>
<label class="quote-label sm:col-span-2">Late Entry Reason (approval permission required)<div class="mt-1.5"><textarea id="quote_late_entry_reason" class="quote-input w-full" rows="2" maxlength="5000"></textarea></div></label>
<label class="quote-label sm:col-span-2">Remarks<div class="mt-1.5"><textarea id="quote_remarks" class="quote-input w-full" rows="2" maxlength="5000"></textarea></div></label>
</div><dl id="quoteSourceInfo" class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3 hidden"></dl><p id="quoteEntryMessage" class="text-sm text-slate-500" role="status">Choose an issued RFQ to load its invited suppliers and items.</p><div class="overflow-x-auto rounded-xl border border-slate-200"><table class="quote-lines min-w-[1700px] w-full"><thead><tr>@foreach(['Item Code','Item Name','Unit','RFQ Qty','Offered Qty','Unit Purchase Price','Discount Amount','Tax Amount','Line Total','Availability','Lead Days','Shelf-life Commitment','Remarks'] as $text)<th>{{ $text }}</th>@endforeach</tr></thead><tbody id="quotationItems"></tbody></table></div><div id="quotationTotals" class="flex flex-wrap justify-end gap-6 rounded-xl bg-slate-50 p-4 text-sm font-semibold text-[color:var(--theme-primary-ink)]"></div></div><div class="quote-footer"><button type="button" data-close-quote="quoteEditModal" class="quote-secondary">Close</button><button id="saveQuotation" type="submit" class="quote-primary">Save Draft</button></div></form></div></div>
<div id="quoteViewModal" class="quote-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="quoteViewTitle"><div class="quote-panel"><div class="quote-header"><h2 id="quoteViewTitle" class="text-lg font-semibold">Quotation Details</h2><button data-close-quote="quoteViewModal" aria-label="Close modal"><i data-lucide="x" class="h-5 w-5"></i></button></div><div class="quote-body space-y-5 p-5 sm:p-6"><dl id="quoteViewInfo" class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3"></dl><div class="overflow-x-auto"><table class="quote-lines w-full min-w-[1300px]"><thead><tr>@foreach(['Item / Unit','Offered Qty','Unit Price','Discount','Tax','Line Total','Availability','Lead Days','Shelf-life','Remarks'] as $text)<th>{{ $text }}</th>@endforeach</tr></thead><tbody id="quoteViewLines"></tbody></table></div><div id="quoteViewHistory" class="space-y-2 text-sm"></div></div><div class="quote-footer"><button data-close-quote="quoteViewModal" class="quote-secondary">Close</button></div></div></div>
<div id="quoteCompareModal" class="quote-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="quoteCompareTitle"><div class="quote-panel"><div class="quote-header"><h2 id="quoteCompareTitle" class="text-lg font-semibold">Quotation Comparison / RFQ Collection</h2><button data-close-quote="quoteCompareModal" aria-label="Close modal"><i data-lucide="x" class="h-5 w-5"></i></button></div><div class="quote-body space-y-5 p-5 sm:p-6"><label class="quote-label">RFQ<select id="compareRfq" class="w-full"><option value="">Select RFQ</option></select></label><div id="quoteRfqOutcome" class="rounded-xl bg-slate-50 p-4 text-sm text-[color:var(--theme-primary-ink)]"></div><div id="quoteCollectionActions" class="flex flex-wrap gap-3"></div><p id="quoteComparisonBasis" class="text-sm text-slate-500"></p><div id="quoteComparison" class="space-y-5"></div><div id="quoteRfqAudit" class="text-sm"></div></div><div class="quote-footer"><button data-close-quote="quoteCompareModal" class="quote-secondary">Close</button></div></div></div>
<div id="quoteActionModal" class="quote-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="quoteActionTitle"><div class="quote-panel" style="max-width:680px"><div class="quote-header"><h2 id="quoteActionTitle" class="text-lg font-semibold"></h2><button data-close-quote="quoteActionModal" aria-label="Close modal"><i data-lucide="x" class="h-5 w-5"></i></button></div><form id="quoteActionForm" class="quote-form" novalidate><div class="quote-body space-y-4 p-5 sm:p-6"><p id="quoteActionContext" class="text-sm text-slate-600"></p><label class="quote-label">Reason / Justification<textarea id="quoteActionReason" rows="4" maxlength="5000" class="quote-input mt-1.5 w-full"></textarea></label></div><div class="quote-footer"><button type="button" data-close-quote="quoteActionModal" class="quote-secondary">Close</button><button type="submit" id="quoteActionConfirm" class="quote-primary">Confirm</button></div></form></div></div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>

        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #quotationsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #quotationsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #quotationsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #quotationsTable tbody tr:hover {
            background: #f8fafc;
        }

        #quotationsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #quotationsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #quotationsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #quotationsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #quotationsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #quotationsTable_wrapper .dataTables_length,
        #quotationsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #quotationsTable_wrapper .dataTables_length select,
        #quotationsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #quotationsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #quotationsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #quotationsTable_wrapper .dataTables_info,
        #quotationsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #quotationsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #quotationsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #quotationsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #quoteEditModal .select2-container {
            width: 100% !important;
        }

        #quoteEditModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #quoteEditModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #quoteEditModal .select2-container--default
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
            #quotationsTable_wrapper .dataTables_length,
            #quotationsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #quotationsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #quotationsTable_wrapper .dataTables_info,
            #quotationsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    
.quote-label{display:block;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}.quote-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}.quote-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.quote-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;background:#0f172a99;align-items:center;justify-content:center}#quoteActionModal{z-index:110}.quote-overlay.hidden{display:none}.quote-overlay:not(.hidden){display:flex}.quote-panel{display:flex;flex-direction:column;width:100%;max-width:1320px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:white;box-shadow:0 20px 60px #0003}.quote-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0}.quote-body{min-height:0;flex:1 1 auto;overflow-y:auto}.quote-form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}.quote-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}.quote-primary,.quote-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.quote-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.quote-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:white}.quote-overlay button:disabled{opacity:.5;cursor:wait}.quote-lines{border-collapse:collapse;font-size:13px}.quote-lines th{text-align:left;background:#f8fafc;color:var(--theme-primary-ink);padding:12px;font-size:12px}.quote-lines td{padding:12px;border:1px solid var(--theme-border);vertical-align:top;color:var(--theme-primary-ink)}.quote-lines input{width:125px}.quote-lines input[data-field=shelf_life_commitment],.quote-lines input[data-field=remarks]{width:180px}.quote-overlay .select2-container{width:100%!important;max-width:100%;margin-top:6px}.quote-overlay .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.quote-overlay .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.quote-overlay .select2-selection__arrow{height:40px!important}.quote-overlay .select2-results__options{max-height:220px}.quote-comparison-low{background:#ecfdf5!important}.quote-compare-cell{min-width:240px;white-space:normal!important}#quotationsTable_wrapper{max-width:100%;overflow:hidden}@media(max-width:767px){.quote-overlay{padding:12px}.quote-panel{max-height:calc(100dvh - 24px)}.quote-header,.quote-footer{padding:16px}}
.quote-overlay .quote-label{min-width:0}.quote-overlay .select2-dropdown{border-color:var(--theme-border);box-shadow:0 8px 20px #23699A1a}.quote-overlay .select2-search__field{width:100%!important;min-height:38px;border:1px solid var(--theme-border)!important;border-radius:6px;padding:8px!important}.quote-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere;padding:10px 12px;font-size:13px}.quote-overlay .select2-container--open{z-index:105}.quote-overlay .select2-selection__rendered{overflow:hidden;text-overflow:ellipsis}.quote-body{overscroll-behavior:contain}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';const base=@json(route('procurement.quotations.index')),csrf=@json(csrf_token()),canCreate=@json($canCreate),canEdit=@json($canEdit),canApprove=@json($canApprove);let table,busy=false,loading=false,entryLoading=false,loadVersion=0,currentRfq=null,actionState=null,lastFocus=null;
const escape=v=>$('<div>').text(v??'').html(),money=v=>Number(v||0).toFixed(4),day=v=>String(v||'').slice(0,10),date=v=>v?new Date(v).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'—',label=v=>String(v||'').replaceAll('_',' ').replace(/\b\w/g,c=>c.toUpperCase());
function notify(text,success=false){return Swal.fire({icon:success?'success':'error',text,confirmButtonColor:'var(--theme-secondary)'});}function error(xhr){if(xhr.statusText==='abort')return;const r=xhr.responseJSON;notify(r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||'The quotation operation could not be completed.');}function ajax(url,method,data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(error);}
function open(id,show){const m=document.getElementById(id);m.classList.toggle('hidden',!show);m.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.quote-overlay:not(.hidden)')?'hidden':'';if(show){m.querySelector('button').focus({preventScroll:true});m.querySelector('.quote-body').scrollTop=0;}else lastFocus?.focus({preventScroll:true});}function setBusy(v){busy=v;$('.quote-overlay button').prop('disabled',v);$('#saveQuotation').prop('disabled',v||entryLoading);}function info(n,v){return `<div><dt class="text-xs text-slate-500">${escape(n)}</dt><dd class="mt-1 whitespace-pre-wrap text-sm font-medium text-[color:var(--theme-primary-ink)]">${escape(v??'—')}</dd></div>`;}function today(){return window.HospitalTime.today();}
function reset(){currentRfq=null;$('#quoteSourceInfo').empty().addClass('hidden');loading=true;loadVersion++;entryLoading=false;document.getElementById('quotationForm').reset();$('#quotationId').val('');$('#quoteRfq').empty().append(new Option('Select issued RFQ','')).prop('disabled',false).trigger('change');$('#quoteSupplier').empty().append(new Option('Select invited supplier','')).prop('disabled',false).trigger('change');$('#quote_quotation_date,#quote_received_date,#quote_valid_until').val(today());$('#quote_currency_code').val('USD').trigger('change');$('#quote_lead_time_days,#quote_payment_terms_days').val('0');$('#quotationItems').empty();$('#quotationTotals').empty();$('#quoteEntryMessage').text('Choose an issued RFQ to load its invited suppliers and items.');loading=false;setBusy(false);}
document.getElementById('addQuotation')?.addEventListener('click',function(){if(busy||!canCreate)return;lastFocus=this;reset();$('#quoteEditTitle').text('Add Supplier Quotation');open('quoteEditModal',true);});document.querySelectorAll('[data-close-quote]').forEach(b=>b.addEventListener('click',()=>{if(!busy)open(b.dataset.closeQuote,false);}));document.querySelectorAll('.quote-overlay').forEach(m=>m.addEventListener('click',e=>{if(e.target===m&&!busy)open(m.id,false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&e.target.closest('.select2-container'))return;if(e.key==='Escape'&&!busy&&!Swal.isVisible()){const m=[...document.querySelectorAll('.quote-overlay:not(.hidden)')].pop();if(m)open(m.id,false);}});
function remote(select,url,parent,extra={}){if($.fn.select2)$(select).select2({width:'100%',dropdownParent:parent?$(parent):undefined,allowClear:true,placeholder:'Search',ajax:{url,delay:250,data:p=>({q:p.term,page:p.page||1,...extra}),processResults:r=>r}});}remote('#quoteRfq',base+'/rfqs','#quoteEditModal');remote('#filterQuoteRfq',base+'/rfqs',null,{mode:'all'});remote('#filterQuoteSupplier',base+'/suppliers');remote('#compareRfq',base+'/rfqs','#quoteCompareModal',{mode:'all'});if($.fn.select2){$('#quoteSupplier,#quote_currency_code').select2({width:'100%',dropdownParent:$('#quoteEditModal')});}
function calculate(){let subtotal=0,discount=0,tax=0;$('#quotationItems tr').each(function(){const q=Number($(this).find('[data-field=offered_quantity]').val()||0),p=Number($(this).find('[data-field=unit_purchase_price]').val()||0),d=Number($(this).find('[data-field=discount]').val()||0),t=Number($(this).find('[data-field=tax]').val()||0);const gross=Number((q*p).toFixed(4));$(this).find('.line-total').text(money(gross-d+t));subtotal+=gross;discount+=d;tax+=t;});$('#quotationTotals').text(`Subtotal: ${money(subtotal)} | Discount: ${money(discount)} | Tax: ${money(tax)} | Total: ${money(subtotal-discount+tax)} ${$('#quote_currency_code').val()||''}`);}
function renderLines(lines,previous=[]){const map=new Map(previous.map(l=>[Number(l.rfq_item_id),l]));$('#quotationItems').empty();lines.forEach(source=>{const saved=map.get(source.id),row=$('<tr>').attr('data-rfq-item',source.id);const cell=v=>$('<td>').text(v??'—').appendTo(row);cell(source.item_code);cell(source.item_name);cell(source.unit);cell(source.quantity);
const input=(field,value,type='number')=>{const e=$('<input>').attr({type,'data-field':field,class:'quote-input'}).val(value);if(type==='number')e.attr({min:0,step:field==='offered_quantity'?'0.001':field==='lead_time_days'?'1':'0.0001',max:field==='offered_quantity'?source.quantity:field==='lead_time_days'?3650:'9999999999999999.9999'});else e.attr('maxlength',2000);$('<td>').append(e).appendTo(row);};
input('offered_quantity',saved?.offered_quantity??source.quantity);input('unit_purchase_price',saved?.unit_purchase_price??'0.0000');input('discount',saved?.discount??'0.0000');input('tax',saved?.tax??'0.0000');$('<td class="line-total">').appendTo(row);const select=$('<select data-field="availability" class="quote-input">').append(new Option('Available','available'),new Option('Backorder','backorder'),new Option('Unavailable','unavailable')).val(saved?.availability??'available');$('<td>').append(select).appendTo(row);input('lead_time_days',saved?.lead_time_days??0);input('shelf_life_commitment',saved?.shelf_life_commitment??'','text');input('remarks',saved?.remarks??'','text');$('#quotationItems').append(row);});calculate();}
function showSource(rfq){$('#quoteSourceInfo').removeClass('hidden').html(info('Purchase Request',rfq.purchase_request?.request_no)+info('Department',rfq.purchase_request?.department?.name)+info('Quotation Deadline',day(rfq.quotation_deadline))+info('Invited Suppliers',rfq.invitations.map(s=>s.supplier_name).join(', '))+info('RFQ Items',rfq.items.length));}
function loadRfq(id,record=null){const version=++loadVersion;currentRfq=null;entryLoading=!!id;$('#saveQuotation').prop('disabled',true);$('#quotationItems,#quotationTotals,#quoteSourceInfo').empty();$('#quoteSourceInfo').addClass('hidden');loading=true;$('#quoteSupplier').empty().append(new Option('Select invited supplier','')).trigger('change');loading=false;if(!id){entryLoading=false;$('#quoteEntryMessage').text('Choose an issued RFQ to load its invited suppliers and items.');$('#saveQuotation').prop('disabled',busy);return;}ajax(base+'/rfqs/'+id,'GET').done(r=>{if(version!==loadVersion)return;const rfq=r.data;currentRfq=rfq;showSource(rfq);loading=true;rfq.invitations.forEach(s=>{if(!s.supplier?.is_active&&Number(record?.supplier_id)!==Number(s.supplier_id))return;const option=new Option(s.supplier_code+' — '+s.supplier_name,s.supplier_id,false,Number(record?.supplier_id)===Number(s.supplier_id));$(option).data('defaults',s.supplier);$('#quoteSupplier').append(option);});$('#quoteSupplier').prop('disabled',!!record).trigger('change');loading=false;if(record)renderLines(rfq.items,record.items??[]);$('#quote_quotation_date').attr({min:day(rfq.rfq_date),max:today()});$('#quote_received_date').attr({min:day(rfq.issued_at||rfq.rfq_date),max:today()});$('#quoteEntryMessage').text(record?'Edit the supplier offer below.':'Select an invited supplier to enter its quotation. RFQ items: '+rfq.items.map(i=>i.item_code+' — '+i.item_name+' ('+i.quantity+' '+i.unit+')').join('; '));}).always(()=>{if(version===loadVersion){entryLoading=false;$('#saveQuotation').prop('disabled',busy);}});}
$('#quoteRfq').on('change',function(){if(!loading)loadRfq(this.value);});$('#quoteSupplier').on('change',function(){if(loading)return;const defaults=$(this).find(':selected').data('defaults');if(defaults&&currentRfq){$('#quote_payment_terms_days').val(defaults.payment_terms_days);$('#quote_currency_code').val(defaults.currency_code).trigger('change');renderLines(currentRfq.items);$('#quoteEntryMessage').text('Enter this supplier’s offered quantities and prices. Discounts and taxes are absolute line amounts.');}else{$('#quotationItems,#quotationTotals').empty();}});$('#quotationItems').on('input change','input,select',calculate);$('#quote_currency_code').on('change',calculate);
function validateEntry(p){const fail=m=>{notify(m);return false;};if(!currentRfq||!currentRfq.invitations.some(s=>Number(s.supplier_id)===Number(p.supplier_id)&&s.supplier?.is_active))return fail('Choose an eligible active invited supplier.');if(!p.supplier_reference?.trim())return fail('Enter the supplier original reference.');const dates=[p.quotation_date,p.received_date,p.valid_until];if(dates.some(d=>!/^\d{4}-\d{2}-\d{2}$/.test(d)))return fail('Enter all quotation dates.');if(p.quotation_date<day(currentRfq.rfq_date)||p.quotation_date>today()||p.received_date<p.quotation_date||p.received_date<day(currentRfq.issued_at||currentRfq.rfq_date)||p.received_date>today()||p.valid_until<p.quotation_date)return fail('Check the quotation, received and validity dates.');if((today()>day(currentRfq.quotation_deadline)||p.received_date>day(currentRfq.quotation_deadline))&&!p.late_entry_reason?.trim())return fail('Enter the authorized late entry reason.');for(const line of p.items){const source=currentRfq.items.find(i=>Number(i.id)===line.rfq_item_id);const numeric=(value,places)=>new RegExp('^\\d+(?:\\.\\d{1,'+places+'})?$').test(String(value));if(!source||!numeric(line.offered_quantity,3)||!numeric(line.unit_purchase_price,4)||!numeric(line.discount,4)||!numeric(line.tax,4))return fail('Enter non-negative quantities (up to 3 decimals) and prices, discounts and taxes (up to 4 decimals).');const q=Number(line.offered_quantity),price=Number(line.unit_purchase_price),discount=Number(line.discount),tax=Number(line.tax);if(q>Number(source.quantity)||discount>Number((q*price).toFixed(4)))return fail('Offered quantity cannot exceed the RFQ quantity and discount cannot exceed the line subtotal.');if((q===0)!==(line.availability==='unavailable')||(q===0&&(price||discount||tax)))return fail('Unavailable items must have zero quantity, price, discount and tax.');}if(!document.getElementById('quotationForm').reportValidity())return false;return true;}
document.getElementById('quotationForm').addEventListener('submit',e=>{e.preventDefault();if(busy||entryLoading)return;const payload={rfq_id:$('#quoteRfq').val(),supplier_id:$('#quoteSupplier').val(),items:[]};document.querySelectorAll('#quotationForm [id^=quote_]').forEach(el=>payload[el.id.slice(6)]=el.value);$('#quotationItems tr').each(function(){const line={rfq_item_id:Number(this.dataset.rfqItem)};$(this).find('[data-field]').each(function(){line[this.dataset.field]=this.value;});payload.items.push(line);});if(!payload.rfq_id||!payload.supplier_id||!payload.items.length){notify('Choose an issued RFQ, invited supplier and quote every line.');return;}if(!validateEntry(payload))return;const id=$('#quotationId').val();setBusy(true);ajax(id?base+'/'+id:base,id?'PUT':'POST',payload).done(r=>{open('quoteEditModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function edit(id){ajax(base+'/'+id,'GET').done(r=>{const q=r.data;if(q.status!=='draft'){notify('Only drafts can be edited.');return;}reset();loading=true;$('#quotationId').val(id);Object.entries(q).forEach(([field,value])=>{const el=document.getElementById('quote_'+field);if(el)$(el).val(['quotation_date','received_date','valid_until'].includes(field)?day(value):value);});$('#quote_currency_code').trigger('change');$('#quoteRfq').append(new Option(q.rfq.rfq_no,q.rfq_id,true,true)).prop('disabled',true).trigger('change');loading=false;$('#quoteEditTitle').text('Edit '+q.quotation_no);loadRfq(q.rfq_id,q);open('quoteEditModal',true);});}
function view(id){ajax(base+'/'+id,'GET').done(r=>{const q=r.data;$('#quoteViewTitle').text(q.quotation_no);$('#quoteViewInfo').html([['RFQ',q.rfq.rfq_no],['Supplier',q.supplier_name],['Supplier Reference',q.supplier_reference],['Quotation Date',day(q.quotation_date)],['Received Date',day(q.received_date)],['Valid Until',day(q.valid_until)],['Currency',q.currency_code],['Subtotal',q.subtotal],['Discount',q.discount],['Tax',q.tax],['Total',q.total],['Status',label(q.status)],['Delivery Terms',q.delivery_terms],['Lead Days',q.lead_time_days],['Payment Terms',q.payment_terms_days+' days'],['Remarks',q.remarks],['Late Entry Reason',q.late_entry_reason],['Submitted By',q.submitter?.username],['Submitted At',date(q.submitted_at)],['Evaluation',q.evaluation_remarks],['Evaluator',q.evaluator?.username],['Evaluated At',date(q.evaluated_at)],['Award Justification',q.award_justification],['Awarded By',q.awarder?.username],['Awarded At',date(q.awarded_at)],['Rejection Reason',q.rejection_reason],['Cancellation Reason',q.cancellation_reason]].map(([n,v])=>info(n,v)).join(''));$('#quoteViewLines').empty();q.items.forEach(l=>{const tr=$('<tr>');[l.item_code+' — '+l.item_name+' / '+l.unit,l.offered_quantity,l.unit_purchase_price,l.discount,l.tax,l.line_total,label(l.availability),l.lead_time_days,l.shelf_life_commitment,l.remarks].forEach(v=>$('<td>').text(v??'—').appendTo(tr));$('#quoteViewLines').append(tr);});$('#quoteViewHistory').empty();r.audit.forEach(a=>$('<p>').text(date(a.created_at)+' | '+label(a.action)+' | User '+a.user_id+' | '+(a.after_data?.reason||'')).appendTo('#quoteViewHistory'));open('quoteViewModal',true);});}
function beginAction(id,action,rfq=false){actionState={id,action,rfq};$('#quoteActionTitle').text(label(action)+(rfq?' RFQ':' Quotation'));$('#quoteActionContext').text(action==='award'?'Select one winning supplier for the entire closed RFQ. Validity, full quantity coverage, availability and the single-award rule are checked again on the server.':action==='reopen'?'Reopen only premature collection closure. Original issue/close history is preserved. No items or invitations change.':action==='no-award'?'Record an unsuccessful sourcing outcome. Unawarded quotations are preserved as cancelled and RFQ reservations are released.':action==='reverse'?'Reverse the active award only when no Purchase Order depends on it. The original award remains in the audit history.':'This action preserves the supplier offer and records your identity and time.');$('#quoteActionReason').val('');open('quoteActionModal',true);}
document.getElementById('quoteActionForm').addEventListener('submit',async e=>{e.preventDefault();if(busy||!actionState)return;const reason=$('#quoteActionReason').val().trim();if(actionState.action!=='submit'&&!reason){notify('A reason or justification is required.');return;}setBusy(true);const result=await Swal.fire({title:'Confirm '+label(actionState.action)+'?',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!result.isConfirmed){setBusy(false);return;}const s=actionState;ajax(base+(s.rfq?'/rfqs/':'/')+s.id+'/'+s.action,'POST',{reason}).done(r=>{open('quoteActionModal',false);table.ajax.reload(null,false);if($('#compareRfq').val())compare($('#compareRfq').val());notify(r.message,true);}).always(()=>setBusy(false));});
function comparisonCell(q,line){if(!line)return 'Not offered';return `<div class="space-y-1"><p><strong>Unit:</strong> ${escape(line.unit_purchase_price)} ${escape(q.currency_code)}</p><p>Qty: ${escape(line.offered_quantity)} | Discount: ${escape(line.discount)} | Tax: ${escape(line.tax)}</p><p>Net evaluated line cost: ${escape(line.line_total)}</p><p>${escape(label(line.availability))} | Lead: ${Number(line.lead_time_days)} days</p><p>Shelf-life: ${escape(line.shelf_life_commitment||'Not stated')}</p><p>${escape(line.remarks||'')}</p></div>`;}
function compare(id){if(!id){$('#quoteComparison,#quoteRfqOutcome,#quoteRfqAudit,#quoteCollectionActions').empty();return;}ajax(base+'/rfqs/'+id,'GET').done(details=>{const rfq=details.data;$('#quoteRfqOutcome').text(rfq.rfq_no+' | '+details.outcome+' | Deadline '+day(rfq.quotation_deadline));$('#quoteCollectionActions').empty();if(canApprove&&rfq.status==='closed'&&!details.has_active_award){$('<button class="quote-secondary">').text('Reopen Collection').on('click',()=>beginAction(id,'reopen',true)).appendTo('#quoteCollectionActions');$('<button class="quote-secondary">').text('Record No Award / Release').on('click',()=>beginAction(id,'no-award',true)).appendTo('#quoteCollectionActions');}$('#quoteRfqAudit').empty();details.audit.forEach(a=>$('<p>').text(date(a.created_at)+' | '+label(a.action)+' | User '+a.user_id+' | '+(a.after_data?.reason||'')).appendTo('#quoteRfqAudit'));});ajax(base+'/rfqs/'+id+'/comparison','GET').done(r=>{const container=$('#quoteComparison').empty();$('#quoteComparisonBasis').text(r.cost_basis);if(!r.quotations.length){container.text('No submitted, evaluated or awarded quotations are available. Drafts and cancelled/rejected offers are excluded.');return;}r.currency_groups.forEach(group=>{const offers=r.quotations.filter(q=>q.currency_code===group.currency_code),box=$('<section class="space-y-3">');$('<h3 class="font-semibold text-[color:var(--theme-primary-ink)]">').text(group.currency_code+' — '+(group.lowest_comparable_total===null?'No complete comparable offer':'Lowest comparable total: '+group.lowest_comparable_total)).appendTo(box);const wrap=$('<div class="overflow-x-auto">'),t=$('<table class="quote-lines w-full">'),head=$('<tr>').append($('<th>').text('Item / Terms'));offers.forEach(q=>$('<th class="quote-compare-cell">').text(q.quotation_no+' | '+q.supplier_name+' | '+label(q.status)).appendTo(head));t.append($('<thead>').append(head));const body=$('<tbody>');r.rfq.items.forEach(item=>{const tr=$('<tr>').append($('<td>').text(item.item_code+' — '+item.item_name+' / '+item.unit+' | RFQ '+item.quantity));offers.forEach(q=>$('<td class="quote-compare-cell">').html(comparisonCell(q,q.items.find(l=>l.rfq_item_id===item.id))).appendTo(tr));body.append(tr);});const terms=$('<tr>').append($('<th>').text('Offer Total and Conditions'));offers.forEach(q=>{const lowest=(group.lowest_quotation_ids||[]).includes(q.id),cell=$('<td class="quote-compare-cell">').toggleClass('quote-comparison-low',lowest);cell.html(`<p><strong>Total: ${escape(q.total)} ${escape(q.currency_code)}</strong>${lowest?' — Lowest comparable offer':''}</p><p>Subtotal ${escape(q.subtotal)} | Discount ${escape(q.discount)} | Tax ${escape(q.tax)}</p><p>Payment: ${Number(q.payment_terms_days)} days | Lead: ${Number(q.lead_time_days)} days</p><p>Valid until: ${escape(day(q.valid_until))}</p><p>Delivery: ${escape(q.delivery_terms||'Not stated')}</p><p>Evaluation: ${escape(q.evaluation_remarks||'Not yet evaluated')}</p>`);if(canApprove){if(q.status==='submitted')$('<button class="quote-secondary mt-3">').text('Evaluate').on('click',()=>beginAction(q.id,'evaluate')).appendTo(cell);if(q.status==='evaluated'&&!r.quotations.some(offer=>offer.status==='awarded'))$('<button class="quote-primary mt-3">').text('Select / Award Supplier').on('click',()=>beginAction(q.id,'award')).appendTo(cell);if(q.status==='awarded')$('<button class="quote-secondary mt-3">').text('Reverse Award').on('click',()=>beginAction(q.id,'reverse')).appendTo(cell);}terms.append(cell);});body.append(terms);t.append(body);wrap.append(t);box.append(wrap);container.append(box);});});}
$('#openComparison').on('click',function(){lastFocus=this;open('quoteCompareModal',true);});$('#compareRfq').on('change',function(){compare(this.value);});
if(!$.fn.DataTable){notify('The quotation directory could not load. Please reload.');return;}const text=$.fn.dataTable.render.text();table=$('#quotationsTable').DataTable({processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'desc']],ajax:{url:base,data:d=>{d.rfq_id=$('#filterQuoteRfq').val();d.supplier_id=$('#filterQuoteSupplier').val();d.status=$('#filterQuoteStatus').val();d.date_from=$('#filterQuoteFrom').val();d.date_to=$('#filterQuoteTo').val();},dataSrc:r=>{document.querySelectorAll('[data-summary]').forEach(e=>e.textContent=Number(r.summary?.[e.dataset.summary]||0).toLocaleString());return r.data;},error},columns:[{data:'quotation_no',render:text},{data:'rfq.rfq_no',render:text},{data:'supplier_name',render:text},{data:'quotation_date',render:day},{data:'valid_until',render:day},{data:'total',render:money},{data:'currency_code',render:text},{data:'status',render:v=>`<span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">${escape(label(v))}</span>`},{data:null,orderable:false,searchable:false,render:q=>{const b=(action,name)=>`<button data-action="${action}" data-id="${Number(q.id)}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]">${name}</button>`;let h=b('view','View');if(q.status==='draft'&&canEdit)h+=b('edit','Edit')+b('submit','Submit');if(q.status==='submitted'&&canApprove)h+=b('evaluate','Evaluate');if(q.status==='evaluated'&&canApprove)h+=b('award','Award');if(['submitted','evaluated'].includes(q.status)&&canApprove)h+=b('reject','Reject');if((q.status==='draft'&&canEdit)||(['submitted','evaluated'].includes(q.status)&&canApprove))h+=b('cancel','Cancel');if(q.status==='awarded'&&canApprove)h+=b('reverse','Reverse');return `<div class="flex gap-2">${h}</div>`;}}],drawCallback:()=>{window.lucide?.createIcons();document.querySelectorAll('#quotationsTable_wrapper .dataTables_scrollBody,#quotationsTable_wrapper .dataTables_scrollHead').forEach(e=>e.scrollLeft=0);}});
$('#quotationsTable').on('click','button[data-action]',function(){if(busy)return;lastFocus=this;const {id,action}=this.dataset;if(action==='view')view(id);else if(action==='edit')edit(id);else beginAction(id,action);});$('#filterQuoteRfq,#filterQuoteSupplier,#filterQuoteStatus,#filterQuoteFrom,#filterQuoteTo').on('change',()=>table.ajax.reload());$('#resetQuotationFilters').on('click',()=>{$('#filterQuoteStatus,#filterQuoteFrom,#filterQuoteTo').val('');$('#filterQuoteRfq,#filterQuoteSupplier').val('').trigger('change');table.search('').ajax.reload();});window.addEventListener('resize',()=>table.columns.adjust());window.lucide?.createIcons();
});
</script>
@endsection
