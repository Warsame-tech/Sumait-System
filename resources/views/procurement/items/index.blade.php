@extends('layouts.app')
@section('title', 'Item Master')
@section('content')
<div class="w-full min-w-0 max-w-none space-y-5 pb-8 procurement-page">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Item Master</h1>
            <p class="mt-1 text-sm text-slate-500">Shared procurement master data</p>
        </div>
        @if($canCreate)<button id="newMaster" class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--theme-secondary)]">
            <i data-lucide="plus" class="inline h-4 w-4"></i> Add Item</button>
        @endif
    </div>
    <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-5">
            <h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]">
                <i data-lucide="package" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                Item Master Directory
            </h2>
        </div>
        <div class="w-full min-w-0 p-3 md:p-5">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                <select id="filterActive" class="rounded-lg border p-2 text-sm">
                    <option value="">All statuses</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
                <select id="filterCategory" class="w-64">
                    <option value="">All categories</option>
                </select>
                <select id="filterType" class="rounded-lg border p-2 text-sm">
                    <option value="">All types</option>
                    <option value="medicine">Medicine</option>
                    <option value="consumable">Consumable</option>
                    <option value="laboratory">Laboratory</option>
                    <option value="equipment">Equipment</option>
                    <option value="general">General</option>
                </select>
                <button id="resetMasterFilters" class="rounded-lg border px-3 text-sm">Reset</button>
            </div>
            <div class="overflow-x-auto">
                <table id="masterTable" class="display stripe hover w-full" style="width:100%">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Category</th>
                            <th>Unit</th>
                            <th>Purchase Cost</th>
                            <th>Selling Price</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<div id="masterModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-3" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="masterTitle">
    <div class="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-xl">
        <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
            <div class="flex items-center gap-3">
                <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10">
                    <i data-lucide="package" class="h-5 w-5"></i>
                </div>
                <div>
                    <h2 id="masterTitle" class="text-lg font-semibold">
                    </h2>
                    <p class="text-xs text-slate-200">Item information and purchasing settings</p>
                </div>
            </div>
            <button type="button" class="closeMaster" aria-label="Close" class="rounded-lg p-2 transition hover:bg-white/10">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>
        <form id="masterForm" class="flex min-h-0 flex-col">@csrf
            <input type="hidden" id="masterId">
            <div class="grid gap-4 overflow-y-auto p-5 sm:grid-cols-2">
                <label class="block text-sm font-medium text-slate-700">Item Code (blank generates automatically)<div class="mt-1">
                        <input name="item_code" id="master_item_code" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" maxlength="200" >
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Item Name<div class="mt-1">
                        <input name="name" id="master_name" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" maxlength="200" required>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Category<div class="mt-1">
                        <select name="item_category_id" id="master_item_category_id" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Select category</option>
                        </select>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Item Type<div class="mt-1">
                        <select name="item_type" id="master_item_type" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="medicine">Medicine</option>
                            <option value="consumable">Consumable</option>
                            <option value="laboratory">Laboratory</option>
                            <option value="equipment">Equipment</option>
                            <option value="general">General</option>
                        </select>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Base Unit<div class="mt-1">
                        <input name="unit" id="master_unit" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="text" maxlength="200" required>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Purchase Cost<div class="mt-1">
                        <input name="purchase_cost" id="master_purchase_cost" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="number" min="0" step="0.0001" max="9999999999.9999" required>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Selling Price (optional)<div class="mt-1">
                        <input name="selling_price" id="master_selling_price" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" type="number" min="0" step="0.0001" max="9999999999.9999" >
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Description<div class="mt-1">
                        <textarea name="description" id="master_description" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm" rows="2" maxlength="5000"></textarea>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Track Batch<div class="mt-1">
                        <select name="track_batch" id="master_track_batch" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Track Expiry<div class="mt-1">
                        <select name="track_expiry" id="master_track_expiry" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Stock Item<div class="mt-1">
                        <select name="is_stock_item" id="master_is_stock_item" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="1">Yes</option>
                            <option value="0">No</option>
                        </select>
                    </div>
                </label>
                <label class="block text-sm font-medium text-slate-700">Status<div class="mt-1">
                        <select name="is_active" id="master_is_active" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </label>
            </div>
            <div class="flex justify-end gap-3 border-t bg-slate-50 p-4">
                <button type="button" class="closeMaster rounded-lg border px-4 py-2">Close</button>
                <button id="saveMaster" type="submit" class="rounded-lg bg-[var(--theme-secondary)] px-4 py-2 text-white">Save</button>
            </div>
        </form>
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

        #masterTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #masterTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #masterTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #masterTable tbody tr:hover {
            background: #f8fafc;
        }

        #masterTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #masterTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #masterTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #masterTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #masterTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #masterTable_wrapper .dataTables_length,
        #masterTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #masterTable_wrapper .dataTables_length select,
        #masterTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #masterTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #masterTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #masterTable_wrapper .dataTables_info,
        #masterTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #masterTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #masterTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #masterTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #masterModal .select2-container {
            width: 100% !important;
        }

        #masterModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #masterModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #masterModal .select2-container--default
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
            #masterTable_wrapper .dataTables_length,
            #masterTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #masterTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #masterTable_wrapper .dataTables_info,
            #masterTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }

        /* Keep the viewport overlay distinct from global ERP dialog-panel styles. */
        #masterModal, #purchaseApprovalModal {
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
        #masterModal.hidden, #purchaseApprovalModal.hidden { display: none; }
        #masterModal:not(.hidden), #purchaseApprovalModal:not(.hidden) { display: flex; }
        #masterModal > div, #purchaseApprovalModal > div {
            display: flex;
            flex-direction: column;
            width: 100%;
            max-width: 896px;
            max-height: calc(100dvh - 40px);
            overflow: hidden;
            border: 1px solid var(--theme-border);
            border-radius: 16px;
            background: #fff;
        }
        #purchaseApprovalModal > div { max-width: 1152px; }
        #masterModal form, #purchaseApprovalModal form { display: flex; flex: 1 1 auto; min-height: 0; flex-direction: column; overflow: hidden; }
        #masterModal .overflow-y-auto, #purchaseApprovalModal .overflow-y-auto { flex: 1 1 auto; min-height: 0; overflow-y: auto; }
        #masterModal label, #purchaseApprovalModal label { display: block; font-size: 13px; font-weight: 500; color:var(--theme-primary-ink); }
        #masterModal label > input, #masterModal label > select, #masterModal label > textarea { margin-top: 6px; }
        #masterModal input:not([type="hidden"]), #masterModal textarea, #masterModal select,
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
        #masterModal input:disabled { background: #f8fafc; color:var(--theme-primary-ink); }
        #masterModal input:focus, #masterModal textarea:focus, #purchaseApprovalModal input:focus { border-color: var(--theme-secondary); box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent); }
        #masterModal .border, #masterModal .border-t, #masterModal .border-b, #purchaseApprovalModal .border-t { border-color: var(--theme-border); }
        #masterModal form > div:last-child, #purchaseApprovalModal form > div:last-child { flex-shrink: 0; border-color: var(--theme-border); padding: 16px 24px; }
        #masterModal form > div:last-child button, #purchaseApprovalModal form > div:last-child button { border-radius: 8px; padding: 10px 20px; font-size: 13px; font-weight: 600; }
        .procurement-page button.border, #masterModal button.border, #purchaseApprovalModal button.border { border-color: var(--theme-border); }
        #masterModal .select2-container, .procurement-page .select2-container { max-width: 100%; }
        .procurement-page .select2-selection--single { height: 42px; border: 1px solid var(--theme-border); border-radius: 8px; }
        .procurement-page .select2-selection__rendered { line-height: 40px !important; padding-left: 12px !important; font-size: 13px; }
        .procurement-page .select2-selection__arrow { height: 40px !important; }
        #purchaseRequestItems td { vertical-align: top; padding: 12px; }
        #purchaseRequestItems input { width: 100%; }
        #purchaseRequestItems td:nth-child(3), #purchaseRequestItems td:nth-child(4) { min-width: 135px; }
        #purchaseRequestItems td:nth-child(6) { min-width: 170px; }
        #purchaseRequestItems td:first-child { width: 30%; }
        @media (max-width: 767px) {
            #masterModal, #purchaseApprovalModal { padding: 12px; }
            #masterModal > div, #purchaseApprovalModal > div { max-height: calc(100dvh - 24px); }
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

const base=@json(route('procurement.items.index')), canEdit=@json($canEdit), canCreate=@json($canCreate), isCategory=false;

const modal=document.getElementById('masterModal'), form=document.getElementById('masterForm'); let busy=false, table;

const escape=s=>$('<div>').text(s??'').html();

function notify(message,success=false){Swal.fire({icon:success?'success':'error',text:message,confirmButtonColor:'var(--theme-secondary)'});}

function open(show){modal.classList.toggle('hidden',!show);modal.classList.toggle('flex',show);modal.setAttribute('aria-hidden',String(!show));document.body.style.overflow=show?'hidden':'';}

function reset(){form.reset();$('#masterId').val('');$('#masterForm :input').prop('disabled',false);$('#saveMaster').show();$('#master_is_active,#master_is_stock_item').val('1');$('#master_track_batch,#master_track_expiry').val('0');$('#master_purchase_cost').val('0.0000');$('#master_item_category_id').empty().append(new Option('Select category','')).trigger('change');}

document.getElementById('newMaster')?.addEventListener('click',()=>{reset();$('#masterTitle').text('Add Item');open(true);});

document.querySelectorAll('.closeMaster').forEach(b=>b.addEventListener('click',()=>{if(!busy)open(false);}));

modal.addEventListener('click',e=>{if(e.target===modal&&!busy)open(false);});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!busy)open(false);});

function ajax(url,method,data){return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}}).fail(xhr=>{const r=xhr.responseJSON;notify(r?.errors?Object.values(r.errors).flat().join('\n'):r?.message||'Unable to complete the operation.');});}

if(!isCategory&&$.fn.select2){const options={width:'100%',allowClear:true,placeholder:'Select category',ajax:{url:base+'/categories',delay:250,data:p=>({q:p.term,page:p.page||1}),processResults:r=>r}};$('#master_item_category_id').select2({...options,dropdownParent:$('#masterModal')});$('#filterCategory').select2({...options,placeholder:'All categories'});}

form.addEventListener('submit',e=>{e.preventDefault();if(busy)return;busy=true;$('#saveMaster').prop('disabled',true);const id=$('#masterId').val();ajax(id?base+'/'+id:base,id?'PUT':'POST',$(form).serialize()).done(r=>{open(false);table?.ajax.reload(null,false);notify(r.message,true);}).always(()=>{busy=false;$('#saveMaster').prop('disabled',false);});});

if(!$.fn.DataTable){notify('The directory could not load. Please reload the page.');return;}

const text=$.fn.dataTable.render.text(); const columns=[{data:'item_code',render:text},{data:'name',render:text},{data:'item_type',render:text},{data:'category.name',defaultContent:'—',render:text},{data:'unit',render:text},{data:'purchase_cost',render:text},{data:'selling_price',defaultContent:'—',render:text}];

columns.push({data:'is_active',render:v=>v?'Active':'Inactive'});

columns.push({data:null,orderable:false,searchable:false,render:r=>`<div class="flex gap-2 whitespace-nowrap"><button class="rounded border px-3 py-1" data-action="view" data-id="${Number(r.id)}">View</button>${canEdit?`<button class="rounded border px-3 py-1" data-action="edit" data-id="${Number(r.id)}">Edit</button><button class="rounded border px-3 py-1" data-action="status" data-id="${Number(r.id)}">${r.is_active?'Deactivate':'Activate'}</button>`:''}</div>`});

table=$('#masterTable').DataTable({processing:true,serverSide:true,autoWidth:false,scrollX:true,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:350,ajax:{url:base,data:d=>{d.is_active=$('#filterActive').val();d.item_type=$('#filterType').val();d.item_category_id=$('#filterCategory').val();},error:()=>notify('Unable to load the directory.')},columns});

$('#filterActive,#filterType,#filterCategory').on('change',()=>table.ajax.reload());$('#resetMasterFilters').on('click',()=>{$('#filterActive,#filterType,#filterCategory').val('').trigger('change');});

$('#masterTable').on('click','button[data-action]',async function(){const id=this.dataset.id,action=this.dataset.action;if(action==='status'){const answer=await Swal.fire({title:'Change status?',text:'Historical records will be preserved.',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});if(answer.isConfirmed)ajax(base+'/'+id+'/status','PATCH',{}).done(r=>{table.ajax.reload(null,false);notify(r.message,true);});return;}

ajax(base+'/'+id,'GET').done(r=>{reset();const data=r.data;$('#masterId').val(id);Object.entries(data).forEach(([key,value])=>{$('#master_'+key).val(typeof value==='boolean'?String(Number(value)):value);});if(data.category)$('#master_item_category_id').append(new Option(data.category.name,data.category.id,true,true)).trigger('change');const view=action==='view';$('#masterTitle').text((view?'View ':'Edit ')+'Item');$('#masterForm :input').not('.closeMaster,[name="_token"]').prop('disabled',view);$('#saveMaster').toggle(!view);open(true);});});

});

</script>

@endsection

