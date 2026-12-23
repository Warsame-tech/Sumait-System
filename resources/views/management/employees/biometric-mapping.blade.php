@if($canEdit)
<dialog id="employeeBioDialog" aria-labelledby="employeeBioTitle" style="position:fixed;inset:0;margin:auto;width:min(720px,94vw);max-height:90dvh;padding:0;border:0;border-radius:16px;box-shadow:0 20px 60px #0003">
    <div class="flex items-center justify-between bg-[var(--theme-primary)] p-5 text-white"><h2 id="employeeBioTitle" class="text-lg font-semibold">Employee Biometric Mapping</h2><button type="button" id="employeeBioClose" aria-label="Close">✕</button></div>
    <form id="employeeBioForm" class="space-y-4 overflow-auto p-5" style="max-height:75dvh">
        <p id="employeeBioName" class="font-semibold"></p><p class="text-sm text-slate-500">Link this existing Employee Master record to a device user. Add new staff using Add Employee first; this form never creates duplicate employees.</p>
        <label class="block text-sm">Device<select id="employeeBioDevice" class="attendance-input w-full rounded-lg border p-2" required></select></label>
        <label class="block text-sm">User ID and name read from machine<select id="employeeBioUser" class="w-full rounded-lg border p-2" required></select></label>
        <label class="block text-sm">Effective from (UTC, YYYY-MM-DD HH:MM:SS)<input id="employeeBioFrom" class="w-full rounded-lg border p-2" required pattern="\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}"></label>
        <label class="flex items-start gap-2 text-sm"><input id="employeeBioReconcile" type="checkbox">Also link previously unmatched punches for this exact User ID from the effective date. Existing mapped punches remain unchanged.</label>
        <p id="employeeBioError" role="alert" class="text-sm text-red-700"></p><button class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2 text-white">Save Employee Mapping</button>
    </form>
</dialog>
<style>#employeeBioDialog::backdrop{background:rgba(15,23,42,.6)}</style>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const modal=document.getElementById('employeeBioDialog'),form=document.getElementById('employeeBioForm');let employeeId,record;
    const call=async(method,body)=>{const response=await fetch(@json(url('/employees'))+'/'+employeeId+'/biometric-mapping',{method,headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':@json(csrf_token())},...(body?{body:JSON.stringify(body)}:{})});const data=await response.json();if(!response.ok)throw new Error(data.errors?Object.values(data.errors).flat().join(' '):data.message);return data;};
    const device=document.getElementById('employeeBioDevice'),user=document.getElementById('employeeBioUser'),date=document.getElementById('employeeBioFrom'),error=document.getElementById('employeeBioError');
    function fillUsers(){user.replaceChildren(new Option('Select device user',''));record.users.filter(u=>String(u.device_id)===device.value).forEach(u=>user.add(new Option(u.device_user_id+' — '+u.name,u.device_user_id)));const current=record.mappings.find(m=>String(m.device_id)===device.value);if(current){user.value=current.device_user_id;date.value=current.effective_from;}}
    document.addEventListener('click',async e=>{const button=e.target.closest('[data-bio-employee]');if(!button)return;employeeId=Number(button.dataset.bioEmployee);button.disabled=true;
        try{record=await call('GET');form.reset();error.textContent='';document.getElementById('employeeBioName').textContent=record.employee.employee_no+' — '+record.employee.name;device.replaceChildren();record.devices.forEach(d=>device.add(new Option(d.name,d.id)));date.value=new Date().toISOString().slice(0,19).replace('T',' ');fillUsers();modal.showModal();}catch(e){Swal.fire({icon:'error',text:e.message});}finally{button.disabled=false;}});
    device.onchange=fillUsers;document.getElementById('employeeBioClose').onclick=()=>modal.close();
    form.onsubmit=async e=>{e.preventDefault();const button=form.querySelector('button');button.disabled=true;error.textContent='';try{const data=await call('POST',{device_id:device.value,device_user_id:user.value,effective_from:date.value,reconcile:document.getElementById('employeeBioReconcile').checked});modal.close();Swal.fire({icon:'success',text:data.message});}catch(e){error.textContent=e.message;}finally{button.disabled=false;}};
});
</script>
@endif
