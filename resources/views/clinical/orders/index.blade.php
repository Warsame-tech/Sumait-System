@extends('layouts.app')
@section('title', $kind==='prescription' ? 'Pharmacy Queue' : ucfirst($kind).' Orders')
@section('page_title', $kind==='prescription' ? 'Pharmacy Queue' : ucfirst($kind).' Orders')
@section('content')
<div class="bg-white rounded-xl border p-5"><div class="flex justify-between flex-wrap gap-3 mb-5"><h1 class="text-xl font-bold">{{ $kind==='prescription' ? 'Pharmacy Queue' : ucfirst($kind).' Orders' }}</h1><label>Status <select id="orderStatus"><option value="">All statuses</option><option>pending</option><option>processing</option><option>completed</option><option>cancelled</option></select></label></div>
@if($kind==='prescription')<p class="mb-4">Signed prescriptions awaiting Pharmacy Dispensing. No stock has been issued.</p>@endif
@if($kind==='procedure')<p class="mb-4">Bed procedures, OT procedures, IPD packages, other charges and doctor visits.</p>@endif
<div class="overflow-x-auto"><table id="clinicalOrders" class="w-full"><thead><tr><th>Reference</th><th>Date</th><th>Patient / Consultation</th><th>Service / Prescription</th><th>Status</th><th>Action</th></tr></thead></table></div></div>
@endsection
@push('styles')<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">@endpush
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script>
$(function(){
    const esc=v=>$('<span>').text(v??'').html(), kind=@json($kind), canEdit=@json($canEdit), url=@json(url()->current());
    const table=$('#clinicalOrders').DataTable({processing:true,serverSide:true,pageLength:25,ajax:{url,data:d=>d.status=$('#orderStatus').val()},order:[[1,'desc']],columns:[{data:'reference',render:$.fn.dataTable.render.text()},{data:'date',render:$.fn.dataTable.render.text()},{data:null,orderable:false,render:r=>esc(r.patient)+'<br>'+esc(r.consultation)},{data:null,orderable:false,render:r=>(kind==='procedure'?'<strong>'+esc(r.service)+'</strong><br>':'')+esc(r.details.text)+(kind==='prescription'?'<br>'+esc([r.details.dose,r.details.dose_unit,r.details.route,r.details.frequency,r.details.days+' days','Qty '+r.details.quantity,(r.details.quantity_basis==='administrations'?'scheduled doses':r.details.unit),r.details.store].join(' · '))+'<br>'+esc(r.details.instructions):'')},{data:'status',render:$.fn.dataTable.render.text()},{data:null,orderable:false,searchable:false,render:()=>'<button type="button" class="border rounded px-3 py-2" data-view>View</button>'}]});
    $('#orderStatus').on('change',()=>table.ajax.reload());
    $('#clinicalOrders tbody').on('click','[data-view]',async function(){const row=table.row($(this).closest('tr')).data();
        const edit=canEdit&&kind!=='prescription'&&!['completed','cancelled'].includes(row.status);
        const r=await Swal.fire({title:row.reference,html:'<p>'+esc(row.patient)+'</p><p>'+esc(row.details.text)+'</p>'+(edit?'<label>Status<select id="serviceStatus" class="swal2-select"><option value="processing">Processing</option><option value="completed">Completed</option></select></label><label>Actual result / completion note<textarea id="serviceResult" class="swal2-textarea"></textarea></label>':'<p style="white-space:pre-wrap">'+esc(row.result||row.details.instructions||'Pending service fulfillment')+'</p>'),showCancelButton:edit,showConfirmButton:true,confirmButtonText:edit?'Save':'Close',didOpen:()=>{if(edit)document.getElementById('serviceResult').value=row.result||'';},preConfirm:()=>edit?{status:document.getElementById('serviceStatus').value,result:document.getElementById('serviceResult').value}:null});
        if(!edit||!r.isConfirmed)return;
        try{const response=await fetch(url+'/'+row.id,{method:'PUT',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({...r.value,version:row.version})});const data=await response.json();if(!response.ok)throw new Error(data.message||'Unable to save');table.ajax.reload(null,false);}catch(e){Swal.fire({icon:'error',text:e.message});}
    });
});
</script>
@endpush
