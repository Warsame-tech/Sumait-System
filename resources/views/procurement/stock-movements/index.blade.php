@extends('layouts.app')
@section('title', 'Stock Movement')
@section('content')
<div class="min-w-0 space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3"><div><h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">Stock Movement</h1><p class="mt-1 text-sm text-slate-500">Each row shows one item's stock in the named store.</p></div><button id="refreshStock" type="button" class="sm-secondary">Refresh Stock</button></div>
    <section id="pendingTransfers" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-4"><h2 class="font-semibold text-[color:var(--theme-primary-ink)]">Transfers Awaiting Completion</h2><p class="mt-1 text-xs text-slate-600">Approval keeps stock in the source store. Dispatch moves it into transit; receipt adds it to the destination store.</p><div id="pendingTransferRows" class="mt-3 space-y-3"></div></section>
    <section class="min-w-0 rounded-2xl border border-slate-200 bg-white shadow-sm">
        <h2 class="border-b border-slate-100 p-5 font-bold text-[color:var(--theme-primary-ink)]">Stock Movement Directory</h2>
        <div class="p-4 md:p-5">
            <form id="stockFilters" class="mb-4 grid items-end gap-4 sm:grid-cols-2 xl:grid-cols-3">
                <label class="sm-label">Store<select id="stockStore"><option value="">All permitted stores</option>@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->store_code }} — {{ $store->name }}</option>@endforeach</select></label>
                <label class="sm-label">Item Category<select id="stockCategory"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}">{{ $category->name }}</option>@endforeach</select></label>
                <label class="sm-label">Item Search<input id="stockItemSearch" class="sm-input" maxlength="100" placeholder="Item code or name"></label>
                <label class="sm-label">Date From<input id="stockFrom" type="date" class="sm-input"></label>
                <label class="sm-label">Date To<input id="stockTo" type="date" class="sm-input"></label>
                <div class="flex gap-2"><button class="sm-primary" type="submit">Apply Filters</button><button class="sm-secondary" id="resetStockFilters" type="button">Reset Filters</button></div>
            </form>
            <p id="activityCaption" class="mb-5 rounded-lg bg-slate-50 px-4 py-3 text-xs text-slate-500">Quantity In / Out: all recorded activity. Current Balance and Stock Value include all posted movements.</p>
            <table id="stockDirectory" class="display stripe hover w-full"><thead><tr>@foreach(['Item','Category','Unit','Location / Store','Qty In','Qty Out','Balance','Action'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table>
        </div>
    </section>
</div>
<div id="stockCardModal" class="sm-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="stockCardTitle">
    <div class="sm-panel">
        <header class="sm-header"><h2 id="stockCardTitle">Stock Card</h2><button type="button" data-close-card aria-label="Close Stock Card">×</button></header>
        <div class="sm-body p-4 md:p-6" tabindex="0">
            <p id="cardLocationBanner" class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 font-semibold text-[color:var(--theme-primary-ink)]"></p>
            <table id="stockCardTransactions" class="display stripe hover w-full"><thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Store</th><th>Qty In</th><th>Qty Out</th><th>Balance</th></tr></thead><tbody></tbody></table>
            <details class="mt-5 rounded-xl border border-slate-200 p-4"><summary class="cursor-pointer font-semibold text-[color:var(--theme-primary-ink)]">Item Locations, Batches &amp; Valuation</summary><div class="mt-4">
            <dl id="cardSummary" class="grid gap-4 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-4"></dl>
            <section class="my-5 rounded-xl border border-slate-200 p-4"><h3 class="font-semibold text-[color:var(--theme-primary-ink)]">Where This Item Is</h3><p class="mt-1 text-xs text-slate-500">Stock in each permitted store. Pending incoming quantities are not included in current stock.</p><div class="mt-3 overflow-x-auto"><table class="sm-detail-table"><thead><tr><th>Store</th><th>Current Stock</th><th>Incoming — Awaiting Dispatch</th><th>Incoming — In Transit</th></tr></thead><tbody id="cardLocations"></tbody></table></div></section>
            <details class="my-5 rounded-xl border border-slate-200 p-4"><summary class="cursor-pointer text-sm font-semibold text-[color:var(--theme-primary-ink)]">Batch &amp; Expiry Balances</summary><div class="mt-4 overflow-x-auto"><table class="sm-detail-table"><thead><tr><th>Batch</th><th>Expiry</th><th>Current Quantity</th><th>Current Value</th></tr></thead><tbody id="cardBatches"></tbody></table></div></details>
            <div class="mb-4"><h3 class="font-bold text-[color:var(--theme-primary-ink)]">Transaction History</h3><p id="cardPeriod" class="mt-1 text-xs text-slate-500"></p><p class="mt-1 text-xs text-slate-500">Running balances include earlier transactions, including rows outside the date range or search.</p></div>
            </div></details>
        </div>
        <footer class="sm-footer"><button type="button" data-close-card class="sm-secondary">Close</button><button type="button" id="printStockCard" class="sm-primary">Print / Save PDF</button></footer>
    </div>
</div>
<template id="stockCardPrintTemplate">
    <article class="sm-print-paper">
        <div class="sm-letterhead"><img data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" width="200" height="83" alt="Dr. Sumait Hospital"><div><strong>DR. SUMAIT HOSPITAL</strong><strong>ISBITAALKA DR. SUMAIT</strong></div></div>
        <h1>STOCK CARD</h1><div class="sm-print-summary"></div><p class="sm-print-period"></p>
        <table class="sm-print-table"><thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Store</th><th>Qty In</th><th>Qty Out</th><th>Balance</th></tr></thead><tbody></tbody></table>
        <p class="sm-print-footer"></p>
    </article>
</template>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>
.sm-label{display:flex;flex-direction:column;gap:7px;min-width:0;font-size:12px;font-weight:500;color:var(--theme-primary-ink)}.sm-input{min-width:0;border:1px solid var(--theme-border);border-radius:8px;background:white;padding:10px 12px;min-height:42px;color:var(--theme-primary-ink);font-size:13px}.sm-input:focus{outline:2px solid #13833B33;border-color:var(--theme-secondary)}.sm-primary,.sm-secondary{padding:10px 18px;border-radius:8px;font-size:13px;font-weight:600;cursor:pointer}.sm-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.sm-secondary{background:white;color:var(--theme-primary-ink);border:1px solid var(--theme-border)}.sm-overlay{position:fixed;inset:0;height:100dvh;z-index:100;background:#0f172a99;padding:20px;display:flex;align-items:center;justify-content:center;overflow-y:auto}.sm-overlay.hidden{display:none}.sm-panel{display:flex;flex-direction:column;width:100%;max-width:1440px;max-height:calc(100dvh - 40px);min-height:0;overflow:hidden;background:white;border-radius:16px;box-shadow:0 20px 60px #0003}.sm-header{display:flex;align-items:center;justify-content:space-between;gap:16px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0;font-weight:600}.sm-header button{font-size:26px;line-height:1}.sm-body{min-height:0;flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain;-webkit-overflow-scrolling:touch}.sm-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;background:#f8fafc;border-top:1px solid var(--theme-border);padding:16px 24px}.sm-overlay button:disabled{opacity:.5;cursor:wait}.sm-label .select2-container{width:100%!important;max-width:100%}.sm-label .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.sm-label .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.sm-label .select2-selection__arrow{height:40px!important}.sm-detail-table{width:100%;border-collapse:collapse;font-size:12px}.sm-detail-table th,.sm-detail-table td{border-bottom:1px solid var(--theme-border);padding:10px;text-align:left;white-space:nowrap}.sm-detail-table th{color:var(--theme-primary-ink);background:#f8fafc}.sm-details{margin-top:6px;min-width:170px;font-size:12px}.sm-details summary{color:var(--theme-secondary-ink);cursor:pointer;font-weight:600}.sm-details dl{padding:8px 0;display:grid;grid-template-columns:auto 1fr;gap:6px 12px;white-space:normal}.sm-details dt{color:var(--theme-primary-ink)}.sm-details dd{overflow-wrap:anywhere}.sm-negative{color:var(--theme-accent-ink)}.sm-print-root{display:none}
:is(#stockDirectory,#stockCardTransactions){width:100%!important;border-collapse:collapse}:is(#stockDirectory,#stockCardTransactions) thead th{background:#f8fafc;color:var(--theme-primary-ink);font-weight:700;font-size:12px;padding:14px 12px;border-bottom:1px solid var(--theme-border);white-space:nowrap}:is(#stockDirectory,#stockCardTransactions) tbody td{padding:13px 12px;font-size:13px;color:var(--theme-primary-ink);vertical-align:top;border-bottom:1px solid var(--theme-border)}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper){min-width:0;max-width:100%;overflow:hidden}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_scrollBody{max-width:100%;-webkit-overflow-scrolling:touch}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_filter input{border:1px solid var(--theme-border);border-radius:7px;padding:7px 10px;margin-left:8px}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_length select{border:1px solid var(--theme-border);border-radius:7px;padding:5px 9px}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_length,:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_filter{margin-bottom:16px;font-size:13px}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_info,:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_paginate{padding-top:16px;font-size:13px}
.sm-print-paper{font-family:Arial,sans-serif;color:var(--theme-primary-ink);font-size:10px}.sm-letterhead{display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:3px solid var(--theme-primary);padding-bottom:12px}.sm-letterhead img{object-fit:contain}.sm-letterhead strong{display:block;text-align:right;font-size:17px;margin:5px 0}.sm-print-paper h1{text-align:center;font-size:21px;margin:18px 0;letter-spacing:1px}.sm-print-summary{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin:15px 0}.sm-print-period{margin:14px 0;color:var(--theme-primary-ink)}.sm-print-table{width:100%;border-collapse:collapse;table-layout:auto}.sm-print-table th,.sm-print-table td{border:1px solid var(--theme-border);padding:7px 6px;text-align:left;overflow-wrap:anywhere}.sm-print-table th{background:color-mix(in srgb, var(--theme-primary) 10%, white)}.sm-print-table tr{break-inside:avoid}.sm-print-table thead{display:table-header-group}.sm-print-footer{margin-top:16px;color:var(--theme-primary-ink)}
@media(max-width:767px){.sm-overlay{padding:10px}.sm-panel{max-height:calc(100dvh - 20px)}.sm-header,.sm-footer{padding:14px 16px}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_filter{text-align:left;float:none}:is(#stockDirectory_wrapper,#stockCardTransactions_wrapper) .dataTables_filter input{max-width:190px}.sm-footer{flex-wrap:wrap}}
@page{size:A4 portrait;margin:12mm}@media print{body>*{display:none!important}body>.sm-print-root{display:block!important}body{background:white!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.sm-print-paper{padding:0}a{color:inherit}}
@media screen{#stockDirectory,#stockCardTransactions{font-family:Arial,Helvetica,sans-serif;line-height:1.5}#stockDirectory thead th,#stockCardTransactions thead th{font-size:14px}#stockDirectory tbody td,#stockCardTransactions tbody td{font-size:15px}#stockDirectory tbody td small,#stockCardTransactions tbody td small{font-size:13px!important;color:#475569}#stockDirectory_wrapper .dataTables_length,#stockDirectory_wrapper .dataTables_filter,#stockDirectory_wrapper .dataTables_info,#stockDirectory_wrapper .dataTables_paginate{font-size:14px}}
</style>
@endsection
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
    'use strict';
    const base=@json(route('procurement.stock-movements.index'));
    const transfersUrl=@json(route('procurement.store-transfers.index')),canViewTransfers=@json($canViewTransfers);
    const esc=v=>String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const qty=v=>Number(v||0).toLocaleString('en-US',{minimumFractionDigits:3,maximumFractionDigits:3});
    const money=v=>Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    const cost=v=>Number(v||0).toFixed(4),day=v=>String(v||'').slice(0,10)||'—';
    const modal=document.getElementById('stockCardModal');
    let selected=null,cardFilters={},cardTable=null,lastFocus=null,requestVersion=0,printing=false;
    function failure(xhr){const r=xhr.responseJSON;Swal.fire({icon:'error',title:'Stock Movement',text:r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||xhr.message||'Unable to load the stock report.',confirmButtonColor:'var(--theme-secondary)'});}
    async function get(url,params={}){const response=await fetch(url+'?'+new URLSearchParams(params),{headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});const json=await response.json();if(!response.ok)throw Error(json.errors?Object.values(json.errors).flat().join('\n'):json.message||'Unable to load report.');return json;}
    $('#stockStore,#stockCategory').select2({width:'100%',allowClear:true,placeholder:'All'});
    function filters(){return {store_id:$('#stockStore').val(),item_category_id:$('#stockCategory').val(),item_search:$('#stockItemSearch').val(),date_from:$('#stockFrom').val(),date_to:$('#stockTo').val()};}
    function caption(){const f=filters();$('#activityCaption').text('Quantity In / Out: '+(f.date_from||f.date_to?(f.date_from||'beginning')+' to '+(f.date_to||'present'):'all recorded activity')+'. Current Balance and Stock Value include all posted movements.');}
    const common={processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:350};
    function pending(rows){$('#pendingTransfers').toggleClass('hidden',!rows.length);$('#pendingTransferRows').html(rows.map(t=>`<div class="flex flex-wrap justify-between gap-2 border-t border-amber-200 pt-3 text-sm"><div><strong>${esc(t.transfer_no)}</strong> · ${qty(t.quantity)} ${esc(t.unit)} ${esc(t.item_name)}<br><strong>${esc(t.source_store_name)} → ${esc(t.destination_store_name)}</strong><br><span class="text-xs text-slate-600">${t.status==='approved'?'Awaiting Dispatch — stock is still in '+esc(t.source_store_name):'In Transit — awaiting receipt in '+esc(t.destination_store_name)}</span></div>${canViewTransfers?`<a class="sm-secondary self-start" href="${esc(transfersUrl)}?transfer=${encodeURIComponent(t.transfer_no)}">Open Transfer</a>`:''}</div>`).join(''));}
    const table=$('#stockDirectory').DataTable({...common,order:[[0,'asc']],ajax:{url:base,data:d=>Object.assign(d,filters()),dataSrc:json=>{pending(json.pending_transfers||[]);return json.data;},error:failure},columns:[
        {data:null,render:r=>`<strong class="text-[color:var(--theme-primary-ink)]">${esc(r.item_code)}</strong><br>${esc(r.item_name)}`},
        {data:'category_name',render:esc},{data:'unit',render:esc},{data:'store_name',render:(v,t,r)=>`<strong class="inline-block rounded-md bg-slate-100 px-2 py-1 text-[color:var(--theme-primary-ink)]">${esc(v)}</strong><br><span class="text-xs text-slate-500">${esc(r.store_code)}</span>`},
        {data:'quantity_in',render:qty},{data:'quantity_out',render:qty},{data:'current_balance',render:v=>`<strong>${qty(v)}</strong>`},
        {data:null,orderable:false,searchable:false,render:r=>`<button type="button" class="sm-secondary" data-card-store="${Number(r.store_id)}" data-card-item="${Number(r.item_id)}" data-card-currency="${esc(r.currency_code)}">View</button>`}
    ]});
    $('#stockFilters').on('submit',e=>{e.preventDefault();caption();table.ajax.reload()});
    $('#resetStockFilters').on('click',()=>{$('#stockFilters')[0].reset();$('#stockStore,#stockCategory').val('').trigger('change.select2');caption();table.search('').ajax.reload()});
    function summary(data){return [['Item Code',data.item.item_code],['Item Name',data.item.name],['Store',data.store.store_code+' — '+data.store.name],['Unit',data.item.unit],['Current Stock Balance',qty(data.current_balance)],['Current Stock Value',data.currency_code+' '+money(data.stock_value)],['Opening Balance'+(data.date_from?' before '+data.date_from:''),qty(data.opening_balance)],['Closing Balance'+(data.date_to?' at '+data.date_to:' to date'),qty(data.period_closing_balance)]];}
    function locations(data){$('#cardLocationBanner').text('Store: '+data.store.name+' · Current stock: '+qty(data.current_balance)+' '+data.item.unit);$('#cardLocations').html((data.locations||[]).map(s=>`<tr${Number(s.store_id)===Number(data.store.id)?' class="bg-slate-50"':''}><td><strong>${esc(s.store_name)}</strong><br><span class="text-xs text-slate-500">${esc(s.store_code)}</span></td><td><strong>${qty(s.current_balance)}</strong> ${esc(data.item.unit)}</td><td>${qty(s.awaiting_dispatch_in)}</td><td>${qty(s.in_transit_in)}</td></tr>`).join(''));}
    let lastRefresh=0;
    function refreshStock(){if(Date.now()-lastRefresh<750||printing)return;lastRefresh=Date.now();table.ajax.reload(null,false);if(selected&&!modal.classList.contains('hidden')){const context=selected;get(base+'/cards/'+context.store+'/'+context.item,cardFilters).then(json=>{if(selected===context&&!modal.classList.contains('hidden')){locations(json.data);$('#cardSummary').html(summary(json.data).map(([k,v])=>`<div><dt class="text-xs text-slate-500">${esc(k)}</dt><dd class="mt-1 text-sm font-semibold text-[color:var(--theme-primary-ink)]">${esc(v)}</dd></div>`).join(''));cardTable?.ajax.reload(null,false);}}).catch(failure);}}
    $('#refreshStock').on('click',refreshStock);window.addEventListener('focus',refreshStock);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refreshStock();});
    function detail(row){return '<details class="sm-details"><summary>View Details</summary><dl>'+[['Batch',row.batch_no||'—'],['Expiry',day(row.expiry_date)],['Unit Acquisition Cost',row.currency_code+' '+cost(row.unit_acquisition_cost)],['Transaction Value',row.currency_code+' '+money(row.total_value)],['Posted By',row.posted_by_name||'—'],['Posted At',row.posted_at],['Accounting Journal',row.journal_number||'No monetary journal'],['Source',row.source_type+' #'+row.source_id+' / line #'+row.source_line_id],['Reversal Of',row.reversal_of_id||'—']].map(([k,v])=>`<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')+'</dl></details>';}
    function close(){requestVersion++;modal.classList.add('hidden');modal.setAttribute('aria-hidden','true');document.body.style.overflow='';lastFocus?.focus({preventScroll:true});}
    $('[data-close-card]').on('click',close);
    document.addEventListener('keydown',e=>{if(modal.classList.contains('hidden'))return;if(e.key==='Escape'){close();return}if(e.key==='Tab'){const focus=[...modal.querySelectorAll('button,input,select,summary,[tabindex="0"]')].filter(el=>!el.disabled&&el.offsetParent!==null),first=focus[0],last=focus[focus.length-1];if(e.shiftKey&&document.activeElement===first){e.preventDefault();last?.focus()}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first?.focus()}}});
    $('#stockDirectory').on('click','[data-card-store]',async function(){
        const version=++requestVersion;lastFocus=this;
        const source={store:this.dataset.cardStore,item:this.dataset.cardItem,currency_code:this.dataset.cardCurrency};
        const f=filters(),period={date_from:f.date_from,date_to:f.date_to,currency_code:source.currency_code};
        try{
            $(this).prop('disabled',true);
            const json=await get(base+'/cards/'+source.store+'/'+source.item,period);
            if(version!==requestVersion)return;
            selected=source;cardFilters=period;
            const d=json.data;
            locations(d);
            $('#stockCardTitle').text('Stock Card — '+d.item.name+' | '+d.store.name);
            $('#cardSummary').html(summary(d).map(([k,v])=>`<div><dt class="text-xs text-slate-500">${esc(k)}</dt><dd class="mt-1 text-sm font-semibold text-[color:var(--theme-primary-ink)]">${esc(v)}</dd></div>`).join(''));
            $('#cardPeriod').text('Movement activity: '+(d.date_from||'beginning')+' to '+(d.date_to||'present')+'. Current balances include all posted movements.');
            $('#cardBatches').html(d.batches.map(b=>`<tr><td>${esc(b.batch_no||'—')}</td><td>${day(b.expiry_date)}</td><td>${qty(b.on_hand_quantity)}</td><td>${esc(d.currency_code)} ${money(b.total_inventory_value)}</td></tr>`).join(''));
            modal.classList.remove('hidden');modal.setAttribute('aria-hidden','false');document.body.style.overflow='hidden';modal.querySelector('button').focus({preventScroll:true});modal.querySelector('.sm-body').scrollTop=0;
            if(cardTable){cardTable.destroy();$('#stockCardTransactions tbody').empty();}
            cardTable=$('#stockCardTransactions').DataTable({...common,pageLength:25,ordering:false,ajax:{url:base+'/cards/'+source.store+'/'+source.item+'/transactions',data:d=>Object.assign(d,cardFilters),error:failure},columns:[
                {data:'movement_date',render:day},{data:'movement_label',render:esc},{data:'reference_no',render:(v,t,r)=>esc(v)+detail(r)},{data:null,render:()=>esc(d.store.name)},{data:'quantity_in',render:qty},{data:'quantity_out',render:qty},{data:'running_balance',render:v=>`<strong>${qty(v)}</strong>`}
            ]});
            cardTable.columns.adjust();
        }catch(e){failure(e)}finally{$(this).prop('disabled',false)}
    });
    window.addEventListener('afterprint',()=>document.querySelector('.sm-print-root')?.remove());
    $('#printStockCard').on('click',async()=>{
        if(!selected||printing)return;printing=true;$('#printStockCard').prop('disabled',true);
        try{
            const json=await get(base+'/cards/'+selected.store+'/'+selected.item+'/print',{...cardFilters,'search[value]':cardTable?.search()||''}),d=json.data;
            document.querySelector('.sm-print-root')?.remove();
            const root=document.createElement('div');root.className='sm-print-root';root.append(document.getElementById('stockCardPrintTemplate').content.cloneNode(true));
            root.querySelector('.sm-print-summary').innerHTML=summary(d).map(([k,v])=>`<div><strong>${esc(k)}:</strong> ${esc(v)}</div>`).join('');
            root.querySelector('.sm-print-period').textContent='Transaction period: '+(d.date_from||'beginning')+' to '+(d.date_to||'present')+(json.search?' · Search: '+json.search:'')+'. Running balances include earlier and filtered-out transactions.';
            root.querySelector('tbody').innerHTML=json.transactions.map(m=>`<tr><td>${day(m.movement_date)}</td><td>${esc(m.movement_label)}</td><td>${esc(m.reference_no)}<small style="display:block;color:var(--theme-primary-ink);font-size:8px;margin-top:4px">${esc(m.batch_no||'—')} · ${day(m.expiry_date)}<br>Cost ${cost(m.unit_acquisition_cost)} · Value ${money(m.total_value)} · ${esc(m.posted_by_name||'—')}</small></td><td>${esc(d.store.name)}</td><td>${qty(m.quantity_in)}</td><td>${qty(m.quantity_out)}</td><td>${qty(m.running_balance)}</td></tr>`).join('');
            root.querySelector('.sm-print-footer').textContent='Currency: '+d.currency_code+' · Printed '+json.printed_at+' (Africa/Mogadishu) · '+json.transactions.length+' transactions · Read-only inventory ledger report.';
            document.body.append(root);
            for(const image of root.querySelectorAll('img')){if(image.decode)await image.decode();if(!image.naturalWidth)throw Error('The hospital logo could not load. Refresh and try again.');}
            window.print();
        }catch(e){document.querySelector('.sm-print-root')?.remove();failure(e)}finally{printing=false;$('#printStockCard').prop('disabled',false)}
    });
});
</script>
@endpush
