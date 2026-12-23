const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../../public/js/patient-admission.js'), 'utf8');

function element(value = '') {
    return { value, hidden: false, disabled: false, textContent: '', listeners: {}, children: [], attributes: {},
        addEventListener(name, fn) { this.listeners[name] = fn; }, scrollIntoView() {},
        replaceChildren(...items) { this.children = items; this.options = items; this.value = items[0]?.value || ''; },
        append(...items) { this.children.push(...items); }, setAttribute(name,value) { this.attributes[name]=value; },
        querySelectorAll() { return []; },
        add(item) { this.options.push(item); },
    };
}
function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return { promise, resolve };
}
const response = (data, ok = true) => ({ ok, status: ok ? 200 : 422, json: async () => data });
const context = () => ({
    patient: { uhid: 'TEST-001', name: 'Synthetic Patient', age_gender: '30 Y / Female', address: 'Test address' }, request_key: 'one-transaction-key',
    now_local: '2026-12-08T12:00:00', selected_referral_id: null, redirect_url: '/inpatient/current',
    departments: [{ id: 5, label: 'Surgery' }], doctors: [{ id: 2, label: 'Test Doctor', department_id: 5 }], staff: [], diagnoses: [],
    billing_rooms: [], can_override_billing: false, authorized_by:'Test admin', payment:{can_collect:true,deposit_account_configured:true,receipt_accounts:[{id:8,label:'Configured receipt',default:true}]},
    referrals: [
        { id: 8, label: 'Referral 8', reason: 'First reason', referring_doctor: 'First Doctor', priority: 'urgent', department_id: 5, attending_doctor_id: 2, created_at_local: '2026-12-07T10:00:00' },
        { id: 9, label: 'Referral 9', reason: 'Second reason', referring_doctor: 'Second Doctor', priority: 'routine', department_id: 5, attending_doctor_id: 2, created_at_local: '2026-12-08T09:00:00' },
    ],
});
function screen(fetcher, search = '', directory = false, fullPage = false) {
    const names = ['request_key', 'clinical_note_id', 'department_id', 'attending_doctor_id', 'secondary_doctor_id', 'admission_date', 'admission_type', 'room_id', 'bed_id', 'notes', 'admission_reason', 'priority','billing_override_reason'];
    const fields = Object.fromEntries(names.map(name => [name, element()]));
    const errors = element(), message = element(), status = element(), submit = element(), open = element(), close = element();
    const details = Object.fromEntries(['patient-uhid', 'patient-name', 'referral-reason', 'referring-doctor', 'referral-priority'].map(name => [`[data-${name}]`, element()]));
    if (fullPage) ['patient-age','patient-address','rmo','supervisor','nurse','diagnoses','admission-fields','save-status','selected-bed','third-doctor','open-bed-map','admission-day','admission-time','billing-room','billing-override','billing-category','referred-by','authorized-by','deposit-amount','deposit-account','deposit-status','patient-percentage','company-percentage'].forEach(name=>{details[`[data-${name}]`]=element();});
    const emergency=element(), mlc=element(), company=element(), dependentCompany=element(), dependentEmergency=element(), dependentMlc=element(), contactInput=element();
    emergency.dataset={toggleSection:'emergency'};mlc.dataset={toggleSection:'mlc'};company.dataset={toggleSection:'company'};
    dependentEmergency.querySelectorAll=()=>[contactInput];
    details['[data-dependent-section="emergency"]']=dependentEmergency;details['[data-dependent-section="mlc"]']=dependentMlc;
    details['[data-dependent-section="company"]']=dependentCompany;details['[data-toggle-section="company"]']=company;
    const form = { ...element(), elements: fields, reset() { names.forEach(name => { fields[name].value = ''; }); },
        querySelector(selector) { return ({ '[data-form-errors]': errors, '[data-availability-status]': status, '[type=submit]': submit, ...details })[selector]; },
        querySelectorAll() { return fullPage ? [emergency,mlc,company] : []; },
    };
    const dialog = { ...element(), open: false,
        dataset: { contextUrl: directory ? '/patients/__patient__/inpatient-admission' : '/patients/1/inpatient-admission', storeUrl: directory ? '/patients/__patient__/inpatient-admission' : '/patients/1/inpatient-admission', availabilityUrl: '/inpatient/availability' },
        querySelector: () => form, querySelectorAll: () => [close],
        showModal() { this.open = true; }, close() { this.open = false; },
    };
    if (fullPage) {dialog.dataset.page='true';dialog.dataset.patientId='1';}
    const bedMapFields=Object.fromEntries(['bed-categories','bed-rooms','bed-search'].map(name=>[`[data-${name}]`,element()]));
    const bedMap={...element(),open:false,querySelector:selector=>bedMapFields[selector],querySelectorAll:()=>[],showModal(){this.open=true;},close(){this.open=false;}};
    const calls = [], navigations = [], documentListeners = {};
    vm.runInNewContext(source, {
        document: {
            addEventListener(name, fn) { documentListeners[name] = fn; },
            getElementById: id => id === 'admissionBedMap' ? bedMap : dialog,
            createElement: () => element(),
            querySelector: selector => selector === '[data-patient-admission-message]' ? message : { content: 'csrf-test' },
            querySelectorAll: () => [open],
        },
        window: { location: { href: 'http://localhost/patients/1/history' + search, search, assign: url => navigations.push(url) } },
        URL, URLSearchParams,
        Option: function (label, value) { return { label, value }; },
        FormData: function (form) { this.data = Object.fromEntries(names.map(name => [name, form.elements[name].value])); },
        fetch: (url, init) => { calls.push({ url: String(url), init }); return fetcher(String(url), init); },
    });
    return { dialog, form, fields, details, errors, message, status, submit, open, calls, navigations, close, documentListeners, bedMap, bedMapFields, emergency,mlc,company,dependentCompany,dependentEmergency,dependentMlc,contactInput };
}

test('active admission rejection never opens an admission form and displays the admission number', async () => {
    const page = screen(async () => response({ message: 'Already active: ADM-2026-00001' }, false));
    await page.open.listeners.click();
    assert.equal(page.dialog.open, false);
    assert.equal(page.message.hidden, false);
    assert.match(page.message.textContent, /ADM-2026-00001/);
    assert.equal(page.calls.length, 1);
});

test('multiple referrals require selection and fill the matching clinical details with available beds', async () => {
    const page = screen(async url => response(url.includes('availability')
        ? [{ id: 3, label: 'Room 101', beds: [{ id: 4, label: 'Bed 1' }] }] : context()), '?referral_id=9');
    await page.open.listeners.click();
    assert.equal(page.dialog.open, true);
    assert.equal(page.fields.clinical_note_id.value, '');
    assert.match(page.calls[0].url, /referral_id=9/);
    page.fields.clinical_note_id.value = '9'; page.fields.clinical_note_id.listeners.change();
    assert.equal(page.details['[data-referral-reason]'].value, 'Second reason');
    assert.equal(page.details['[data-referring-doctor]'].textContent, 'Second Doctor');
    assert.equal(page.fields.admission_date.min, '2026-12-08T09:00:00');
    assert.equal(page.details['[data-patient-uhid]'].textContent, 'TEST-001');
    page.fields.room_id.value = '3'; page.fields.room_id.listeners.change();
    assert.equal(page.fields.bed_id.options[1].value, '4');
    assert.equal(page.submit.disabled, false);
});

test('out of order availability responses cannot restore stale room and bed choices', async () => {
    const older = deferred(), newer = deferred(); let reads = 0;
    const page = screen(async url => {
        if (!url.includes('availability')) return response(context());
        if (++reads === 1) return response([{ id: 1, label: 'Initial room', beds: [] }]);
        return reads === 2 ? older.promise : newer.promise;
    });
    await page.open.listeners.click();
    page.fields.department_id.value = '5'; page.fields.department_id.listeners.change();
    page.fields.admission_date.value = '2026-12-07T12:00:00';
    const first = page.fields.admission_date.listeners.change();
    page.fields.admission_date.value = '2026-12-08T11:00:00';
    const second = page.fields.admission_date.listeners.change();
    newer.resolve(response([{ id: 3, label: 'Correct room', beds: [] }])); await second;
    older.resolve(response([{ id: 2, label: 'Stale room', beds: [] }])); await first;
    assert.deepEqual(page.fields.room_id.options.map(item => item.value), ['', '3']);
    assert.equal(page.submit.disabled, false);
});

test('no eligible beds or failed availability blocks submission with a useful message', async () => {
    const page = screen(async url => response(url.includes('availability') ? [] : context()));
    await page.open.listeners.click();
    assert.equal(page.submit.disabled, true);
    assert.match(page.status.textContent, /No eligible room/);
    await page.form.listeners.submit({ preventDefault() {} });
    assert.equal(page.calls.filter(call => call.init?.method === 'POST').length, 0);
});

test('duplicate submit is blocked and a retry retains its transaction key after a server rejection', async () => {
    const write = deferred(); let posts = 0;
    const page = screen(async (url, init) => {
        if (init.method === 'POST') return ++posts === 1 ? write.promise : response({ message: 'Saved' });
        return response(url.includes('availability') ? [{ id: 1, label: 'Room', beds: [] }] : context());
    });
    await page.open.listeners.click();
    page.fields.department_id.value = '5'; page.fields.department_id.listeners.change();
    const event = { preventDefault() {} };
    const first = page.form.listeners.submit(event);
    await page.form.listeners.submit(event);
    assert.equal(posts, 1); assert.equal(page.close.disabled, true);
    write.resolve(response({ message: 'Bed no longer available' }, false)); await first;
    assert.match(page.errors.textContent, /Bed no longer available/);
    assert.equal(page.dialog.open, true); assert.equal(page.close.disabled, false);
    await page.form.listeners.submit(event);
    const postedKeys = page.calls.filter(call => call.init?.method === 'POST').map(call => call.init.body.data.request_key);
    assert.deepEqual(postedKeys, ['one-transaction-key', 'one-transaction-key']);
    assert.deepEqual(page.navigations, ['/inpatient/current']);
});

 test('directory Admission event opens and submits for the clicked patient, with secondary doctor optional', async () => {
    const page = screen(async (url, init) => response(init.method === 'POST' ? {message:'Saved'} : url.includes('availability') ? [{id:3,label:'Room',beds:[{id:4,label:'Bed'}]}] : context()), '', true);
    await page.documentListeners['hospital:admit-patient']({detail:{patientId:42}});
    assert.match(page.calls[0].url, /patients\/42\/inpatient-admission/);
    assert.equal(page.fields.secondary_doctor_id.value, '');
    assert.equal(page.fields.secondary_doctor_id.options[0].label, 'None');
    page.fields.department_id.value='5';page.fields.department_id.listeners.change();
    page.fields.secondary_doctor_id.value='2';
    await page.form.listeners.submit({preventDefault(){}});
    const saved=page.calls.find(call=>call.init.method==='POST');
    assert.equal(saved.url,'/patients/42/inpatient-admission');
    assert.equal(saved.init.body.data.secondary_doctor_id,'2');
 });
 test('invalid directory patient identifiers cannot open or submit an admission', async () => {
    const page=screen(async()=>response(context()),'',true);
    await page.documentListeners['hospital:admit-patient']({detail:{patientId:'../wrong'}});
    assert.equal(page.calls.length,0);
    assert.equal(page.dialog.open,false);
    assert.match(page.message.textContent,/Select a patient/);
 });

test('no referral opens the direct form with editable reason and routine priority', async () => {
    const data=context();data.referrals=[];data.selected_referral_id=null;
    const page=screen(async(url,init)=>response(init.method==='POST'?{message:'Saved'}:url.includes('availability')?[{id:1,label:'Room',beds:[]}]:data),'',true);
    await page.documentListeners['hospital:admit-patient']({detail:{patientId:42}});
    assert.equal(page.dialog.open,true);
    assert.equal(page.fields.clinical_note_id.value,'');
    assert.equal(page.details['[data-referral-reason]'].readOnly,false);
    assert.equal(page.details['[data-referral-priority]'].value,'routine');
    assert.equal(page.fields.admission_type.value,'direct');
    page.fields.department_id.value='5';page.fields.department_id.listeners.change();
    page.fields.admission_reason.value='Authorized direct admission';page.fields.priority.value='routine';
    await page.form.listeners.submit({preventDefault(){}});
    const saved=page.calls.find(x=>x.init.method==='POST');
    assert.equal(saved.init.body.data.admission_type,'direct');
    assert.equal(saved.init.body.data.clinical_note_id,'');
    assert.equal(saved.init.body.data.admission_reason,'Authorized direct admission');
});

test('department changes filter doctors clear unrelated choices and block departments without doctors', async () => {
 const data=context();data.doctors.push({id:3,label:'Other Doctor',department_id:6},{id:4,label:'Second Surgery Doctor',department_id:5});
 data.departments.push({id:6,label:'Other Department'},{id:7,label:'No Doctors'});
 const page=screen(async url=>response(url.includes('availability')?[{id:1,label:'Room',beds:[]}]:data));
 await page.open.listeners.click();
 assert.equal(page.fields.attending_doctor_id.disabled,true);
 assert.equal(page.submit.disabled,true);
 page.fields.department_id.value='5';page.fields.department_id.listeners.change();
 assert.deepEqual(page.fields.attending_doctor_id.options.map(x=>x.value),['','2','4']);
 page.fields.attending_doctor_id.value='2';page.fields.attending_doctor_id.listeners.change();
 assert.deepEqual(page.fields.secondary_doctor_id.options.map(x=>x.value),['','4']);
 page.fields.secondary_doctor_id.value='4';
 page.fields.department_id.value='6';page.fields.department_id.listeners.change();
 assert.equal(page.fields.attending_doctor_id.value,'');assert.equal(page.fields.secondary_doctor_id.value,'');
 assert.deepEqual(page.fields.attending_doctor_id.options.map(x=>x.value),['','3']);
 page.fields.department_id.value='7';page.fields.department_id.listeners.change();
 assert.equal(page.fields.attending_doctor_id.disabled,true);assert.equal(page.submit.disabled,true);
});
test('referral suggested doctor from another department is not automatically selected', async () => {
 const data=context();data.referrals[0].attending_doctor_id=99;data.selected_referral_id=8;
 const page=screen(async url=>response(url.includes('availability')?[{id:1,label:'Room',beds:[]}]:data));
 await page.open.listeners.click();
 assert.equal(page.fields.department_id.value,'5');assert.equal(page.fields.attending_doctor_id.value,'');
 assert.deepEqual(page.fields.attending_doctor_id.options.map(x=>x.value),['','2']);
});

const settle = () => new Promise(resolve => setImmediate(resolve));
const mappedRoom = () => ({id:1,label:'Room 101',number:'101',name:'Ward room',code:'R101',type:'shared',exclusive:false,base_rate:'10.00',billing_basis:'per_bed',beds:[{id:4,label:'1 · R101-B1'}]});

test('dedicated page initializes patient context and a bed tile selects the same form allocation', async () => {
    const page=screen(async url=>response(url.includes('availability')?[mappedRoom()]:context()),'',false,true);
    await settle();
    assert.equal(page.dialog.open,false);
    assert.equal(page.details['[data-admission-fields]'].disabled,false);
    assert.equal(page.details['[data-patient-age]'].textContent,'30 Y / Female');
    assert.equal(page.fields.request_key.value,'one-transaction-key');
    page.details['[data-open-bed-map]'].listeners.click();await settle();
    assert.equal(page.bedMap.open,true);
    const tile=page.bedMapFields['[data-bed-rooms]'].children[0].children[2].children[0];
    assert.equal(tile.children[0].textContent,'Bed 1 · R101-B1');
    tile.listeners.click();
    assert.equal(page.bedMap.open,false);assert.equal(page.fields.room_id.value,'1');assert.equal(page.fields.bed_id.value,'4');
    assert.equal(page.details['[data-selected-bed]'].textContent,'Room 101 / Bed 1 · R101-B1');
    page.fields.department_id.value='5';page.fields.department_id.listeners.change();
    await page.form.listeners.submit({preventDefault(){}});
    assert.match(page.errors.textContent,/primary doctor/);
    page.fields.attending_doctor_id.value='2';page.fields.attending_doctor_id.listeners.change();
    await page.form.listeners.submit({preventDefault(){}});
    const posted=page.calls.find(call=>call.init.method==='POST');
    assert.equal(posted.init.body.data.bed_id,'4');
    assert.equal(posted.init.body.data.request_key,'one-transaction-key');
});

test('bed search and refreshed unavailable beds never leave a stale selection usable', async () => {
    let available=true;
    const page=screen(async url=>response(url.includes('availability')?(available?[mappedRoom()]:[]):context()),'',false,true);
    await settle();
    page.bedMapFields['[data-bed-search]'].value='no such bed';page.bedMapFields['[data-bed-search]'].listeners.input();
    assert.match(page.bedMapFields['[data-bed-rooms]'].children[0].textContent,/No rooms or beds match/);
    page.bedMapFields['[data-bed-search]'].value='';page.bedMapFields['[data-bed-search]'].listeners.input();
    page.bedMapFields['[data-bed-rooms]'].children[0].children[2].children[0].listeners.click();
    available=false;
    await page.fields.admission_date.listeners.change();
    assert.equal(page.fields.room_id.value,'');assert.equal(page.fields.bed_id.value,'');assert.equal(page.submit.disabled,true);
    assert.match(page.details['[data-selected-bed]'].textContent,/No bed selected/);
    assert.match(page.bedMapFields['[data-bed-rooms]'].children[0].textContent,/No eligible room/);
});

test('third consultant follows department and excludes primary and secondary while conditional fields toggle', async () => {
    const data=context();data.doctors.push({id:3,label:'Second',department_id:5},{id:4,label:'Third',department_id:5},{id:9,label:'Other',department_id:6});
    const page=screen(async url=>response(url.includes('availability')?[mappedRoom()]:data),'',false,true);await settle();
    page.fields.department_id.value='5';page.fields.department_id.listeners.change();
    page.fields.attending_doctor_id.value='2';page.fields.attending_doctor_id.listeners.change();
    page.fields.secondary_doctor_id.value='3';page.fields.secondary_doctor_id.listeners.change();
    assert.deepEqual(page.details['[data-third-doctor]'].options.map(item=>item.value),['','4']);
    page.details['[data-third-doctor]'].value='4';page.fields.department_id.value='6';page.fields.department_id.listeners.change();
    assert.equal(page.details['[data-third-doctor]'].value,'');
    page.emergency.value='1';page.emergency.listeners.change();
    assert.equal(page.dependentEmergency.disabled,false);assert.equal(page.dependentEmergency.hidden,false);assert.equal(page.contactInput.required,true);
    page.emergency.value='0';page.emergency.listeners.change();
    assert.equal(page.dependentEmergency.disabled,true);assert.equal(page.contactInput.required,false);
    page.mlc.value='1';page.mlc.listeners.change();assert.equal(page.dependentMlc.hidden,false);
});

test('separate admission date and time preserve hospital-local values for availability and submission', async () => {
    const page=screen(async url=>response(url.includes('availability')?[mappedRoom()]:context()),'',false,true);await settle();
    assert.equal(page.details['[data-admission-day]'].value,'2026-12-08');
    assert.equal(page.details['[data-admission-time]'].value,'12:00:00');
    page.details['[data-admission-day]'].value='2026-12-07';
    page.details['[data-admission-time]'].value='23:15:10';
    await page.details['[data-admission-time]'].listeners.change();
    assert.equal(page.fields.admission_date.value,'2026-12-07T23:15:10');
    assert.match(page.calls.at(-1).url,/assignment_date=2026-12-07T23%3A15%3A10/);
});

test('company controls stay consistent and receipt collection is unavailable without posting permission', async () => {
    const data=context();data.payment.can_collect=false;
    const page=screen(async url=>response(url.includes('availability')?[mappedRoom()]:data),'',false,true);await settle();
    assert.equal(page.details['[data-deposit-amount]'].disabled,true);
    assert.equal(page.details['[data-deposit-account]'].disabled,true);
    assert.match(page.details['[data-deposit-status]'].textContent,/posting permission/);
    page.details['[data-billing-category]'].value='company';page.details['[data-billing-category]'].listeners.change();
    assert.equal(page.company.value,'1');assert.equal(page.dependentCompany.disabled,false);
    page.details['[data-patient-percentage]'].value='20.25';page.details['[data-patient-percentage]'].listeners.input();
    assert.equal(page.details['[data-company-percentage]'].value,'79.75');
    page.company.value='0';page.company.listeners.change();
    assert.equal(page.details['[data-billing-category]'].value,'self_pay');assert.equal(page.dependentCompany.disabled,true);
});
