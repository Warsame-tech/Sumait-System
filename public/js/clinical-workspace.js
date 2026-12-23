/* Clinical selections are drafts until an explicit service submission. Never issue stock here. */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';
    const cfg = window.clinicalWorkspace;
    if (!cfg) return;
    const kinds = ['symptom', 'diagnosis', 'laboratory', 'radiology', 'procedure', 'prescription', 'physical_examination'];
    // PHP's empty array arrives as []; named properties on a JavaScript array
    // disappear during JSON.stringify. Always serialize the clinical document as an object.
    const state = {...structuredClone(cfg.document || {})};
    kinds.forEach(k => state[k] = state[k] || []);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    let busy = false, dirty = false;
    document.getElementById('cwEdit')?.addEventListener('click',async function(){
        const result=await Swal.fire({title:'Edit consultation?',text:'Do you want to edit this visit now?',icon:'question',showCancelButton:true,confirmButtonText:'Confirm'});
        if(result.isConfirmed)location.assign(this.dataset.url);
    });
    const submitted = (kind, id) => cfg.orders.find(o => o.kind === kind && String(o.id) === String(id) && o.status!=='cancelled');
    const removable = (kind,id) => cfg.editable && (!submitted(kind,id) || (cfg.finalized && ['laboratory','prescription'].includes(kind) && submitted(kind,id).status==='pending'));
    const frequencies=cfg.frequencies||{};
    function calculate(line) {
        const schedule=frequencies[line.frequency];
        if(schedule?.[1]){line.quantity=Number(line.days)>0?Math.round(Number(line.days)*schedule[1]*1000)/1000:'';line.quantity_basis='administrations';}
    }
    function setFrequency(row,value){
        const line=state.prescription[Number(row.dataset.index)];line.frequency=value;
        line.instructions=frequencies[value]?.[0]||line.instructions||'';
        line.quantity='';line.quantity_basis='dispensing_units';calculate(line);render('prescription');dirty=true;
    }
    function error(e) {
        const box = document.getElementById('cwError');
        box.textContent = e.message || 'Unable to complete this action.'; box.hidden = false; box.scrollIntoView({block:'center'});
    }
    async function api(path, payload) {
        const response = await fetch(cfg.base + path, {method:'POST', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf},body:JSON.stringify(payload)});
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const messages = {
                401: 'Your session ended. Sign in again before saving.',
                403: 'Your permissions or the 24-hour edit window no longer allow this action.',
                419: 'Your session expired. Copy any unsaved changes before refreshing.',
            };
            throw new Error(data.errors ? Object.values(data.errors).flat().join('\n') :
                (data.message || messages[response.status] || `Unable to save this consultation (HTTP ${response.status}).`));
        }
        return data;
    }
    function render(kind) {
        const box = document.querySelector(`[data-lines="${kind}"]`);
        if (kind === 'prescription') {
            box.innerHTML = `<div class="cw-rx-table"><div class="cw-rx-header"><span>Item Name</span><span>Dosage</span><span>NOD</span><span>Total</span></div>${state[kind].map((line,index)=>{
                const order=submitted(kind,line.id),lock=!cfg.editable || (order && !(cfg.finalized && order.status==='pending'));
                const tooltip=[line.store||'',line.unit?'Unit: '+line.unit:'',line.available!==undefined?'Available: '+Number(line.available).toFixed(3):'',order?order.reference+' · '+order.status:''].filter(Boolean).join(' | ');
                const fixed=Boolean(frequencies[line.frequency]?.[1]);
                return `<div class="cw-line cw-rx-row" data-index="${index}" data-kind="prescription"><div class="cw-rx-item"><button type="button" class="cw-rx-remove" data-remove aria-label="Remove ${esc(line.text)}" ${removable(kind,line.id)?'':'disabled'}>×</button><span title="${esc(tooltip)}">${esc(line.text)}</span></div><select class="cw-dosage" aria-label="Dosage for ${esc(line.text)}" data-rx="frequency" ${lock?'disabled':''}><option value="">${esc(!line.frequency&&line.instructions?line.instructions:'Dosage')}</option>${Object.entries(frequencies).map(([key,value])=>`<option value="${esc(key)}" ${line.frequency===key?'selected':''}>${esc(key==='weekly'?'Once/Week':key)} — ${esc(value[0])}</option>`).join('')}</select><input aria-label="Number of days for ${esc(line.text)}" data-rx="days" type="number" min="1" step="1" placeholder="Days" value="${esc(line.days)}" ${lock?'disabled':''}><input aria-label="Total quantity for ${esc(line.text)}" data-rx="quantity" type="number" min="0.001" step="any" placeholder="Total" title="${fixed?'Total scheduled doses; pharmacy determines the dispensing units':'Enter total dispensing quantity'}" value="${esc(line.quantity)}" ${fixed?'readonly':''} ${lock?'disabled':''}></div>`;
            }).join('')}</div>`;
            if(window.jQuery?.fn.select2) $(box).find('.cw-dosage').select2({width:'100%',minimumResultsForSearch:0,dropdownAutoWidth:true}).on('select2:select',function(){setFrequency(this.closest('.cw-rx-row'),this.value);});
            return;
        }
        box.innerHTML = state[kind].map((line,index) => {
            const order = submitted(kind,line.id), lock = order || !cfg.editable;
            let html = `<div class="cw-line" data-index="${index}" data-kind="${kind}"><div class="cw-line-title"><strong>${esc(line.text)}</strong>`;
            if(order)html += `<span>${esc(order.reference)} · ${esc(order.status)}</span>`;
            if(removable(kind,line.id))html += '<button type="button" class="cw-button" data-remove>Remove</button>';
            html += '</div>';
            if(kind==='diagnosis') html += `<label><input type="checkbox" data-primary ${line.primary?'checked':''} ${lock?'disabled':''}> Primary diagnosis</label><label>Diagnosis notes<input data-diagnosis-notes value="${esc(line.notes)}" ${lock?'disabled':''}></label>`;
            if (kind === 'diagnosis') html += `<label>Diagnosis type<select data-selection="diagnosis_type" ${lock?'disabled':''}>${['secondary','provisional','working'].map(value=>`<option value="${value}" ${line.diagnosis_type===value?'selected':''}>${esc(value)}</option>`).join('')}</select></label>`;
            if (kind === 'physical_examination') html += `<label>Finding<textarea data-selection="finding" maxlength="5000" ${lock?'disabled':''}>${esc(line.finding)}</textarea></label><label>Doctor notes<textarea data-selection="notes" maxlength="2000" ${lock?'disabled':''}>${esc(line.notes)}</textarea></label>`;
            if (kind === 'symptom') html += `<label>Severity<select data-selection="severity" ${lock?'disabled':''}><option value="">Not recorded</option>${['mild','moderate','severe'].map(value=>`<option value="${value}" ${line.severity===value?'selected':''}>${value}</option>`).join('')}</select></label>`;
            return html+'</div>';
        }).join('');
    }
    kinds.forEach(render);
    if (cfg.editable && !window.jQuery?.fn.select2) error(new Error('Search controls could not load. Refresh the page and check the connection to the shared UI libraries.'));
    if (cfg.editable && window.jQuery?.fn.select2) {
        $('.cw-selector').each(function () {
            const kind = this.dataset.kind;
            $(this).select2({width:'100%',placeholder:kind==='prescription'?'Search Medicines':'Search '+kind.replaceAll('_',' '),allowClear:true,tags:kind==='procedure',
                createTag: params => {const text=params.term.trim();return text && text.length<=180?{id:'new:'+text,text,newTerm:true}:null;},
                ajax:{url:cfg.base+'/catalog',dataType:'json',delay:250,data:params=>({kind,q:params.term||'',page:params.page||1,category:kind==='physical_examination'?document.getElementById('cwExaminationCategory')?.value:undefined,store_id:document.getElementById('cwStore')?.value}),error:xhr=>{if(xhr.statusText==='abort')return;error(new Error(xhr.responseJSON?.message||'Unable to load the existing service catalog. Please refresh and retry.'));}}
            }).on('select2:select', function (event) {
                const selected=event.params.data;
                const line={...selected};
                if (String(selected.id).startsWith('new:')) delete line.id;
                if(kind==='prescription') {line.store_id=Number(document.getElementById('cwStore').value);line.store=document.getElementById('cwStore').selectedOptions[0].textContent;}
                if(!state[kind].some(l=> line.id ? String(l.id)===String(line.id) : l.text.toLowerCase()===line.text.toLowerCase())) {state[kind].push(line);dirty=true;render(kind);}
                $(this).val(null).trigger('change');
            });
        });
    }
    document.getElementById('cwForm').addEventListener('input',event=>{
        dirty=true;
        if(event.target.dataset.rx==='days'){
            const row=event.target.closest('.cw-rx-row');if(!row)return;
            const line=state.prescription[Number(row.dataset.index)];line.days=event.target.value;calculate(line);
            if(frequencies[line.frequency]?.[1])row.querySelector('[data-rx="quantity"]').value=line.quantity||'';
        }
    });
    document.getElementById('cwForm').addEventListener('change',function(event){
        const row=event.target.closest('.cw-line'); if(!row)return;
        const line=state[row.dataset.kind][Number(row.dataset.index)];
        if(event.target.dataset.rx) line[event.target.dataset.rx]=event.target.value;
        if(event.target.dataset.selection) line[event.target.dataset.selection]=event.target.value;
        if(row.dataset.kind==='prescription' && event.target.dataset.rx==='frequency') {
            setFrequency(row,event.target.value);
        }
        if(event.target.hasAttribute('data-primary')) {state.diagnosis.forEach((l,i)=>l.primary=i===Number(row.dataset.index) && event.target.checked);render('diagnosis');}
        if(event.target.hasAttribute('data-diagnosis-notes')) line.notes=event.target.value;
    });
    document.getElementById('cwForm').addEventListener('click',function(event){
        const row=event.target.closest('.cw-line'); if(!row)return;
        const kind=row.dataset.kind, index=Number(row.dataset.index),line=state[kind][index];
        if(event.target.closest('[data-remove]') && removable(kind,line.id)){state[kind].splice(index,1);dirty=true;render(kind);}
    });
    function gather() {
        document.querySelectorAll('[data-diagnosis-notes]').forEach(el=>{
            const row=el.closest('.cw-line');state.diagnosis[Number(row.dataset.index)].notes=el.value;
        });
        document.querySelectorAll('[data-selection]').forEach(el=>{
            const row=el.closest('.cw-line');
            state[row.dataset.kind][Number(row.dataset.index)][el.dataset.selection]=el.value;
        });
        // Capture even the focused field, before blur/change events.
        document.querySelectorAll('[data-rx]').forEach(el=>{const row=el.closest('.cw-line');state.prescription[Number(row.dataset.index)][el.dataset.rx]=el.value;});
        document.querySelectorAll('[data-field]').forEach(el=>state[el.dataset.field]=el.type==='checkbox'?el.checked:(el.value===''?null:el.value));
        state.prescription.forEach(line=>{if(!submitted('prescription',line.id))calculate(line);});
        return {version:cfg.version,document:state};
    }
    async function save(action) {
        const payload=gather();
        if(action==='finalize') {
            for(const line of state.prescription) {
                if(submitted('prescription',line.id))continue;
                if(!String(line.instructions||'').trim())throw new Error('Enter Dosage for '+line.text+'.');
                if(!(Number(line.days)>0))throw new Error('Enter NOD (Days) for '+line.text+'.');
                if(!(Number(line.quantity)>0))throw new Error('Enter Total quantity for '+line.text+'.');
            }
        }
        const result=await api('/'+action,payload);cfg.version=result.version;Object.assign(state,result.document);dirty=false;return result;
    }
    async function run(fn) {
        if(busy)return;busy=true;document.getElementById('cwError').hidden=true;
        document.querySelectorAll('.cw-actions button,[data-submit]').forEach(b=>b.disabled=true);
        try {await fn();}catch(e){error(e);}finally{busy=false;document.querySelectorAll('.cw-actions button,[data-submit]').forEach(b=>b.disabled=!cfg.editable);}
    }
    document.getElementById('cwSave')?.addEventListener('click',()=>run(async()=>{await save('draft');location.reload();}));
    document.getElementById('cwFinalize')?.addEventListener('click',()=>run(async()=>{
        const result=await Swal.fire({title:cfg.finalized?'Save audited amendment?':'Finalize consultation?',text:'Selected tests, procedures and prescriptions will be submitted. Editing is allowed only within 24 hours of the original finalization.',icon:'question',showCancelButton:true,confirmButtonText:cfg.finalized?'Save':'Finalize'});
        if(result.isConfirmed){await save('finalize');location.reload();}
    }));
    document.getElementById('cwReset')?.addEventListener('click',async()=>{if((await Swal.fire({title:'Discard unsaved changes?',showCancelButton:true,confirmButtonText:'Discard'})).isConfirmed){dirty=false;location.reload();}});
    document.getElementById('cwCorrectionSave')?.addEventListener('click',()=>run(async()=>{await api('/correction',{reason:document.getElementById('cwCorrectionReason').value,text:document.getElementById('cwCorrection').value});dirty=false;location.reload();}));
    const department=document.getElementById('cwDepartment'),doctor=document.getElementById('cwReferralDoctor');
    function dependentDoctors(){for(const option of doctor.options){if(!option.value)continue;option.hidden=option.dataset.department!==department.value;option.disabled=option.hidden;}if(doctor.selectedOptions[0]?.disabled)doctor.value='';}
    department?.addEventListener('change',dependentDoctors);dependentDoctors();
    window.addEventListener('beforeunload',e=>{if(dirty){e.preventDefault();e.returnValue='';}});
    window.addEventListener('beforeprint',()=>{if(dirty)document.querySelector('.cw-print h1').textContent+=' — Saved version (unsaved changes excluded)';});
});
