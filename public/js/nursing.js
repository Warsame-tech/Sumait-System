(() => {
    'use strict';
    const chart = document.querySelector('[data-nursing-chart]');
    if (!chart) return;
    const entryKind = document.getElementById('nsEntryKind');
    const entryFields = () => {
        const box = document.getElementById('nsVitals');
        if (!box) return;
        box.hidden = entryKind.value !== 'vitals';
        box.querySelectorAll('input').forEach(input => { input.disabled = box.hidden; });
    };
    entryKind?.addEventListener('change', entryFields); entryFields();
    document.querySelectorAll('[data-entry-kind]').forEach(button => button.addEventListener('click', () => {
        document.getElementById('record-entry').open = true;
        entryKind.value = button.dataset.entryKind; entryFields();
        document.getElementById('record-entry').scrollIntoView({behavior:'smooth',block:'start'}); entryKind.focus();
    }));
    const department = document.getElementById('nsDoctorDepartment');
    const doctorFields = () => document.querySelectorAll('[data-dependent-doctor] option[data-department]').forEach(option => {
        option.hidden = option.disabled = option.dataset.department !== department.value;
        if (option.disabled && option.selected) option.parentElement.value = '';
    });
    department?.addEventListener('change', doctorFields); if (department) doctorFields();
    const room = document.getElementById('nsTransferRoom');
    room?.addEventListener('change', () => {
        const bed = document.getElementById('nsTransferBed'); bed.value = '';
        bed.querySelectorAll('option[data-room]').forEach(option => { option.hidden = option.disabled = option.dataset.room !== room.value; });
    });
    const dialog = document.getElementById('nsServiceDialog');
    if (!dialog) return;
    document.querySelector('[data-open-services]')?.addEventListener('click', () => dialog.showModal());
    dialog.querySelectorAll('[data-close-services]').forEach(button => button.addEventListener('click', () => dialog.close()));
    const form = document.getElementById('nsServicesForm');
    const kind = document.getElementById('nsServiceKind');
    const search = document.getElementById('nsServiceSearch');
    const store = document.getElementById('nsServiceStore');
    const results = document.getElementById('nsCatalogResults');
    const basket = document.getElementById('nsServiceBasket');
    const selected = new Map(); let index = 0, timeout, controller;
    const update = () => {
        document.getElementById('nsBasketEmpty').hidden = selected.size > 0;
        document.getElementById('nsSubmitServices').disabled = !selected.size;
        document.getElementById('nsMedicationNote').hidden = ![...selected.values()].some(row => row.kind === 'prescription');
    };
    const makeInput = (parent, label, name, value = '', type = 'text', required = false) => {
        const wrap = document.createElement('label'); wrap.textContent = label;
        const input = document.createElement('input'); input.type = type; input.name = name; input.value = value; input.required = required;
        if (type === 'number') { input.step = 'any'; input.min = '0.001'; } else input.maxLength = 1000;
        wrap.append(input); parent.append(wrap); return input;
    };
    const hidden = (parent, name, value) => { const input=document.createElement('input'); input.type='hidden';input.name=name;input.value=value;parent.append(input); };
    const add = (row, selectedKind, storeId) => {
        const key = selectedKind + ':' + row.id;
        if (selected.has(key)) return;
        selected.set(key,{kind:selectedKind});
        const item = document.createElement('article'); const head=document.createElement('header'); const title=document.createElement('strong');title.textContent=row.text;
        const remove=document.createElement('button');remove.type='button';remove.textContent='Remove';remove.addEventListener('click',()=>{selected.delete(key);item.remove();update();});head.append(title,remove);item.append(head);
        const prefix = `items[${index++}]`; hidden(item,`${prefix}[kind]`,selectedKind);hidden(item,`${prefix}[id]`,row.id);
        if (selectedKind==='prescription') {
            hidden(item,`${prefix}[store_id]`,storeId);
            const location=document.createElement('small');location.textContent=store.options[store.selectedIndex]?.textContent || '';item.append(location);
            const grid=document.createElement('div');grid.className='ns-form-grid';item.append(grid);
            makeInput(grid,'Quantity',`${prefix}[quantity]`,'','number',true);
            makeInput(grid,'Days',`${prefix}[days]`,'','number',true);
            makeInput(grid,'Dose (optional)',`${prefix}[dose]`,'','number');
            makeInput(grid,'Dose unit (optional)',`${prefix}[dose_unit]`);
            makeInput(item,'Prescriber instructions',`${prefix}[instructions]`,'','text',true);
        }
        makeInput(item,'Request notes (optional)',`${prefix}[notes]`);
        basket.append(item);update();
    };
    const load = async () => {
        controller?.abort();controller=new AbortController();
        const selectedKind=kind.value, storeId=store.value;
        if (selectedKind==='prescription' && !storeId) {results.textContent='Select the destination pharmacy first.';return;}
        results.textContent='Searching…';const url=new URL(form.dataset.catalog,location.origin);url.searchParams.set('kind',selectedKind);url.searchParams.set('search',search.value);if(storeId)url.searchParams.set('store_id',storeId);
        try {
            const response=await fetch(url,{headers:{Accept:'application/json'},signal:controller.signal});const data=await response.json();if(!response.ok)throw new Error(data.message || 'Search failed.');
            results.replaceChildren();if(!data.length)results.textContent='No active matching services in the existing master.';
            data.forEach(row=>{const button=document.createElement('button');button.type='button';button.textContent=row.text;button.addEventListener('click',()=>add(row,selectedKind,storeId));results.append(button);});
        } catch(error) {if(error.name!=='AbortError')results.textContent=error.message || 'Could not load the catalogue.';}
    };
    kind.addEventListener('change',()=>{document.getElementById('nsStoreLabel').hidden=kind.value!=='prescription';search.value='';load();});
    search.addEventListener('input',()=>{clearTimeout(timeout);timeout=setTimeout(load,300);});store.addEventListener('change',load);
    form.addEventListener('submit',event=>{if(!selected.size)event.preventDefault();});
    update();
})();
