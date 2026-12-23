@extends('layouts.app')

@section('title', 'Supplier Management')

@section('content')
    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div><h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Supplier Management</h1><p class="mt-1 text-sm text-slate-500">Manage approved suppliers and vendor information for hospital procurement.</p></div>
            @if($canCreate)
                <button type="button" id="addSupplierButton" class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white shadow-sm transition hover:bg-[var(--theme-secondary)]"><i data-lucide="plus" class="h-4 w-4"></i>Add Supplier</button>
            @endif
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            @foreach(['total'=>'Total Suppliers','active'=>'Active Suppliers','inactive'=>'Inactive Suppliers'] as $key=>$text)
                <div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm"><p class="text-xs font-medium text-slate-500">{{ $text }}</p><p data-summary="{{ $key }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p></div>
            @endforeach
        </div>
        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-5"><h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]"><i data-lucide="truck" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>Supplier Directory</h2></div>
            <div class="w-full min-w-0 p-3 md:p-5">
                <div class="mb-5 flex flex-wrap items-end gap-3">
                    <label class="block text-xs font-medium text-slate-600">Supplier Type<select id="supplierTypeFilter" class="supplier-input mt-1.5 w-56"><option value="">All types</option>@foreach($types as $value=>$text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select></label>
                    <label class="block text-xs font-medium text-slate-600">Status<select id="supplierStatusFilter" class="supplier-input mt-1.5 w-44"><option value="">All statuses</option><option value="1">Active</option><option value="0">Inactive</option></select></label>
                    <button type="button" id="resetSupplierFilters" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-[color:var(--theme-primary-ink)]">Reset Filters</button>
                </div>
                <table id="suppliersTable" class="display stripe hover w-full" style="width:100%" aria-label="Hospital suppliers"><thead><tr>@foreach(['Supplier Code','Supplier Name','Supplier Type','Contact Person','Phone','Email','Payment Terms','Status','Actions'] as $text)<th>{{ $text }}</th>@endforeach</tr></thead><tbody></tbody></table>
            </div>
        </section>
    </div>
    <div id="supplierModal" class="hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="supplierModalTitle">
        <div class="supplier-panel">
            <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
                <div class="flex items-center gap-3"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10"><i data-lucide="truck" class="h-5 w-5"></i></div><div><h2 id="supplierModalTitle" class="text-lg font-semibold">Add Supplier</h2><p class="text-xs text-slate-200">Supplier information and purchasing defaults</p></div></div>
                <button type="button" data-close-supplier aria-label="Close modal" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button>
            </div>
            <form id="supplierForm" class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf
                <input type="hidden" id="supplierId">
                <div class="supplier-modal-body">
                    <div class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6">
                        <div class="sm:col-span-2"><label for="supplierCode" class="mb-1.5 block text-sm font-medium text-slate-700">Supplier Code</label><input id="supplierCode" class="supplier-input w-full" value="Generated on save" disabled></div>
                    <div class="">
                        <label for="supplier_name" class="mb-1.5 block text-sm font-medium text-slate-700">Supplier Name <span class="text-red-500">*</span></label>
                        <input id="supplier_name" name="name" class="supplier-input w-full" required type="text" maxlength="200">
                        <p data-error="name" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_supplier_type" class="mb-1.5 block text-sm font-medium text-slate-700">Supplier Type</label>
                        <select id="supplier_supplier_type" name="supplier_type" class="supplier-input w-full"><option value="">Select supplier type</option>@foreach($types as $value=>$text)<option value="{{ $value }}">{{ $text }}</option>@endforeach</select>
                        <p data-error="supplier_type" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_contact_person" class="mb-1.5 block text-sm font-medium text-slate-700">Contact Person</label>
                        <input id="supplier_contact_person" name="contact_person" class="supplier-input w-full" type="text" maxlength="150">
                        <p data-error="contact_person" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_phone" class="mb-1.5 block text-sm font-medium text-slate-700">Phone <span class="text-red-500">*</span></label>
                        <input id="supplier_phone" name="phone" class="supplier-input w-full" required type="tel" maxlength="40">
                        <p data-error="phone" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_alternate_phone" class="mb-1.5 block text-sm font-medium text-slate-700">Alternate Phone</label>
                        <input id="supplier_alternate_phone" name="alternate_phone" class="supplier-input w-full" type="tel" maxlength="40">
                        <p data-error="alternate_phone" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_email" class="mb-1.5 block text-sm font-medium text-slate-700">Email</label>
                        <input id="supplier_email" name="email" class="supplier-input w-full" type="email" maxlength="190">
                        <p data-error="email" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="supplier_address" class="mb-1.5 block text-sm font-medium text-slate-700">Address</label>
                        <textarea id="supplier_address" name="address" class="supplier-input w-full" rows="2" maxlength="5000"></textarea>
                        <p data-error="address" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_country_id" class="mb-1.5 block text-sm font-medium text-slate-700">Country</label>
                        <select id="supplier_country_id" name="country_id" class="supplier-input w-full" data-lookup="countries"><option value="">Select country</option></select>
                        <p data-error="country_id" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_state_id" class="mb-1.5 block text-sm font-medium text-slate-700">State</label>
                        <select id="supplier_state_id" name="state_id" class="supplier-input w-full" data-lookup="states"><option value="">Select state</option></select>
                        <p data-error="state_id" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_city_id" class="mb-1.5 block text-sm font-medium text-slate-700">City</label>
                        <select id="supplier_city_id" name="city_id" class="supplier-input w-full" data-lookup="cities"><option value="">Select city</option></select>
                        <p data-error="city_id" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_tax_registration_no" class="mb-1.5 block text-sm font-medium text-slate-700">Tax Registration Number</label>
                        <input id="supplier_tax_registration_no" name="tax_registration_no" class="supplier-input w-full" type="text" maxlength="100">
                        <p data-error="tax_registration_no" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_payment_terms_days" class="mb-1.5 block text-sm font-medium text-slate-700">Payment Terms (days) <span class="text-red-500">*</span></label>
                        <input id="supplier_payment_terms_days" name="payment_terms_days" class="supplier-input w-full" required type="number" min="0" max="365" step="1" value="0">
                        <p data-error="payment_terms_days" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_currency_code" class="mb-1.5 block text-sm font-medium text-slate-700">Default Currency <span class="text-red-500">*</span></label>
                        <select id="supplier_currency_code" name="currency_code" class="supplier-input w-full" required data-lookup="currencies"><option value="">Select default currency</option></select>
                        <p data-error="currency_code" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="">
                        <label for="supplier_is_active" class="mb-1.5 block text-sm font-medium text-slate-700">Status <span class="text-red-500">*</span></label>
                        <select id="supplier_is_active" name="is_active" class="supplier-input w-full" required><option value="1">Active</option><option value="0">Inactive</option></select>
                        <p data-error="is_active" class="mt-1 text-xs text-red-600"></p>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="supplier_notes" class="mb-1.5 block text-sm font-medium text-slate-700">Internal Notes</label>
                        <textarea id="supplier_notes" name="notes" class="supplier-input w-full" rows="2" maxlength="5000"></textarea>
                        <p data-error="notes" class="mt-1 text-xs text-red-600"></p>
                    </div>

                    </div>
                    <dl id="supplierMetadata" class="mx-5 mb-5 grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm sm:grid-cols-2 sm:mx-6"></dl>
                </div>
                <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6">
                    <button type="button" data-close-supplier class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-[color:var(--theme-primary-ink)]">Close</button>
                    <button type="submit" id="saveSupplierButton" class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[var(--theme-secondary)]">Save Supplier</button>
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

        #suppliersTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #suppliersTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #suppliersTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #suppliersTable tbody tr:hover {
            background: #f8fafc;
        }

        #suppliersTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #suppliersTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #suppliersTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #suppliersTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #suppliersTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #suppliersTable_wrapper .dataTables_length,
        #suppliersTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #suppliersTable_wrapper .dataTables_length select,
        #suppliersTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #suppliersTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #suppliersTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #suppliersTable_wrapper .dataTables_info,
        #suppliersTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #suppliersTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #suppliersTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #suppliersTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #supplierModal .select2-container {
            width: 100% !important;
        }

        #supplierModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #supplierModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #supplierModal .select2-container--default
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
            #suppliersTable_wrapper .dataTables_length,
            #suppliersTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #suppliersTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #suppliersTable_wrapper .dataTables_info,
            #suppliersTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    
        .supplier-input { display:block; min-height:42px; border:1px solid var(--theme-border); border-radius:8px; padding:10px 12px; background:#fff; font-size:13px; color:var(--theme-primary-ink); outline:none; }
        .supplier-input:focus { border-color:var(--theme-secondary); box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent); }
        .supplier-input:disabled { background:#f8fafc; color:var(--theme-primary-ink); }
        #supplierModal { position:fixed; inset:0; z-index:100; width:100%; height:100dvh; padding:20px; align-items:center; justify-content:center; background:rgba(15,23,42,.6); }
        #supplierModal.hidden { display:none; }
        #supplierModal:not(.hidden) { display:flex; }
        #supplierModal .supplier-panel { display:flex; flex-direction:column; width:100%; max-width:896px; max-height:calc(100dvh - 40px); overflow:hidden; border-radius:16px; background:#fff; box-shadow:0 20px 60px #0003; }
        #supplierForm { overflow:hidden; }
        .supplier-modal-body { min-height:0; flex:1 1 auto; overflow-y:auto; }
        #supplierForm button:disabled { opacity:.5; cursor:wait; }
        #supplierTypeFilter + .select2-container .select2-selection--single { height:42px; border:1px solid var(--theme-border); border-radius:8px; }
        #supplierTypeFilter + .select2-container .select2-selection__rendered { line-height:40px; padding-left:12px; font-size:13px; }
        #supplierTypeFilter + .select2-container .select2-selection__arrow { height:40px; }
        #supplierModal [aria-invalid="true"] { border-color:var(--theme-accent); }
        @media(max-width:767px) { #supplierModal { padding:12px; } #supplierModal .supplier-panel { max-height:calc(100dvh - 24px); } }
    </style>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded',function () {
            'use strict';
            const base=@json(route('procurement.suppliers.index'));
            const canCreate=@json($canCreate), canEdit=@json($canEdit), types=@json($types), defaultCurrency=@json($defaultCurrency);
            const csrf=@json(csrf_token()), modal=document.getElementById('supplierModal'), form=document.getElementById('supplierForm');
            let table, busy=false, loading=false, lastFocus=null;
            const escape=value=>$('<div>').text(value??'').html();
            const notify=(message,success=false)=>Swal.fire({icon:success?'success':'error',text:message,confirmButtonColor:'var(--theme-secondary)'});
            function open(show) {
                modal.classList.toggle('hidden',!show); modal.setAttribute('aria-hidden',String(!show)); document.body.style.overflow=show?'hidden':'';
                if(show) modal.querySelector('[data-close-supplier]').focus(); else lastFocus?.focus();
            }
            function clearErrors() {
                $('[data-error]').text(''); $('#supplierForm [aria-invalid]').removeAttr('aria-invalid');
            }
            function failure(xhr) {
                const response=xhr.responseJSON;
                if(response?.errors) {
                    Object.entries(response.errors).forEach(([field,messages])=>{
                        document.querySelector(`[data-error="${field}"]`)?.replaceChildren(document.createTextNode(messages.join(' ')));
                        document.getElementById('supplier_'+field)?.setAttribute('aria-invalid','true');
                    });
                    notify(Object.values(response.errors).flat().join('\n'));
                } else notify(response?.message || 'The supplier operation could not be completed. Please try again.');
            }
            function ajax(url,method,data={}) {
                return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}).fail(failure);
            }
            function setBusy(value) { busy=value; $('#supplierForm button').prop('disabled',value); }
            function selectOption(field,id,text) {
                const select=$('#supplier_'+field); select.empty().append(new Option('Select '+(field==='currency_code'?'currency':field.replace('_id','')),''));
                if(id) select.append(new Option(text||String(id),id,true,true));
                select.trigger('change');
            }
            function reset() {
                loading=true; form.reset(); clearErrors(); $('#supplierId').val(''); $('#supplierCode').val('Generated on save');
                $('#supplierForm :input').not('#supplierCode').prop('disabled',false); $('#supplier_is_active').val('1'); $('#supplier_payment_terms_days').val('0');
                ['country_id','state_id','city_id'].forEach(field=>selectOption(field,null,'')); selectOption('currency_code',defaultCurrency,defaultCurrency);
                $('#supplier_supplier_type').val('').trigger('change'); $('#supplierMetadata').hide().empty(); $('#saveSupplierButton').show().text('Save Supplier');
                loading=false;
            }
            // Modal controls register before the DataTables directory initializes.
            document.getElementById('addSupplierButton')?.addEventListener('click',function () {
                if(!canCreate || busy)return; lastFocus=this; reset(); $('#supplierModalTitle').text('Add Supplier'); open(true);
            });
            document.querySelectorAll('[data-close-supplier]').forEach(button=>button.addEventListener('click',()=>{if(!busy)open(false);}));
            modal.addEventListener('click',event=>{if(event.target===modal&&!busy)open(false);});
            document.addEventListener('keydown',event=>{
                if(modal.classList.contains('hidden')||Swal.isVisible())return;
                if(event.key==='Escape'&&!busy)open(false);
                if(event.key==='Tab') {
                    const list=[...modal.querySelectorAll('button:not(:disabled),input:not(:disabled):not([type="hidden"]),textarea:not(:disabled),select:not(:disabled)')].filter(e=>e.offsetParent!==null);
                    if(event.shiftKey&&document.activeElement===list[0]){event.preventDefault();list[list.length-1].focus();}
                    else if(!event.shiftKey&&document.activeElement===list[list.length-1]){event.preventDefault();list[0].focus();}
                }
            });
            if($.fn.select2) {
                $('#supplier_supplier_type').select2({width:'100%',dropdownParent:$('#supplierModal'),placeholder:'Select supplier type',allowClear:true});
                $('#supplierTypeFilter').select2({width:'224px'});
                $('#supplierForm [data-lookup]').each(function () {
                    const kind=this.dataset.lookup;
                    $(this).select2({width:'100%',dropdownParent:$('#supplierModal'),allowClear:true,placeholder:'Select '+(kind==='currencies'?'currency':kind.slice(0,-1)),
                        ajax:{url:base+'/lookups/'+kind,delay:250,data:parameters=>({q:parameters.term,page:parameters.page||1,state_id:kind==='cities'?$('#supplier_state_id').val():undefined}),processResults:response=>response}});
                });
            }
            $('#supplier_state_id').on('change',()=>{if(!loading)selectOption('city_id',null,'');});
            form.addEventListener('submit',event=>{
                event.preventDefault(); if(busy)return; clearErrors(); setBusy(true);
                const id=$('#supplierId').val();
                ajax(id?base+'/'+id:base,id?'PUT':'POST',$(form).serialize()).done(response=>{
                    open(false); table?.ajax.reload(null,false); notify(response.message,true);
                }).always(()=>setBusy(false));
            });
            function details(id,viewOnly) {
                ajax(base+'/'+id,'GET').done(response=>{
                    reset(); loading=true; const record=response.data;
                    $('#supplierId').val(record.id); $('#supplierCode').val(record.supplier_code);
                    Object.entries(record).forEach(([field,value])=>{const control=document.getElementById('supplier_'+field);if(control)$(control).val(typeof value==='boolean'?String(Number(value)):value);});
                    $('#supplier_supplier_type').trigger('change');
                    ['country','state','city'].forEach(kind=>selectOption(kind+'_id',record[kind+'_id'],record[kind]?.name));
                    selectOption('currency_code',record.currency_code,record.currency?record.currency_code+' — '+record.currency.name:record.currency_code);
                    $('#supplierMetadata').html([['Created',record.created_at?new Date(record.created_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'—'],['Updated',record.updated_at?new Date(record.updated_at).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}):'—'],['Created By',record.creator?.username||'—'],['Updated By',record.updater?.username||'—']].map(([name,value])=>`<div><dt class="text-xs text-slate-500">${escape(name)}</dt><dd class="mt-1 font-medium text-[color:var(--theme-primary-ink)]">${escape(value)}</dd></div>`).join('')).show();
                    $('#supplierModalTitle').text((viewOnly?'View Supplier — ':'Edit Supplier — ')+record.supplier_code);
                    $('#supplierForm :input').not('[data-close-supplier],[name="_token"],#supplierId').prop('disabled',viewOnly); $('#supplierCode').prop('disabled',true);
                    $('#saveSupplierButton').toggle(!viewOnly).text('Save Changes'); loading=false; open(true);
                });
            }
            if(!$.fn.DataTable){notify('The supplier directory could not load. Please reload the page.');return;}
            const text=$.fn.dataTable.render.text();
            table=$('#suppliersTable').DataTable({processing:true,serverSide:true,autoWidth:false,scrollX:true,paging:true,pageLength:10,lengthMenu:[10,25,50,100],searchDelay:400,order:[[1,'asc']],
                ajax:{url:base,data:parameters=>{parameters.supplier_type=$('#supplierTypeFilter').val();parameters.is_active=$('#supplierStatusFilter').val();},
                    dataSrc:response=>{document.querySelectorAll('[data-summary]').forEach(element=>element.textContent=Number(response.summary?.[element.dataset.summary]||0).toLocaleString());return response.data;},error:failure},
                columns:[{data:'supplier_code',render:text},{data:'name',render:text},{data:'supplier_type',render:value=>escape(types[value]||'—')},{data:'contact_person',defaultContent:'—',render:text},
                    {data:'phone',render:text},{data:'email',defaultContent:'—',render:text},{data:'payment_terms_days',render:value=>Number(value)+' days'},
                    {data:'is_active',render:value=>`<span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold ${value?'bg-green-100 text-green-700':'bg-slate-100 text-slate-600'}">${value?'Active':'Inactive'}</span>`},
                    {data:null,orderable:false,searchable:false,render:record=>{
                        const button=(action,label,icon)=>`<button type="button" data-action="${action}" data-id="${Number(record.id)}" data-active="${record.is_active?'1':'0'}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]"><i data-lucide="${icon}" class="h-3.5 w-3.5"></i>${label}</button>`;
                        return `<div class="flex gap-2">${button('view','View','eye')}${canEdit?button('edit','Edit','pencil')+button('status',record.is_active?'Deactivate':'Activate',record.is_active?'toggle-left':'toggle-right'):''}</div>`;
                    }}],drawCallback:()=>window.lucide?.createIcons(),language:{emptyTable:'No suppliers match the selected filters.'},
            });
            $('#suppliersTable').on('click','button[data-action]',async function () {
                if(busy)return;lastFocus=this;const id=this.dataset.id,action=this.dataset.action;
                if(action==='status'){
                    if(!canEdit)return;const target=this.dataset.active!=='1';setBusy(true);
                    const result=await Swal.fire({title:(target?'Activate':'Deactivate')+' supplier?',text:'Existing purchasing and financial history will be preserved.',icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});
                    if(result.isConfirmed)ajax(base+'/'+id+'/status','PATCH',{is_active:target?1:0}).done(response=>{table.ajax.reload(null,false);notify(response.message,true);}).always(()=>setBusy(false));
                    else setBusy(false);return;
                }
                if(action==='edit'&&!canEdit)return;details(id,action==='view');
            });
            $('#supplierTypeFilter,#supplierStatusFilter').on('change',()=>table.ajax.reload());
            $('#resetSupplierFilters').on('click',()=>{$('#supplierStatusFilter').val('');table.search('');$('#supplierTypeFilter').val('').trigger('change');});
            window.addEventListener('resize',()=>table.columns.adjust());window.lucide?.createIcons();
        });
    </script>
@endsection
