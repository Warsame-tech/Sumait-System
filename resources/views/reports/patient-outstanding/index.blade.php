@extends('layouts.app')
@section('title','Patient Outstanding Payments')
@section('content')
<div class="space-y-4" id="patientOutstanding">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Patient Outstanding Payments</h1>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-export="print" class="debt-button">Print</button>
            <button type="button" data-export="excel" class="debt-button">Export Excel</button>
            <button type="button" data-export="pdf" class="debt-button">Export PDF</button>
        </div>
    </div>
    <form id="debtFilters" class="grid gap-3 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4 sm:grid-cols-2 xl:grid-cols-4">
        <label>Reporting Mode<select name="mode"><option value="current">Current Outstanding</option><option value="asof">As-of-Date Outstanding</option></select></label>
        <label>Accounting Cutoff<input name="cutoff" type="date" max="{{ now(config('app.timezone'))->toDateString() }}" value="{{ $filters['cutoff'] }}"></label>
        <label>Charge Date From<input name="date_from" type="date"></label>
        <label>Charge Date To<input name="date_to" type="date"></label>
        <label>Service<select name="service"><option value="">All Supported Services</option>@foreach(\App\Services\Reports\PatientOutstandingService::SERVICES as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        <label>Department<select name="department_id"><option value="">All Departments</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select></label>
        <label>Doctor<select name="doctor_id"><option value="">All Authorized Doctors</option>@foreach($doctors as $doctor)<option value="{{ $doctor->id }}">{{ $doctor->employee?->full_name }}</option>@endforeach</select></label>
        <label>Branch<select name="branch_id"><option value="">All Authorized Branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>
        <label>Payment Status<select name="status"><option value="">All Outstanding</option><option value="unpaid">Unpaid</option><option value="partial">Partially Paid</option></select></label>
        <label>Minimum Outstanding (USD)<input name="min_amount" type="number" min="0" step="0.01"></label>
        <label>Maximum Outstanding (USD)<input name="max_amount" type="number" min="0" step="0.01"></label>
        <label>Age Since Charge<select name="aging"><option value="">All Ages</option><option value="0">Current / 0 days</option><option value="1-30">1–30 days</option><option value="31-60">31–60 days</option><option value="61-90">61–90 days</option><option value="90+">Over 90 days</option></select></label>
        <div class="flex gap-2 sm:col-span-2 xl:col-span-4"><button class="debt-button debt-primary">Apply Filters</button><button type="button" id="debtReset" class="debt-button">Reset</button></div>
    </form>
    <p id="debtError" role="alert" hidden></p>
    <div id="debtCards" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"></div>
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="debt-card"><h2 class="mb-3 font-bold">Age Since Charge · USD</h2><div id="debtAging"></div></section>
        <section class="debt-card"><h2 class="mb-3 font-bold">Patient AR Reconciliation</h2><div id="debtReconciliation"></div></section>
    </div>
    <section class="debt-card min-w-0">
        <h2 class="mb-3 font-bold">Patients With Outstanding Payments</h2>
        <div class="overflow-x-auto"><table id="debtTable" class="display w-full text-sm"><thead><tr><th>No.</th>@foreach(\App\Services\Reports\PatientOutstandingService::COLUMNS as $label)<th>{{ $label }}</th>@endforeach<th>Action</th></tr></thead></table></div>
    </section>
    <dialog id="debtDialog" aria-labelledby="debtDialogTitle">
        <div class="flex items-center justify-between gap-2 border-b border-[var(--theme-border)] p-4"><h2 id="debtDialogTitle" class="font-bold">Patient Debt Details</h2><button type="button" id="debtClose" class="debt-button" aria-label="Close">×</button></div>
        <div id="debtDetail" class="max-h-[70vh] overflow-auto p-4"></div>
    </dialog>
</div>
<div id="debtPrintSource" hidden>
    <article class="debt-paper">
        <img id="debtLogo" data-hospital-logo src="{{ app(\App\Services\ThemeService::class)->logoUrl() }}" alt="Dr. Sumait Hospital" style="width:160px;height:auto">
        <h1 class="my-3 font-bold">DR. SUMAIT HOSPITAL<br>PATIENT OUTSTANDING PAYMENTS REPORT</h1>
        <p data-print-meta class="my-3 text-xs"></p>
        <table data-print-table></table>
        <p data-print-reconciliation class="mt-3 text-xs"></p>
        <p data-print-footer class="mt-3 text-xs"></p>
    </article>
</div>
@endsection
@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<style>
    #patientOutstanding label { font-size:12px; }
    #patientOutstanding label input,#patientOutstanding label select { display:block;width:100%;padding:8px;border:1px solid var(--theme-border);border-radius:6px;background:var(--theme-header-bg);color:var(--theme-header-text);margin-top:4px; }
    .debt-button { padding:8px 12px;border:1px solid var(--theme-border);border-radius:6px;font-size:13px; }
    .debt-primary { background:var(--theme-button);color:var(--theme-button-text); }
    .debt-card { background:var(--theme-header-bg);border:1px solid var(--theme-border);border-radius:12px;padding:16px; }
    #debtDialog { position:fixed;inset:0;margin:auto;width:min(1100px,calc(100% - 24px));max-height:calc(100dvh - 24px);overflow:hidden;border:1px solid var(--theme-border);border-radius:12px;background:var(--theme-header-bg);color:var(--theme-header-text); }
    #debtDialog::backdrop { background:#0006; }
    #debtDetail th,#debtDetail td { padding:8px;border-bottom:1px solid var(--theme-border);text-align:left;vertical-align:top; }
    .debt-paper table { width:100%;border-collapse:collapse;font-size:8pt; }
    .debt-paper th,.debt-paper td { border-bottom:1px solid #aaa;padding:5px;text-align:left;overflow-wrap:anywhere; }
    @media print {
        @page { size:A4 landscape;margin:10mm; }
        body>* { display:none!important; }
        body>.debt-print { display:block!important; }
        .debt-print { width:100%;color:#000;background:#fff; }
        thead { display:table-header-group; } tr { break-inside:avoid; }
    }
</style>
@endpush
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="{{ asset('vendor/pdfmake/pdfmake.min.js') }}"></script>
<script src="{{ asset('vendor/pdfmake/vfs_fonts.js') }}"></script>
<script src="{{ asset('js/procurement-report-pdf.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const endpoint = @json(route('reports.patient-outstanding.index'));
    const columns = @json(\App\Services\Reports\PatientOutstandingService::COLUMNS);
    const filterForm = document.getElementById('debtFilters');
    const dialog = document.getElementById('debtDialog');
    const error = document.getElementById('debtError');
    const escape = value => String(value ?? '').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let loaded = Object.fromEntries(new FormData(filterForm)), table;
    const showError = message => { error.textContent=message;error.hidden=false; };
    function params(extra={}) { return {...loaded,...extra}; }
    function summary(data) {
        const cards = {'Total Outstanding Amount':'USD '+data.outstanding,'Patients With Debt':data.patients,
            'Fully Unpaid Patients':data.unpaid,'Partially Paid Patients':data.partial,
            'Outstanding Consultation Fees':'USD '+data.consultation};
        document.getElementById('debtCards').innerHTML=Object.entries(cards).map(([label,value])=>'<article class="debt-card"><h2 class="text-sm">'+escape(label)+'</h2><p class="mt-2 text-xl font-bold">'+escape(value)+'</p></article>').join('');
        const maximum = Math.max(1,...Object.values(data.aging));
        document.getElementById('debtAging').innerHTML=Object.entries(data.aging).map(([label,value])=>'<div class="mb-2 text-sm">'+escape(label)+' · USD '+(value/100).toFixed(2)+'<div style="height:12px;background:var(--theme-secondary);width:'+(value*100/maximum)+'%"></div></div>').join('');
    }
    table=$('#debtTable').DataTable({
        processing:true,serverSide:true,pageLength:10,order:[[8,'desc']],
        ajax:{url:endpoint,data:data=>Object.assign(data,loaded),error:xhr=>showError(Object.values(xhr.responseJSON?.errors||{}).flat().join(' ')||xhr.responseJSON?.message||'Unable to load balances.')},
        columns:[{data:null,orderable:false,render:(data,type,row,meta)=>meta.settings._iDisplayStart+meta.row+1},
            ...Object.keys(columns).map(key=>({data:key,render:$.fn.dataTable.render.text()})),
            {data:null,orderable:false,searchable:false,render:()=>'<button type="button" class="debt-button" data-details>View Details</button>'}]
    });
    table.on('xhr', (event,settings,json) => {
        if(!json?.summary)return;
        error.hidden=true;summary(json.summary);
        const reconciliation=json.reconciliation[0];
        document.getElementById('debtReconciliation').innerHTML='<p>Patient Subledger · USD '+escape(reconciliation.subledger_total)+'</p><p>AR GL · '+escape(reconciliation.gl_total===null?'Unavailable':'USD '+reconciliation.gl_total)+'</p><p>Difference · '+escape(reconciliation.difference??'Unavailable')+'</p><p class="mt-2 font-semibold">'+escape(reconciliation.status)+'</p>';
    });
    function mode() {
        filterForm.elements.cutoff.disabled=filterForm.elements.mode.value==='current';
        filterForm.elements.cutoff.required=!filterForm.elements.cutoff.disabled;
    }
    filterForm.elements.mode.addEventListener('change',mode);mode();
    filterForm.addEventListener('submit',event=>{event.preventDefault();loaded=Object.fromEntries(new FormData(filterForm));table.ajax.reload();});
    document.getElementById('debtReset').addEventListener('click',()=>{filterForm.reset();mode();loaded=Object.fromEntries(new FormData(filterForm));table.search('').ajax.reload();});
    function query(extra={}) {
        const ordering=table.order()[0]||[8,'desc'];
        return new URLSearchParams(params({'search[value]':table.search(),'order[0][column]':ordering[0],'order[0][dir]':ordering[1],...extra}));
    }
    async function get(url,blob=false) {
        const response=await fetch(url,{headers:{Accept:'application/json'}});
        if(!response.ok){const data=await response.json().catch(()=>({}));throw Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Request failed.');}
        return blob?response.blob():response.json();
    }
    $('#debtTable').on('click','[data-details]',async function() {
        dialog.showModal();document.getElementById('debtDetail').textContent='Loading…';
        try {
            const record=table.row(this.closest('tr')).data();
            const data=await get(endpoint+'/'+record.patient_id+'?'+query());
            const patient=data.patient;
            let html='<h3 class="font-bold">'+escape(patient.patient_name)+' · '+escape(patient.uhid)+'</h3><p>'+escape(patient.mobile)+' · '+(patient.patient_active?'Active':'Inactive')+'</p><div class="overflow-x-auto"><table class="w-full text-sm"><thead><tr>'+['Date','Reference / Service','Doctor / Department','Charge','Discounts / Credits','Paid','Balance','Age / Status'].map(label=>'<th>'+label+'</th>').join('')+'</tr></thead><tbody>';
            for(const row of data.data) {
                html+='<tr><td>'+escape(row.date)+'</td><td>'+escape(row.reference)+' · '+escape(row.service)+row.items.map(item=>'<p>'+escape(item.name)+' · Fee '+escape(item.fee)+' · Discount '+escape(item.discount)+'</p>').join('')+'</td><td>'+escape(row.doctor)+'<br>'+escape(row.department)+'</td><td>'+escape(row.charge)+'</td><td>'+escape(row.adjustments)+'</td><td>'+escape(row.paid)+'</td><td>'+escape(row.balance)+'</td><td>'+escape(row.age_days)+' days · '+escape(row.status)+(row.collection_url?'<p><a class="underline" href="'+escape(row.collection_url)+'">Collect Payment</a></p>':'')+'</td></tr>';
            }
            html+='</tbody></table></div><p class="mt-3 font-bold">Filtered Totals · Charges '+escape(record.charges)+' · Adjustments '+escape(record.adjustments)+' · Paid '+escape(record.paid)+' · Balance '+escape(record.balance)+' USD</p>';
            document.getElementById('debtDetail').innerHTML=html;
        } catch(exception){document.getElementById('debtDetail').textContent=exception.message;}
    });
    document.getElementById('debtClose').addEventListener('click',()=>dialog.close());
    async function logo() {
        const img=document.getElementById('debtLogo');await img.decode();
        const canvas=document.createElement('canvas');canvas.width=img.naturalWidth;canvas.height=img.naturalHeight;
        canvas.getContext('2d').drawImage(img,0,0);return canvas.toDataURL('image/png');
    }
    document.querySelectorAll('[data-export]').forEach(button=>button.addEventListener('click',async()=>{
        const buttons=[...document.querySelectorAll('[data-export]')];buttons.forEach(item=>item.disabled=true);
        try {
            const format=button.dataset.export;
            const payload=await get(endpoint+'?'+query({export:format==='excel'?'excel':'data'}),format==='excel');
            if(format==='excel') {
                const url=URL.createObjectURL(payload),link=document.createElement('a');link.href=url;link.download='patient-outstanding.xlsx';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
            } else if(format==='pdf') {
                const style=getComputedStyle(document.documentElement);
                const doc=window.SumaitProcurementPdf.build(payload,{logo:await logo(),primary:style.getPropertyValue('--theme-primary').trim(),primaryText:style.getPropertyValue('--theme-primary-text').trim()});
                doc.info.subject='Patient outstanding payments in USD';
                pdfMake.createPdf(doc).download('patient-outstanding.pdf');
            } else {
                const paper=document.querySelector('#debtPrintSource article').cloneNode(true);
                paper.querySelector('[data-print-meta]').textContent=payload.filter_description+' · '+payload.scope_note;
                const keys=Object.keys(payload.columns),report=paper.querySelector('[data-print-table]');
                report.innerHTML='<thead><tr>'+Object.values(payload.columns).map(label=>'<th>'+escape(label)+'</th>').join('')+'</tr></thead><tbody>'+payload.data.map(row=>'<tr>'+keys.map(key=>'<td>'+escape(row[key])+'</td>').join('')+'</tr>').join('')+'</tbody><tfoot><tr>'+keys.map((key,index)=>'<th>'+escape(payload.totals[key]??(index===0?'Filtered Totals':''))+'</th>').join('')+'</tr></tfoot>';
                const reconciliation=payload.reconciliation[0];
                paper.querySelector('[data-print-reconciliation]').textContent=reconciliation.name+' · Subledger '+reconciliation.subledger_total+' · GL '+(reconciliation.gl_total??'Unavailable')+' · Difference '+(reconciliation.difference??'Unavailable')+' · '+reconciliation.status;
                paper.querySelector('[data-print-footer]').textContent=payload.generated_at+' · '+payload.recordsFiltered+' patients';
                document.querySelector('.debt-print')?.remove();
                const root=document.createElement('div');root.className='debt-print';root.append(paper);document.body.append(root);
                for(const img of root.querySelectorAll('img'))await img.decode();
                window.print();
            }
        } catch(exception){showError(exception.message);}finally{buttons.forEach(item=>item.disabled=false);}
    }));
    window.addEventListener('afterprint',()=>document.querySelector('.debt-print')?.remove());
});
</script>
@endpush

