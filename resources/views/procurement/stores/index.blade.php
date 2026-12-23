@extends('layouts.app')
@section('title','Store Management')
@section('content')
<div class="w-full min-w-0 max-w-none space-y-5 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-4"><div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Store Management</h1><p class="mt-1 text-sm text-slate-500">Manage hospital storage locations and their inventory accounting assignments.</p></div>@if($canCreate)<button id="addStore" class="store-primary inline-flex items-center gap-2"><i data-lucide="plus" class="h-4 w-4"></i>New Store</button>@endif</div>
    <div class="grid gap-4 sm:grid-cols-3">@foreach(['total'=>'Total Stores','active'=>'Active Stores','inactive'=>'Inactive Stores'] as $key=>$title)<div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs font-medium text-slate-500">{{ $title }}</p><p data-store-summary="{{ $key }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>@endforeach</div>
    <section class="min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm"><div class="border-b border-slate-100 px-5 py-5"><h2 class="flex items-center gap-2 font-bold text-[color:var(--theme-primary-ink)]"><i data-lucide="warehouse" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>Store Directory</h2></div><div class="min-w-0 p-3 md:p-5"><div class="mb-5 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4"><label class="store-label">Store Type<select id="filterStoreType" class="store-input mt-1.5 w-full"><option value="">All types</option>@foreach($types as $key=>$title)<option value="{{ $key }}">{{ $title }}</option>@endforeach</select></label><label class="store-label">Status<select id="filterStoreStatus" class="store-input mt-1.5 w-full"><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select></label><label class="store-label">Department<select id="filterStoreDepartment" class="w-full"><option value="">All departments</option></select></label><div><button id="resetStoreFilters" class="store-secondary">Reset Filters</button></div></div><table id="storesTable" class="display stripe hover w-full" style="width:100%"><thead><tr>@foreach(['Store Code','Store Name','Store Type','Department','Responsible Employee','Inventory GL Account','Default Receiving','Status','Actions'] as $title)<th>{{ $title }}</th>@endforeach</tr></thead><tbody></tbody></table></div></section>
</div>
<div id="storeModal" class="store-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="storeModalTitle"><div class="store-panel"><div class="store-header"><div><h2 id="storeModalTitle" class="text-lg font-semibold">New Store</h2><p class="mt-1 text-xs text-slate-200">Storage location and inventory account assignment</p></div><button type="button" data-close-store="storeModal" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button></div><form id="storeForm" class="store-form"><input id="storeId" type="hidden"><div class="store-body space-y-5 p-5 sm:p-6"><div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3"><label class="store-label">Store Code<input id="storeCode" readonly class="store-input mt-1.5 w-full" placeholder="Generated on save"></label><label class="store-label sm:col-span-2">Store Name *<input id="storeName" required maxlength="180" class="store-input mt-1.5 w-full"></label><label class="store-label">Store Type *<select id="storeType" class="store-input mt-1.5 w-full" required>@foreach($types as $key=>$title)<option value="{{ $key }}">{{ $title }}</option>@endforeach</select></label><label class="store-label">Department<select id="storeDepartment" class="w-full"><option value="">Select department</option></select></label><label class="store-label">Responsible Employee<select id="storeEmployee" class="w-full"><option value="">Select employee</option></select></label><label class="store-label sm:col-span-2 lg:col-span-3">Inventory GL Account *<select id="storeAccount" class="w-full" required><option value="">Select inventory asset account</option></select></label><label class="store-label sm:col-span-2 lg:col-span-3">Physical Location<input id="storeLocation" maxlength="255" class="store-input mt-1.5 w-full"></label><label class="store-label sm:col-span-2 lg:col-span-3">Description<textarea id="storeDescription" maxlength="5000" rows="3" class="store-input mt-1.5 w-full"></textarea></label></div><div class="flex flex-wrap gap-6 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-[color:var(--theme-primary-ink)]"><label class="inline-flex items-center gap-2"><input id="storeDefault" type="checkbox" class="accent-[var(--theme-secondary)]">Default Receiving Store</label><label class="inline-flex items-center gap-2"><input id="storeActive" type="checkbox" checked class="accent-[var(--theme-secondary)]">Active</label></div><p class="text-xs leading-5 text-slate-500">The default must remain active. Inventory account changes apply to future postings and preserve earlier journal entries.</p><div id="storeErrors" role="alert" class="hidden rounded-lg bg-red-50 p-3 text-sm text-red-700"></div></div><div class="store-footer"><button type="button" data-close-store="storeModal" class="store-secondary">Cancel</button><button id="saveStore" type="submit" class="store-primary">Save Store</button></div></form></div></div>
<div id="storeViewModal" class="store-overlay hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="storeViewTitle"><div class="store-panel"><div class="store-header"><h2 id="storeViewTitle" class="text-lg font-semibold">Store Details</h2><button type="button" data-close-store="storeViewModal" aria-label="Close"><i data-lucide="x" class="h-5 w-5"></i></button></div><div class="store-body p-5 sm:p-6"><dl id="storeViewInfo" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"></dl></div><div class="store-footer"><button data-close-store="storeViewModal" class="store-secondary">Close</button></div></div></div>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>



        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #storesTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #storesTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #storesTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #storesTable tbody tr:hover {
            background: #f8fafc;
        }

        #storesTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #storesTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #storesTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #storesTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #storesTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #storesTable_wrapper .dataTables_length,
        #storesTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #storesTable_wrapper .dataTables_length select,
        #storesTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #storesTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #storesTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #storesTable_wrapper .dataTables_info,
        #storesTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #storesTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #storesTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #storesTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #storeModal .select2-container {
            width: 100% !important;
        }

        #storeModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #storeModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #storeModal .select2-container--default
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
            #storesTable_wrapper .dataTables_length,
            #storesTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #storesTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #storesTable_wrapper .dataTables_info,
            #storesTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    


.store-label{display:block;min-width:0;font-size:13px;font-weight:500;color:var(--theme-primary-ink)}.store-input{display:block;min-height:42px;border:1px solid var(--theme-border);border-radius:8px;padding:10px 12px;background:#fff;font-size:13px;color:var(--theme-primary-ink);outline:none}.store-input:focus{border-color:var(--theme-secondary);box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent)}.store-overlay{position:fixed;inset:0;z-index:100;width:100%;height:100dvh;padding:20px;background:#0f172a99;align-items:center;justify-content:center}.store-overlay.hidden{display:none}.store-overlay:not(.hidden){display:flex}.store-panel{display:flex;flex-direction:column;width:100%;max-width:1100px;max-height:calc(100dvh - 40px);overflow:hidden;border-radius:16px;background:#fff;box-shadow:0 20px 60px #0003}.store-header{display:flex;align-items:center;justify-content:space-between;gap:12px;background:var(--theme-primary);color:var(--theme-primary-text);padding:16px 24px;flex-shrink:0}.store-body{min-height:0;flex:1 1 auto;overflow-y:auto;overscroll-behavior:contain}.store-form{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}.store-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:12px;border-top:1px solid var(--theme-border);background:#f8fafc;padding:16px 24px}.store-primary,.store-secondary{border-radius:8px;padding:10px 20px;font-size:13px;font-weight:600}.store-primary{background:var(--theme-secondary);color:var(--theme-secondary-text)}.store-secondary{border:1px solid var(--theme-border);color:var(--theme-primary-ink);background:#fff}.store-overlay button:disabled{opacity:.5;cursor:wait}.store-overlay .select2-container,#filterStoreDepartment+.select2-container{width:100%!important;max-width:100%;margin-top:6px}.store-overlay .select2-selection--single,#filterStoreDepartment+.select2-container .select2-selection--single{height:42px;border:1px solid var(--theme-border);border-radius:8px}.store-overlay .select2-selection__rendered,#filterStoreDepartment+.select2-container .select2-selection__rendered{line-height:40px!important;padding-left:12px!important;font-size:13px}.store-overlay .select2-selection__arrow,#filterStoreDepartment+.select2-container .select2-selection__arrow{height:40px!important}.store-overlay .select2-results__options{max-height:220px}.store-overlay .select2-search__field{width:100%!important;min-height:38px;border:1px solid var(--theme-border)!important;border-radius:6px;padding:8px!important}.store-overlay .select2-results__option{white-space:normal;overflow-wrap:anywhere;padding:10px 12px;font-size:13px}.store-overlay .select2-container--open{z-index:105}#storesTable_wrapper{max-width:100%;overflow:hidden}@media(max-width:767px){.store-overlay{padding:12px}.store-panel{max-height:calc(100dvh - 24px)}.store-header,.store-footer{padding:16px}}
</style>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded',function(){
'use strict';const base=@json(route('procurement.stores.index')),csrf=@json(csrf_token()),canCreate=@json($canCreate),canEdit=@json($canEdit);let busy=false,table,current=null,lookupVersion=0,lastFocus=null;
const esc=v=>$('<div>').text(v??'').html(),date=v=>v?new Date(v).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'—';
function notify(text,ok=false){return Swal.fire({icon:ok?'success':'error',text,confirmButtonColor:'var(--theme-secondary)'});}function error(xhr){const message=xhr.responseJSON?.errors?Object.values(xhr.responseJSON.errors).flat().join('\n'):xhr.responseJSON?.message||'The store operation could not be completed.';if(!$('#storeModal').hasClass('hidden'))$('#storeErrors').text(message).removeClass('hidden');else notify(message);}function ajax(url,method='GET',data={}){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(error);}
function setBusy(v){busy=v;$('.store-overlay button').prop('disabled',v);}function open(id,show){const m=document.getElementById(id);m.classList.toggle('hidden',!show);m.setAttribute('aria-hidden',String(!show));document.body.style.overflow=document.querySelector('.store-overlay:not(.hidden)')?'hidden':'';if(show){m.querySelector('button').focus({preventScroll:true});m.querySelector('.store-body').scrollTop=0;}else lastFocus?.focus({preventScroll:true});}
document.querySelectorAll('[data-close-store]').forEach(b=>b.addEventListener('click',()=>{if(!busy)open(b.dataset.closeStore,false);}));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!e.target.closest('.select2-container')&&!busy&&!Swal.isVisible()){const m=[...document.querySelectorAll('.store-overlay:not(.hidden)')].pop();if(m)open(m.id,false);}});
function remote(selector,kind,parent){if($.fn.select2)$(selector).select2({width:'100%',dropdownParent:parent?$(parent):undefined,allowClear:true,placeholder:'Search '+kind,ajax:{url:base+'/lookups/'+kind,delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}});}
remote('#storeDepartment','departments','#storeModal');remote('#storeEmployee','employees','#storeModal');remote('#storeAccount','accounts','#storeModal');remote('#filterStoreDepartment','departments');
function select(selector,id,text){$(selector).empty().append(new Option('Select',''));if(id)$(selector).append(new Option(text,id,true,true));$(selector).trigger('change');}
function defaultAccount(){if(current)return;const request=++lookupVersion,code={central:'110303',pharmacy:'110301',medical_supplies:'110302',general:'110303'}[$('#storeType').val()];ajax(base+'/lookups/accounts','GET',{q:code}).done(r=>{if(request!==lookupVersion)return;const account=r.results.find(a=>a.text.startsWith(code+' '));if(account)select('#storeAccount',account.id,account.text);});}
$('#storeType').on('change',defaultAccount);
$('#addStore').on('click',function(){if(!canCreate||busy)return;lastFocus=this;current=null;lookupVersion++;document.getElementById('storeForm').reset();$('#storeId,#storeCode').val('');$('#storeActive').prop('checked',true);$('#storeErrors').empty().addClass('hidden');['#storeDepartment','#storeEmployee','#storeAccount'].forEach(s=>select(s,null,''));$('#storeModalTitle').text('New Store');open('storeModal',true);defaultAccount();});
function edit(id){ajax(base+'/'+id).done(r=>{current=r.data;lookupVersion++;const s=current;$('#storeId').val(s.id);$('#storeCode').val(s.store_code);$('#storeName').val(s.name);$('#storeType').val(s.store_type);$('#storeLocation').val(s.location);$('#storeDescription').val(s.description);$('#storeDefault').prop('checked',s.is_default_receiving);$('#storeActive').prop('checked',s.is_active);select('#storeDepartment',s.department_id,(s.department?.name||'')+(s.department&&!s.department.is_active?' (inactive)':''));select('#storeEmployee',s.responsible_employee_id,(s.responsible_employee?.employee_no||'')+' — '+(s.responsible_employee_name||'')+(s.responsible_employee?.employment_status!=='active'?' (inactive)':''));select('#storeAccount',s.inventory_account_id,s.inventory_account_display);$('#storeErrors').empty().addClass('hidden');$('#storeModalTitle').text('Edit '+s.store_code);open('storeModal',true);});}
$('#storeForm').on('submit',async function(e){e.preventDefault();if(busy||!this.reportValidity())return;const payload={name:$('#storeName').val(),store_type:$('#storeType').val(),department_id:$('#storeDepartment').val()||null,responsible_employee_id:$('#storeEmployee').val()||null,inventory_account_id:$('#storeAccount').val(),location:$('#storeLocation').val(),description:$('#storeDescription').val(),is_default_receiving:$('#storeDefault').is(':checked')?1:0,is_active:$('#storeActive').is(':checked')?1:0};if(payload.is_default_receiving&&!payload.is_active){notify('The default receiving store must be active.');return;}if(!payload.name.trim()||!payload.inventory_account_id){notify('Enter a store name and select an inventory account.');return;}setBusy(true);if(current&&Number(current.inventory_account_id)!==Number(payload.inventory_account_id)){const confirmation=await Swal.fire({title:'Change inventory account?',text:'Applies to future postings. Earlier journal entries remain unchanged.',input:'textarea',inputLabel:'Reason for changing the assignment',inputAttributes:{maxlength:2000},inputValidator:v=>!v?.trim()?'Enter the reason.':undefined,showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!confirmation.isConfirmed){setBusy(false);return;}payload.mapping_change_reason=confirmation.value;}const id=$('#storeId').val();ajax(id?base+'/'+id:base,id?'PUT':'POST',payload).done(r=>{open('storeModal',false);table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));});
function info(n,v){return `<div><dt class="text-xs text-slate-500">${esc(n)}</dt><dd class="mt-1 whitespace-pre-wrap break-words text-sm font-medium text-[color:var(--theme-primary-ink)]">${esc(v??'—')}</dd></div>`;}
function view(id){ajax(base+'/'+id).done(r=>{const s=r.data;$('#storeViewTitle').text(s.store_code+' — '+s.name);$('#storeViewInfo').html([['Store Code',s.store_code],['Store Name',s.name],['Store Type',s.store_type_label],['Department',s.department?.name],['Responsible Employee',s.responsible_employee_name],['Physical Location',s.location],['Inventory GL Account',s.inventory_account_display],['Default Receiving',s.is_default_receiving?'Yes':'No'],['Status',s.is_active?'Active':'Inactive'],['Description',s.description],['Created',date(s.created_at)],['Updated',date(s.updated_at)],['Created By',s.creator?.username],['Updated By',s.updater?.username]].map(([n,v])=>info(n,v)).join(''));open('storeViewModal',true);});}
async function decide(id,action,active){if(busy||!canEdit)return;const result=await Swal.fire({title:action==='default'?'Set default receiving store?':active?'Activate this store?':'Deactivate this store?',text:action==='default'?'This replaces the current default receiving store.':active?'The store will become available for new receiving operations.':'Historical records will be preserved. Operational dependencies are checked before deactivation.',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(!result.isConfirmed)return;setBusy(true);ajax(base+'/'+id+'/'+action,'PATCH',action==='status'?{is_active:active?1:0}:{}).done(r=>{table.ajax.reload(null,false);notify(r.message,true);}).always(()=>setBusy(false));}
if(!$.fn.DataTable){notify('The Store Directory could not load. Reload this page.');return;}const text=$.fn.dataTable.render.text();table=$('#storesTable').DataTable({processing:true,serverSide:true,scrollX:true,autoWidth:false,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[0,'asc']],ajax:{url:base,data:d=>{d.store_type=$('#filterStoreType').val();d.is_active=$('#filterStoreStatus').val();d.department_id=$('#filterStoreDepartment').val();},dataSrc:r=>{document.querySelectorAll('[data-store-summary]').forEach(e=>e.textContent=Number(r.summary?.[e.dataset.storeSummary]||0));return r.data;},error},columns:[{data:'store_code',render:text},{data:'name',render:text},{data:'store_type_label',render:text},{data:'department.name',defaultContent:'—',render:text},{data:'responsible_employee_name',defaultContent:'—',render:text},{data:'inventory_account_display',render:text},{data:'is_default_receiving',render:v=>v?'<span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Default</span>':'—'},{data:'is_active',render:v=>`<span class="rounded-full ${v?'bg-emerald-50 text-emerald-700':'bg-slate-100 text-slate-600'} px-3 py-1 text-xs font-semibold">${v?'Active':'Inactive'}</span>`},{data:null,orderable:false,searchable:false,render:s=>{const b=(a,n)=>`<button data-store-action="${a}" data-id="${Number(s.id)}" data-active="${s.is_active?'1':'0'}" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]">${n}</button>`;let h=b('view','View');if(canEdit){h+=b('edit','Edit');if(!s.is_default_receiving)h+=b('status',s.is_active?'Deactivate':'Activate');if(s.is_active&&!s.is_default_receiving)h+=b('default','Set Default');}return `<div class="flex gap-2">${h}</div>`;}}],drawCallback:()=>window.lucide?.createIcons()});
$('#storesTable').on('click','[data-store-action]',function(){if(busy)return;lastFocus=this;const id=Number(this.dataset.id),action=this.dataset.storeAction;if(action==='view')view(id);else if(action==='edit')edit(id);else decide(id,action,this.dataset.active!=='1');});$('#filterStoreType,#filterStoreStatus,#filterStoreDepartment').on('change',()=>table.ajax.reload());$('#resetStoreFilters').on('click',()=>{$('#filterStoreType,#filterStoreStatus').val('');$('#filterStoreDepartment').val(null).trigger('change.select2');table.search('').ajax.reload();});
});
</script>
@endsection
