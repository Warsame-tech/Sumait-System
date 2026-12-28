@extends('layouts.app')
@section('title','Clinical Masters')
@section('content')
@php
    $permissions = app(\App\Services\PermissionService::class);
    $route = 'clinical.masters.'.$masterKind;
    $isService = array_key_exists($masterKind, \App\Models\ClinicalTerm::SERVICE_KINDS);
    $icons = ['symptom'=>'activity','physical_examination'=>'stethoscope','diagnosis'=>'clipboard-check','procedure'=>'bandage',
        'ot_procedure'=>'scissors','ipd_package'=>'package','other_charge'=>'receipt','doctor_visit'=>'user-round-check'];
@endphp
<div class="space-y-5" id="clinicalMasters">
    <h1 class="text-2xl font-bold">Clinical Masters</h1>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(\App\Models\ClinicalTerm::masterKinds() as $kind=>$label)
            @continue(!$permissions->canView(auth()->user(), 'clinical.masters.'.$kind))
            <a href="{{ route('clinical.masters.'.$kind) }}" class="master-tab flex flex-col items-center gap-3 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-6 font-semibold" @if($kind === $masterKind) aria-current="page" @endif>
                <i data-lucide="{{ $icons[$kind] ?? 'clipboard-list' }}" class="h-10 w-10 text-[color:var(--theme-secondary-ink)]"></i>
                {{ $label }}
            </a>
        @endforeach
    </div>
    <section class="min-w-0 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-5">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <h2 class="text-lg font-bold">{{ \App\Models\ClinicalTerm::masterKinds()[$masterKind] }}</h2>
            <div class="flex gap-3">
                <label class="text-sm">Status<select id="masterStatus" class="ml-2 rounded border p-2"><option value="">All</option><option value="1">Active</option><option value="0">Inactive</option></select></label>
                @if($permissions->canCreate(auth()->user(),$route))<button type="button" id="masterAdd" class="rounded-lg bg-[var(--theme-button)] px-4 py-2 text-[color:var(--theme-button-text)]">Add</button>@endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table id="mastersTable" class="display w-full text-sm"><thead><tr><th>Name / Description</th><th>Code</th><th>Category / System</th><th>{{ $isService ? 'Price (USD)' : 'Classification / Version' }}</th><th>Sort Order</th><th>Status</th><th>Actions</th></tr></thead></table>
        </div>
    </section>
    <dialog id="masterDialog" aria-labelledby="masterDialogTitle" class="rounded-xl border border-[var(--theme-border)] p-0 shadow-xl">
        <form id="masterForm">
            <div class="master-dialog-header flex items-center justify-between gap-3 px-5 py-4">
                <h2 id="masterDialogTitle" class="text-lg font-bold">Clinical Master</h2>
                <button type="button" id="masterClose" aria-label="Close dialog" class="rounded border px-3 py-1 text-xl">×</button>
            </div>
            <div class="master-dialog-body space-y-4 px-5 py-4">
            <p id="masterError" class="text-sm" role="alert" hidden></p>
            <label class="block text-sm">Name / Description<input name="name" required maxlength="180" class="mt-1 block w-full rounded border p-2"></label>
            <div data-diagnosis class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm">Diagnosis Code<input name="code" maxlength="30" class="mt-1 block w-full rounded border p-2"></label>
                <label class="text-sm">Classification<input name="classification" maxlength="80" class="mt-1 block w-full rounded border p-2"></label>
                <label class="text-sm">Version<input name="version" maxlength="40" class="mt-1 block w-full rounded border p-2"></label>
            </div>
            <div data-service class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm">Service Code<input name="service_code" maxlength="30" class="mt-1 block w-full rounded border p-2"></label>
                <label class="text-sm">Price (USD)<input name="price" type="number" min="0" step="0.01" class="mt-1 block w-full rounded border p-2"></label>
            </div>
            <label data-examination class="block text-sm"><span data-category-label>Category / System</span><input name="category" maxlength="100" class="mt-1 block w-full rounded border p-2"></label>
            <label class="block text-sm">Description / Notes<textarea name="description" maxlength="5000" class="mt-1 block w-full rounded border p-2"></textarea></label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm">Sort Order<input name="sort_order" type="number" min="0" max="999999" value="0" class="mt-1 block w-full rounded border p-2"></label>
                <label class="text-sm">Status<select name="is_active" class="mt-1 block w-full rounded border p-2"><option value="1">Active</option><option value="0">Inactive</option></select></label>
            </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-[var(--theme-border)] px-5 py-4"><button type="button" id="masterCancel" class="rounded border border-[var(--theme-border)] px-4 py-2">Cancel</button><button id="masterSave" class="rounded bg-[var(--theme-button)] px-4 py-2 text-[color:var(--theme-button-text)]">Save</button></div>
        </form>
    </dialog>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<style>
    #clinicalMasters dialog::backdrop { background:#0006; }
    #clinicalMasters [hidden] { display:none!important; }
    #masterDialog { position:fixed; inset:0; margin:auto; width:min(40rem, calc(100% - 2rem)); max-height:calc(100dvh - 2rem); overflow:hidden; background:var(--theme-header-bg); color:var(--theme-header-text); }
    #masterDialog[open] form { display:flex; flex-direction:column; max-height:calc(100dvh - 2rem); }
    .master-dialog-body { min-height:0; overflow-y:auto; }
    .master-dialog-header { background:var(--theme-secondary); color:var(--theme-secondary-text); }
    #clinicalMasters .master-tab[aria-current=page] { border-color:var(--theme-secondary); background:color-mix(in srgb,var(--theme-secondary) 15%,var(--theme-header-bg)); }
    #clinicalMasters input,#clinicalMasters select,#clinicalMasters textarea { background:var(--theme-header-bg); color:var(--theme-header-text); border-color:var(--theme-border); }
    #clinicalMasters button:disabled { opacity:.5; }
</style>
@endpush
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const base = @json(route('management.clinical-masters.index'));
    const masterName = @json(\App\Models\ClinicalTerm::masterKinds()[$masterKind]);
    const canEdit = @json($permissions->canEdit(auth()->user(),$route));
    const canDeactivate = @json($permissions->canDelete(auth()->user(),$route));
    const csrf = @json(csrf_token());
    const kind = @json($masterKind);
    const isService = @json($isService);
    let editing = null;
    const dialog = document.getElementById('masterDialog');
    const form = document.getElementById('masterForm');
    const error = document.getElementById('masterError');
    const escape = $.fn.dataTable.render.text();
    const table = $('#mastersTable').DataTable({
        processing:true,serverSide:true,order:[[4,'asc']],pageLength:10,
        ajax:{url:base,data:data=>{data.kind=kind;data.status=document.getElementById('masterStatus').value;}},
        columns:[
            {data:'name',render:escape},{data:'code',defaultContent:'—',render:escape},
            {data:'category',defaultContent:'—',render:escape},
            isService ? {data:'price',render:value=>value===null||value===undefined?'—':Number(value).toFixed(2)}
                : {data:'classification',render:(value,type,row)=>escape.display([value,row.version].filter(Boolean).join(' / ') || '—')},
            {data:'sort_order'},{data:'is_active',render:value=>value?'Active':'Inactive'},
            {data:null,orderable:false,searchable:false,render:()=>'<div class="flex gap-2"><button type="button" data-view>View</button>' +
                (canEdit?'<button type="button" data-edit>Edit</button>':'') +
                (canDeactivate?'<button type="button" data-status>Change Status</button>':'') + '</div>'}
        ]
    });
    document.getElementById('masterStatus').addEventListener('change',()=>table.ajax.reload());
    function open(record=null,readOnly=false) {
        editing=record;form.reset();error.hidden=true;
        document.getElementById('masterDialogTitle').textContent=(readOnly?'View ':record?'Edit ':'Add ')+masterName;
        for(const field of form.elements) {
            if(!field.name)continue;
            field.value=record?.[field.name] ?? (field.name==='sort_order'?'0':field.name==='is_active'?'1':'');
            if(field.name==='is_active')field.value=record?String(Number(record.is_active)):'1';
            if(field.name==='service_code')field.value=record?.code ?? '';
            field.disabled=readOnly;
        }
        form.querySelector('[name=code]').required=kind==='diagnosis';
        form.querySelector('[name=is_active]').disabled=readOnly || Boolean(record && !canDeactivate);
        form.querySelector('[data-diagnosis]').hidden=kind!=='diagnosis';
        form.querySelector('[data-examination]').hidden=kind!=='physical_examination' && !isService;
        form.querySelector('[data-service]').hidden=!isService;
        form.querySelector('[data-category-label]').textContent=isService?'Category / Department':'Category / System';
        form.querySelector('[name=price]').required=isService && kind!=='procedure';
        document.getElementById('masterSave').hidden=readOnly;
        dialog.showModal();
    }
    document.getElementById('masterAdd')?.addEventListener('click',()=>open());
    document.getElementById('masterCancel').addEventListener('click',()=>dialog.close());
    document.getElementById('masterClose').addEventListener('click',()=>dialog.close());
    async function request(url,method,payload) {
        const response=await fetch(url,{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},body:JSON.stringify(payload)});
        const data=await response.json().catch(()=>({}));
        if(!response.ok)throw new Error(data.errors?Object.values(data.errors).flat().join('\n'):(data.message||'Unable to save.'));
        return data;
    }
    $('#mastersTable').on('click','button',async function() {
        const record=table.row(this.closest('tr')).data();
        if(this.hasAttribute('data-view'))return open(record,true);
        if(this.hasAttribute('data-edit'))return open(record);
        if(!this.hasAttribute('data-status'))return;
        if(!(await Swal.fire({title:record.is_active?'Deactivate record?':'Activate record?',showCancelButton:true,confirmButtonText:'Save'})).isConfirmed)return;
        try{await request(base+'/'+record.id+'/status','PATCH',{is_active:!record.is_active});table.ajax.reload(null,false);}
        catch(exception){Swal.fire({icon:'error',text:exception.message});}
    });
    form.addEventListener('submit',async event=>{
        event.preventDefault();error.hidden=true;
        const save=document.getElementById('masterSave');save.disabled=true;
        try {
            const payload=Object.fromEntries(new FormData(form));payload.kind=kind;payload.is_active=payload.is_active==='1';
            if(form.querySelector('[name=is_active]').disabled)payload.is_active=Boolean(editing.is_active);
            if(kind!=='diagnosis'){payload.code=isService?(payload.service_code||null):null;payload.classification=null;payload.version=null;}
            delete payload.service_code;
            if(kind!=='physical_examination' && !isService)payload.category=null;
            payload.price=isService && payload.price!=='' ? payload.price : null;
            await request(editing?base+'/'+editing.id:base,editing?'PUT':'POST',payload);
            dialog.close();table.ajax.reload(null,false);
        } catch(exception){error.textContent=exception.message;error.hidden=false;}
        finally{save.disabled=false;}
    });
});
</script>
@endpush
