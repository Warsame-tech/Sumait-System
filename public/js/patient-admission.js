(() => {
    'use strict';
    const dialog = document.getElementById('patientAdmission');
    if (!dialog) return;
    const page = dialog.dataset.page === 'true';
    const bedMap = page ? document.getElementById('admissionBedMap') : null;
    const form = dialog.querySelector('form'), fields = form.elements;
    const errors = form.querySelector('[data-form-errors]');
    const message = document.querySelector('[data-patient-admission-message]');
    const availabilityStatus = form.querySelector('[data-availability-status]');
    const submit = form.querySelector('[type=submit]');
    const admissionDay = form.querySelector('[data-admission-day]');
    const admissionTime = form.querySelector('[data-admission-time]');
    let activeStoreUrl;
    let context, rooms = [], loading = false, saving = false, availabilitySequence = 0, availabilityPending = false;
    const options = (select, items, placeholder) => {
        select.replaceChildren(new Option(placeholder, ''));
        items.forEach(item => select.add(new Option(item.label, String(item.id))));
    };
    const setValue = (select, value) => { select.value = String(value ?? ''); };
    const departmentDoctors = () => fields.department_id.value
        ? (context?.doctors || []).filter(doctor => String(doctor.department_id) === fields.department_id.value) : [];
    const updateSubmit = () => { submit.disabled = saving || loading || availabilityPending || !rooms.length || !departmentDoctors().length; };
    const thirdDoctor = form.querySelector('[data-third-doctor]');
    const saveStatus = form.querySelector('[data-save-status]');
    const billingRoom = form.querySelector('[data-billing-room]');
    const referredBy = form.querySelector('[data-referred-by]');
    const billingCategory = form.querySelector('[data-billing-category]');
    function thirdDoctors() {
        if (!thirdDoctor) return;
        const previous = thirdDoctor.value;
        const doctors = departmentDoctors().filter(doctor => ![fields.attending_doctor_id.value, fields.secondary_doctor_id.value].includes(String(doctor.id)));
        options(thirdDoctor, doctors, 'None');
        if (doctors.some(doctor => String(doctor.id) === previous)) setValue(thirdDoctor, previous);
        thirdDoctor.disabled = !fields.department_id.value;
    }
    function secondaryDoctors() {
        const previous = fields.secondary_doctor_id.value;
        const doctors = departmentDoctors().filter(doctor => String(doctor.id) !== fields.attending_doctor_id.value);
        options(fields.secondary_doctor_id, doctors, 'None');
        if (doctors.some(doctor => String(doctor.id) === previous)) setValue(fields.secondary_doctor_id, previous);
        fields.secondary_doctor_id.disabled = !fields.department_id.value;
        thirdDoctors();
    }
    function departmentChanged(primaryId = fields.attending_doctor_id.value) {
        const doctors = departmentDoctors();
        options(fields.attending_doctor_id, doctors, !fields.department_id.value ? 'Select department first' : doctors.length ? 'Select primary doctor' : 'No active doctors in this department');
        fields.attending_doctor_id.disabled = !fields.department_id.value || !doctors.length;
        if (doctors.some(doctor => String(doctor.id) === String(primaryId))) setValue(fields.attending_doctor_id, primaryId);
        secondaryDoctors();
        const status = form.querySelector('[data-doctor-status]');
        if (status) status.textContent = fields.department_id.value && !doctors.length ? 'No active doctors are assigned to this department. Update the doctor’s Employee department or select another department.' : '';
        updateSubmit();
    }
    async function request(url, init = {}) {
        const response = await fetch(url, { ...init, headers: {
            Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
        } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(response.status >= 500 ? 'The request could not be completed. Please try again.'
            : [...new Set([data.message, ...Object.values(data.errors || {}).flat()].filter(Boolean))].join('\n') || 'Request failed. Refresh and try again.');
        return data;
    }
    function referralChanged() {
        const referral = context.referrals.find(item => String(item.id) === fields.clinical_note_id.value);
        const reason = form.querySelector('[data-referral-reason]');
        reason.value = referral?.reason || '';
        reason.readOnly = !!referral;
        form.querySelector('[data-referring-doctor]').textContent = referral?.referring_doctor || 'Not applicable — direct admission';
        if (referredBy) { referredBy.value = referral?.referring_doctor || ''; referredBy.readOnly = !!referral; }
        form.querySelector('[data-referral-priority]').value = referral?.priority || 'routine';
        setValue(fields.department_id, referral?.department_id);
        fields.secondary_doctor_id.value = '';
        departmentChanged(referral?.attending_doctor_id);
        fields.admission_date.min = referral?.created_at_local || '';
        if (admissionDay) admissionDay.min = (referral?.created_at_local || '').split('T')[0];
        fields.admission_type.value = referral ? 'referral' : 'direct';
    }
    async function loadAvailability() {
        const sequence = ++availabilitySequence;
        availabilityPending = true;
        const previousRoom = fields.room_id.value, previousBed = fields.bed_id.value;
        rooms = [];
        options(fields.room_id, [], 'Checking availability…');
        options(fields.bed_id, [], 'Select room first');
        availabilityStatus.textContent = 'Checking available rooms and beds…';
        submit.disabled = true;
        updateAllocation(); renderBedMap();
        try {
            const url = new URL(dialog.dataset.availabilityUrl, window.location.href);
            if (fields.admission_date.value) url.searchParams.set('assignment_date', fields.admission_date.value);
            const data = await request(url);
            if (sequence !== availabilitySequence) return;
            rooms = data;
            options(fields.room_id, rooms, rooms.length ? 'Select room' : 'No available rooms or beds');
            const previous = rooms.find(room => String(room.id) === previousRoom);
            if (previous) {
                setValue(fields.room_id, previousRoom);
                options(fields.bed_id, previous.beds, 'Select available bed');
                if (previous.beds.some(bed => String(bed.id) === previousBed)) setValue(fields.bed_id, previousBed);
            }
            availabilityStatus.textContent = rooms.length ? '' : 'No eligible room has an available bed for this admission time. Check Rooms & Beds and charging policy dates.';
        } catch (error) {
            if (sequence !== availabilitySequence) return;
            options(fields.room_id, [], 'Availability could not be loaded');
            availabilityStatus.textContent = error.message;
        } finally {
            if (sequence === availabilitySequence) { availabilityPending = false; updateAllocation(); renderBedMap(); updateSubmit(); }
        }
    }
    async function openAdmission(patientId) {
        if (loading || saving || (!page && dialog.open)) return;
        loading = true;
        const buttons = [...document.querySelectorAll('[data-patient-admission-open]')];
        buttons.forEach(button => { button.disabled = true; });
        message.hidden = true;
        try {
            const id = typeof patientId === 'string' || typeof patientId === 'number' ? String(patientId) : '';
            if (dialog.dataset.contextUrl.includes('__patient__') && !/^[1-9]\d*$/.test(id)) throw new Error('Select a patient from the directory.');
            const url = new URL(dialog.dataset.contextUrl.replace('__patient__', encodeURIComponent(id)), window.location.href);
            const referralId = new URLSearchParams(window.location.search).get('referral_id');
            if (referralId) url.searchParams.set('referral_id', referralId);
            // Admission permission and active-patient checks are enforced server-side; a referral is optional.
            context = await request(url);
            activeStoreUrl = dialog.dataset.storeUrl.replace('__patient__', encodeURIComponent(id));
            form.reset(); errors.hidden = true;
            fields.request_key.value = context.request_key;
            fields.admission_date.value = context.now_local;
            fields.admission_date.max = context.now_local;
            if (admissionDay && admissionTime) {
                [admissionDay.value, admissionTime.value] = context.now_local.split('T');
                admissionDay.max = admissionDay.value;
            }
            form.querySelector('[data-patient-uhid]').textContent = context.patient.uhid;
            form.querySelector('[data-patient-name]').textContent = context.patient.name;
            if (page) {
                form.querySelector('[data-patient-age]').textContent = context.patient.age_gender;
                form.querySelector('[data-patient-address]').textContent = context.patient.address;
                options(form.querySelector('[data-rmo]'), context.doctors, 'None');
                options(form.querySelector('[data-supervisor]'), context.staff, 'None');
                options(form.querySelector('[data-nurse]'), context.staff, 'None');
                const diagnoses = form.querySelector('[data-diagnoses]');
                diagnoses.replaceChildren();
                context.diagnoses.forEach(item => diagnoses.add(new Option(item.label, String(item.id))));
                form.querySelector('[data-admission-fields]').disabled = false;
                if (saveStatus) saveStatus.textContent = 'Select the care team and an available bed.';
                toggleSections();
                if (billingRoom) {
                    options(billingRoom, context.can_override_billing ? context.billing_rooms : [], 'Same as allocated room');
                    billingRoom.disabled = !context.can_override_billing;
                }
                initializePayment();
                const authorized = form.querySelector('[data-authorized-by]');
                if (authorized) authorized.textContent = context.authorized_by;
            }
            options(fields.clinical_note_id, context.referrals, 'Direct admission — no referral');
            options(fields.department_id, context.departments, 'Select department');
            setValue(fields.clinical_note_id, context.selected_referral_id);
            referralChanged();
            if (!page) dialog.showModal();
            await loadAvailability();
        } catch (error) {
            message.textContent = error.message; message.hidden = false;
            message.scrollIntoView({ block: 'center' });
        } finally {
            loading = false;
            updateSubmit();
            buttons.forEach(button => { button.disabled = false; });
        }
    }
    document.addEventListener('hospital:admit-patient', event => openAdmission(event.detail?.patientId));
    document.querySelectorAll('[data-patient-admission-open]').forEach(button => button.addEventListener('click', openAdmission));
    dialog.querySelectorAll('[data-admission-close]').forEach(button => button.addEventListener('click', () => { if (!saving) dialog.close(); }));
    dialog.addEventListener('cancel', event => { if (saving) event.preventDefault(); });
    fields.clinical_note_id.addEventListener('change', referralChanged);
    fields.department_id.addEventListener('change', () => departmentChanged());
    fields.attending_doctor_id.addEventListener('change', secondaryDoctors);
    fields.secondary_doctor_id.addEventListener('change', thirdDoctors);
    fields.admission_date.addEventListener('change', loadAvailability);
    async function admissionTimeChanged() {
        // These are hospital-local calendar values. Do not convert using the browser timezone.
        fields.admission_date.value = admissionDay.value && admissionTime.value ? `${admissionDay.value}T${admissionTime.value}` : '';
        await loadAvailability();
    }
    admissionDay?.addEventListener('change', admissionTimeChanged);
    admissionTime?.addEventListener('change', admissionTimeChanged);
    form.querySelector('[data-refresh-availability]')?.addEventListener('click', loadAvailability);
    fields.room_id.addEventListener('change', () => {
        const room = rooms.find(item => String(item.id) === fields.room_id.value);
        options(fields.bed_id, room?.beds || [], 'Select available bed');
        updateAllocation(); renderBedMap();
    });
    fields.bed_id.addEventListener('change', () => { updateAllocation(); renderBedMap(); });
    function updateAllocation() {
        const output = form.querySelector('[data-selected-bed]');
        if (!output) return;
        const room = rooms.find(item => String(item.id) === fields.room_id.value);
        const bed = room?.beds.find(item => String(item.id) === fields.bed_id.value);
        output.textContent = bed ? `Room ${room.number || room.label} / Bed ${bed.label}` : 'No bed selected';
        if (billingRoom) billingOverrideChanged();
    }
    let bedCategory = '';
    function node(tag, text, className) {
        const element = document.createElement(tag);
        if (text !== undefined) element.textContent = text;
        if (className) element.className = className;
        return element;
    }
    function renderBedMap() {
        if (!bedMap) return;
        const categories = bedMap.querySelector('[data-bed-categories]');
        const container = bedMap.querySelector('[data-bed-rooms]');
        const search = bedMap.querySelector('[data-bed-search]').value.trim().toLowerCase();
        const types = [...new Set(rooms.map(room => room.type))];
        if (bedCategory && !types.includes(bedCategory)) bedCategory = '';
        categories.replaceChildren(); container.replaceChildren();
        ['', ...types].forEach(type => {
            const available = rooms.filter(room => !type || room.type === type).reduce((total, room) => total + room.beds.length, 0);
            const button = node('button', `${type ? type.charAt(0).toUpperCase() + type.slice(1) : 'All rooms'} · ${available}`);
            button.type = 'button'; button.setAttribute('aria-pressed', String(bedCategory === type));
            button.addEventListener('click', () => { bedCategory = type; renderBedMap(); }); categories.append(button);
        });
        rooms.filter(room => !bedCategory || room.type === bedCategory).forEach(room => {
            const roomMatches = `${room.number} ${room.name || ''} ${room.code}`.toLowerCase().includes(search);
            const beds = room.beds.filter(bed => roomMatches || bed.label.toLowerCase().includes(search));
            if (!beds.length) return;
            const card = node('section', undefined, 'admission-bed-room');
            card.append(node('h3', `Room ${room.number}${room.name ? ' · ' + room.name : ''}`));
            card.append(node('p', `${room.type} · ${room.beds.length} available${room.exclusive ? ' · Exclusive occupancy' : ''} · USD ${room.base_rate} / ${room.billing_basis.replaceAll('_', ' ')}`));
            const tiles = node('div', undefined, 'admission-bed-tiles');
            beds.forEach(bed => {
                const button = node('button'); button.type = 'button';
                button.setAttribute('aria-pressed', String(String(room.id) === fields.room_id.value && String(bed.id) === fields.bed_id.value));
                button.append(node('strong', `Bed ${bed.label}`), node('small', 'Available'));
                button.addEventListener('click', () => {
                    setValue(fields.room_id, room.id); options(fields.bed_id, room.beds, 'Select available bed'); setValue(fields.bed_id, bed.id);
                    updateAllocation(); renderBedMap(); bedMap.close();
                }); tiles.append(button);
            }); card.append(tiles); container.append(card);
        });
        if (!container.children.length) container.append(node('p', availabilityPending ? 'Checking available rooms and beds…' : rooms.length ? 'No rooms or beds match your search.' : availabilityStatus.textContent || 'No eligible beds available. Refresh availability or check Rooms & Beds.', 'ipd-muted'));
    }
    function toggleSections() {
        if (!page) return;
        form.querySelectorAll('[data-toggle-section]').forEach(select => {
            const section = form.querySelector(`[data-dependent-section="${select.dataset.toggleSection}"]`);
            const enabled = select.value === '1'; section.disabled = !enabled; section.hidden = !enabled;
            section.querySelectorAll('[data-required]').forEach(input => { input.required = enabled; });
            if (select.dataset.toggleSection === 'company' && billingCategory) billingCategory.value = enabled ? 'company' : 'self_pay';
        });
    }
    function initializePayment() {
        const amount = form.querySelector('[data-deposit-amount]'), account = form.querySelector('[data-deposit-account]');
        if (!amount || !account) return;
        const payment = context.payment;
        options(account, payment.receipt_accounts, 'Select configured receipt account');
        const defaultAccount = payment.receipt_accounts.find(item => item.default);
        if (defaultAccount) setValue(account, defaultAccount.id);
        const ready = payment.can_collect && payment.deposit_account_configured && payment.receipt_accounts.length > 0;
        amount.disabled = !ready; account.disabled = !ready;
        form.querySelector('[data-deposit-status]').textContent = !payment.can_collect ? 'Deposit collection requires Accounting posting permission. Admission can be saved without a deposit.'
            : !payment.deposit_account_configured ? 'Configure Patient Advances and Deposits in Accounting Settings → Inpatient to collect deposits.'
            : !payment.receipt_accounts.length ? 'Configure an active Inpatient or General receipt account to collect deposits.'
            : 'Enter only the amount received now. A deposit receipt will be posted when the admission is saved.';
    }
    function billingOverrideChanged() {
        const override = !!billingRoom.value && billingRoom.value !== fields.room_id.value;
        form.querySelector('[data-billing-override]').hidden = !override;
        fields.billing_override_reason.required = override;
    }
    if (page) {
        form.querySelectorAll('[data-toggle-section]').forEach(select => select.addEventListener('change', toggleSections));
        form.querySelector('[data-open-bed-map]').addEventListener('click', () => { bedMap.showModal(); loadAvailability(); });
        bedMap.querySelectorAll('[data-bed-map-close]').forEach(button => button.addEventListener('click', () => bedMap.close()));
        bedMap.querySelector('[data-bed-search]').addEventListener('input', renderBedMap);
        billingRoom?.addEventListener('change', billingOverrideChanged);
        billingCategory?.addEventListener('change', () => {
            const company = form.querySelector('[data-toggle-section="company"]');
            company.value = billingCategory.value === 'company' ? '1' : '0'; toggleSections();
        });
        const patientPercent = form.querySelector('[data-patient-percentage]'), companyPercent = form.querySelector('[data-company-percentage]');
        const percentChange = (from, to) => { const value = Number(from.value); if (from.value !== '' && Number.isFinite(value) && value >= 0 && value <= 100) to.value = ((10000 - Math.round(value * 100)) / 100).toFixed(2); };
        patientPercent?.addEventListener('input', () => percentChange(patientPercent, companyPercent));
        companyPercent?.addEventListener('input', () => percentChange(companyPercent, patientPercent));
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving || submit.disabled) return;
        if (page && (!fields.attending_doctor_id.value || !fields.bed_id.value || !fields.room_id.value)) {
            errors.textContent = 'Select a primary doctor, room and available bed.'; errors.hidden = false; errors.scrollIntoView({ block: 'center' }); return;
        }
        saving = true; submit.disabled = true; errors.hidden = true;
        if (saveStatus) saveStatus.textContent = 'Creating admission…';
        dialog.querySelectorAll('[data-admission-close]').forEach(button => { button.disabled = true; });
        try {
            await request(activeStoreUrl, { method: 'POST', body: new FormData(form) });
            window.location.assign(context.redirect_url);
        } catch (error) {
            errors.textContent = error.message; errors.hidden = false;
            errors.scrollIntoView({ block: 'nearest' });
            if (saveStatus) saveStatus.textContent = 'Admission was not completed. Review the message and retry.';
        } finally {
            saving = false; updateSubmit();
            dialog.querySelectorAll('[data-admission-close]').forEach(button => { button.disabled = false; });
        }
    });
    if (page) openAdmission(dialog.dataset.patientId);
})();
