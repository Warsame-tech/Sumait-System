@extends('layouts.app')
@section('title','Inventory Management')
@section('content')
<div class="w-full min-w-0 space-y-5 pb-8"><div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Inventory Management</h1><p class="mt-1 text-sm text-slate-500">Store stock balances, batch traceability and immutable stock movements.</p></div>
<section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="flex flex-wrap gap-2 border-b border-slate-100 px-5 pt-4" role="tablist" aria-label="Inventory views"><button id="balancesTab" role="tab" aria-selected="true" aria-controls="balancesPanel" class="inventory-tab active"><i data-lucide="boxes" class="h-4 w-4"></i>Stock Balances</button><button id="movementsTab" role="tab" aria-selected="false" aria-controls="movementsPanel" class="inventory-tab"><i data-lucide="arrow-left-right" class="h-4 w-4"></i>Stock Movements</button></div>
<div class="min-w-0 p-3 md:p-5"><div class="mb-5 grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-4"><label class="inventory-label">Store<select id="inventoryStore"><option value="">All permitted stores</option></select></label><label class="inventory-label">Item<select id="inventoryItem"><option value="">All items</option></select></label><label id="typeField" class="inventory-label hidden">Movement Type<select id="inventoryType" class="inventory-input w-full"><option value="">All movements</option>@foreach($types as $key=>$title)<option value="{{ $key }}">{{ $title }}</option>@endforeach</select></label><label id="fromField" class="inventory-label hidden">Date From<input id="inventoryFrom" type="date" class="inventory-input w-full"></label><label class="inventory-label"><span id="toLabel">Stock As Of</span><input id="inventoryTo" type="date" class="inventory-input w-full"></label><label class="inventory-label">Source Reference<input id="inventoryReference" maxlength="100" placeholder="GRN or transfer number" class="inventory-input w-full"></label><div class="flex gap-2"><button id="applyInventory" class="inventory-primary">Apply Filters</button><button id="resetInventory" class="inventory-secondary">Reset</button></div></div>
<p id="inventoryHint" class="mb-4 text-xs leading-5 text-slate-500">Balances are calculated from signed movements. Available quantity excludes expired batches; no stock reservations are currently implemented. Unit cost is the batch’s remaining value divided by quantity. Reference filtering selects matching batches and retains their complete balance history.</p>
<div id="balancesPanel" role="tabpanel" aria-labelledby="balancesTab" class="min-w-0"><table id="balancesTable" class="display stripe hover w-full" style="width:100%"><thead><tr>@foreach(['Store','Item Code','Item Name','Unit','Batch Number','Expiry Date','On-hand Quantity','Available Quantity','Unit Inventory Cost','Total Value'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div>
<div id="movementsPanel" role="tabpanel" aria-labelledby="movementsTab" class="hidden min-w-0"><table id="movementsTable" class="display stripe hover w-full" style="width:100%"><thead><tr>@foreach(['Movement Date','Reference Number','Movement Type','Store','Item','Batch','Quantity In','Quantity Out','Unit Cost','Total Value','Posted By','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div>
</div></section></div>
<div id="inventoryModal" class="inventory-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="inventoryModalTitle"><div class="inventory-panel"><div class="inventory-header"><h2 id="inventoryModalTitle" class="text-lg font-semibold">Stock Movement Details</h2><button data-close-inventory aria-label="Close">×</button></div><div class="inventory-body p-5 sm:p-6"><dl id="inventoryDetails" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"></dl><p class="mt-6 rounded-xl bg-slate-50 p-4 text-sm text-slate-500">Posted movements are read-only. Corrections use the controlled reversal on the originating document.</p></div><div class="inventory-footer"><button data-close-inventory class="inventory-secondary">Close</button></div></div></div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>



        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        :is(#balancesTable,#movementsTable) {
            width: 100% !important;
            border-collapse: collapse;
        }

        :is(#balancesTable,#movementsTable) thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        :is(#balancesTable,#movementsTable) tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        :is(#balancesTable,#movementsTable) tbody tr:hover {
            background: #f8fafc;
        }

        :is(#balancesTable,#movementsTable) tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        :is(#balancesTable_wrapper,#movementsTable_wrapper) {
            width: 100%;
            min-width: 0;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_scroll {
            width: 100%;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_scrollBody {
            width: 100%;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_scrollHead {
            width: 100%;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_length,
        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter {
            margin-bottom: 16px;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_length select,
        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_info,
        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #inventoryModal .select2-container {
            width: 100% !important;
        }

        #inventoryModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #inventoryModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #inventoryModal .select2-container--default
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
            :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_length,
            :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_info,
            :is(#balancesTable_wrapper,#movementsTable_wrapper) .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    


.inventory-label{display:block;min-width:0;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}.inventory-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}.inventory-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.inventory-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;background:#0f172a99;align-items:center;justify-content:center}.inventory-overlay.hidden{display:none}.inventory-overlay:not(.hidden){display:flex}.inventory-panel{display:flex;flex-direction:column;width:100%;max-width:1100px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}.inventory-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0}.inventory-body{min-height:0;flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain}.inventory-form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}.inventory-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}.inventory-primary,.inventory-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.inventory-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.inventory-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:#fff}.inventory-overlay button:disabled{opacity:.5;cursor:wait}.inventory-overlay .select2-container,#filterStoreDepartment+.select2-container{width:100%!important;max-width:100%;margin-top:6px}.inventory-overlay .select2-selection--single,#filterStoreDepartment+.select2-container .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.inventory-overlay .select2-selection__rendered,#filterStoreDepartment+.select2-container .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.inventory-overlay .select2-selection__arrow,#filterStoreDepartment+.select2-container .select2-selection__arrow{height:40px!important}.inventory-overlay .select2-results__options{max-height:220px}.inventory-overlay .select2-search__field{width:100%!important;min-height:38px;border:1px solid var(--theme-border)!important;border-radius:6px;padding:8px!important}.inventory-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere;padding:10px 12px;font-size:13px}.inventory-overlay .select2-container--open{z-index:105}:is(#balancesTable_wrapper,#movementsTable_wrapper){max-width:100%;overflow:hidden}@media(max-width:767px){.inventory-overlay{padding:12px}.inventory-panel{max-height:calc(100dvh - 24px)}.inventory-header,.inventory-footer{padding:16px}}

#typeField.hidden,#fromField.hidden{display:none!important}.inventory-tab{display:inline-flex;align-items:center;gap:8px;padding:13px 17px;border-bottom:3px solid transparent;color:var(--theme-primary-ink);font-size:14px;font-weight:600}.inventory-tab.active{border-bottom-color:var(--theme-secondary);color:var(--theme-primary-ink)}.inventory-label .select2-container{width:100%!important;max-width:100%}.inventory-label .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.inventory-label .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.inventory-label .select2-selection__arrow{height:40px!important}.inventory-label .select2-results__option{white-space:normal}.inventory-input{margin-top:6px}.inventory-label{min-width:0}#balancesTable_wrapper,#movementsTable_wrapper{max-width:100%;overflow:hidden}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';const base=@json(route('procurement.inventory.index')),types=@json($types);let active='balances',lastFocus=null;const esc=v=>$('<div>').text(v??'').html(),day=v=>String(v||'').slice(0,10),quantity=v=>Number(v||0).toFixed(3),money=v=>Number(v||0).toFixed(2),cost=v=>Number(v||0).toFixed(4);
function error(xhr){const r=xhr.responseJSON;Swal.fire({icon:'error',text:r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||'Unable to load inventory.',confirmButtonColor:'var(--theme-secondary)'});}
function remote(selector,kind){if($.fn.select2)$(selector).select2({width:'100%',allowClear:true,placeholder:'Search '+kind,ajax:{url:base+'/lookups/'+kind,delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}});}remote('#inventoryStore','stores');remote('#inventoryItem','items');
function filters(d){d.store_id=$('#inventoryStore').val();d.item_id=$('#inventoryItem').val();d.date_to=$('#inventoryTo').val();d.reference=$('#inventoryReference').val();if(active==='movements'){d.date_from=$('#inventoryFrom').val();d.movement_type=$('#inventoryType').val();}}
if(!$.fn.DataTable){Swal.fire({icon:'error',text:'The inventory directory could not load. Reload the page.'});return;}const text=$.fn.dataTable.render.text(),common={processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,drawCallback:()=>window.lucide?.createIcons()};
const balances=$('#balancesTable').DataTable({...common,order:[[1,'asc']],ajax:{url:base+'/balances',data:filters,error},columns:[{data:'store_name',render:text},{data:'item_code',render:text},{data:'item_name',render:text},{data:'unit',render:text},{data:'batch_no',defaultContent:'—',render:text},{data:'expiry_date',render:v=>day(v)||'—'},{data:'on_hand_quantity',render:quantity},{data:'available_quantity',render:quantity},{data:'unit_inventory_cost',render:cost},{data:'total_inventory_value',render:(v,t,r)=>esc(r.currency_code+' '+money(v))}]});
let movements=null;function movementTable(){if(movements)return movements;movements=$('#movementsTable').DataTable({...common,order:[[0,'desc']],ajax:{url:base+'/movements',data:filters,error},columns:[{data:'movement_date',render:day},{data:'reference_no',render:text},{data:'movement_type',render:v=>esc(types[v]||v)},{data:'store.name',render:text},{data:null,render:r=>esc(r.item_code+' — '+r.item_name)},{data:'batch.batch_no',defaultContent:'—',render:text},{data:'quantity',render:v=>Number(v)>0?quantity(v):'—'},{data:'quantity',render:v=>Number(v)<0?quantity(-Number(v)):'—'},{data:'unit_acquisition_cost',render:cost},{data:'total_value',render:(v,t,r)=>esc(r.currency_code+' '+money(v))},{data:'posted_by.username',defaultContent:'—',render:text},{data:null,orderable:false,searchable:false,render:r=>`<button data-movement-id="${Number(r.id)}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]">View</button>`}]});return movements;}
function tab(next){active=next;const balance=next==='balances';$('#balancesPanel').toggleClass('hidden',!balance);$('#movementsPanel').toggleClass('hidden',balance);$('#balancesTab').toggleClass('active',balance).attr('aria-selected',String(balance));$('#movementsTab').toggleClass('active',!balance).attr('aria-selected',String(!balance));$('#typeField,#fromField').toggleClass('hidden',balance);$('#toLabel').text(balance?'Stock As Of':'Date To');$('#inventoryHint').toggle(balance);const t=balance?balances:movementTable();t.columns.adjust();t.ajax.reload(null,false);}
$('#balancesTab').on('click',()=>tab('balances'));$('#movementsTab').on('click',()=>tab('movements'));$('#applyInventory').on('click',()=>{(active==='balances'?balances:movementTable()).ajax.reload();});$('#resetInventory').on('click',()=>{$('#inventoryStore,#inventoryItem').val(null).trigger('change.select2');$('#inventoryType,#inventoryFrom,#inventoryTo,#inventoryReference').val('');(active==='balances'?balances:movementTable()).search('').ajax.reload();});
function info(n,v){return `<div><dt class="text-xs text-slate-500">${esc(n)}</dt><dd class="mt-1 whitespace-pre-wrap break-words text-sm font-medium text-[color:var(--theme-primary-ink)]">${esc(v??'—')}</dd></div>`;}
function close(){document.getElementById('inventoryModal').classList.add('hidden');document.getElementById('inventoryModal').setAttribute('aria-hidden','true');document.body.style.overflow='';lastFocus?.focus({preventScroll:true});}document.querySelectorAll('[data-close-inventory]').forEach(b=>b.addEventListener('click',close));document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
$('#movementsTable').on('click','[data-movement-id]',function(){lastFocus=this;$.ajax({url:base+'/movements/'+this.dataset.movementId,headers:{Accept:'application/json'}}).done(r=>{const m=r.data;$('#inventoryModalTitle').text(m.reference_no+' — '+(types[m.movement_type]||m.movement_type));$('#inventoryDetails').html([['Movement ID',m.id],['Movement Date',day(m.movement_date)],['Movement Type',types[m.movement_type]||m.movement_type],['Source Reference',m.reference_no],['Store',m.store.store_code+' — '+m.store.name],['Item',m.item_code+' — '+m.item_name],['Unit',m.unit],['Signed Quantity',m.quantity],['Unit Acquisition Cost',m.unit_acquisition_cost],['Signed Value',m.currency_code+' '+m.total_value],['Batch Number',m.batch.batch_no||'—'],['Expiry Date',day(m.batch.expiry_date)||'—'],['Source Document',m.source_type+' #'+m.source_id+' / line #'+m.source_line_id],['Accounting Journal',m.journal?.journal_number||'Shared inventory account or zero value — no monetary journal'],['Journal Debit / Credit',m.journal?m.journal.total_debit+' / '+m.journal.total_credit:'—'],['Posted By',m.posted_by?.username||'—'],['Posted At',new Date(m.posted_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'})],['Reversal Of',m.reversal_of_id||'—']].map(([n,v])=>info(n,v)).join(''));const modal=document.getElementById('inventoryModal');modal.classList.remove('hidden');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';modal.querySelector('button').focus({preventScroll:true});}).fail(error);});
});
</script>
@endsection
