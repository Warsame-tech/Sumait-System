// Service Request window (Nursing Service Requests page, patient chart and Doctor Dashboard).
(() => {
    'use strict';
    const dialog = document.getElementById('nsServiceRequest');
    if (!dialog) return;
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const kindSelect = $('nsSrKind'), station = $('nsSrStation'), search = $('nsSrSearch'), results = $('nsSrResults');
    const list = $('nsSrList'), empty = $('nsSrEmpty'), submit = $('nsSrSubmit'), doctor = $('nsSrDoctor'), message = $('nsSrMessage');
    const labels = Object.fromEntries([...kindSelect.options].filter((o) => o.value).map((o) => [o.value, o.textContent]));
    const selected = new Map();
    let panel = null, requestKey = '', changed = false, timer = 0, controller = null, busy = false;

    // Works on plain-http LAN addresses too, where crypto.randomUUID is unavailable.
    const uuid = () => {
        const b = crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    };
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined && text !== null) n.textContent = text; return n; };
    const money = (v) => (v === null || v === undefined || v === '' ? '' : '$' + Number(v).toFixed(2));
    const say = (text, kind = '') => { message.textContent = text || ''; message.dataset.kind = kind; };
    const json = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.body ? { 'Content-Type': 'application/json' } : {}), ...(options.headers || {}) } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'The request could not be completed.'));
        return data;
    };

    const refreshState = () => {
        empty.hidden = selected.size > 0;
        $('nsSrMedNote').hidden = ![...selected.values()].some((row) => row.kind === 'prescription');
        submit.disabled = busy || !selected.size || !panel?.can_create || !doctor.value;
    };

    const field = (parent, label, key, row, type = 'text', required = false) => {
        const wrap = el('label', 'ns-sr-field', label);
        const input = el('input'); input.type = type; input.required = required;
        if (type === 'number') { input.step = 'any'; input.min = '0.001'; } else input.maxLength = key === 'notes' ? 2000 : 1000;
        input.addEventListener('input', () => { row[key] = input.value; });
        wrap.append(input); parent.append(wrap); return input;
    };

    const addService = (item, kind) => {
        const key = kind + ':' + item.id;
        if (selected.has(key)) { say('This service is already in the list.', 'warn'); return; }
        const row = { kind, id: item.id, notes: '' };
        if (kind === 'prescription') Object.assign(row, { store_id: station.value, quantity: '', days: '', dose: '', dose_unit: '', instructions: '' });
        selected.set(key, row);
        const card = el('article', 'ns-sr-line');
        const head = el('header');
        const title = el('div'); title.append(el('span', 'ns-sr-badge', labels[kind]), el('strong', '', item.text));
        if (item.price) title.append(el('small', 'ns-sr-price', money(item.price)));
        if (kind === 'prescription') title.append(el('small', '', [station.options[station.selectedIndex]?.textContent, item.available !== undefined ? 'Available: ' + item.available + ' ' + (item.unit || '') : ''].filter(Boolean).join(' · ')));
        const remove = el('button', 'ns-sr-remove', '×'); remove.type = 'button'; remove.setAttribute('aria-label', 'Remove ' + item.text);
        remove.addEventListener('click', () => { selected.delete(key); card.remove(); refreshState(); });
        head.append(title, remove); card.append(head);
        if (kind === 'prescription') {
            const grid = el('div', 'ns-sr-grid'); card.append(grid);
            field(grid, 'Quantity', 'quantity', row, 'number', true);
            field(grid, 'Days', 'days', row, 'number', true);
            field(grid, 'Dose (optional)', 'dose', row, 'number');
            field(grid, 'Dose unit (optional)', 'dose_unit', row);
            field(card, 'Instructions', 'instructions', row, 'text', true);
        }
        field(card, 'Notes (optional)', 'notes', row);
        list.append(card);
        results.hidden = true; search.value = '';
        say('');
        refreshState();
    };

    const loadCatalog = async () => {
        const kind = kindSelect.value;
        if (!panel) return;
        if (!kind) { results.hidden = false; results.replaceChildren(el('p', 'ns-sr-hint', 'Select a service type first.')); return; }
        if (kind === 'prescription' && !station.value) { results.hidden = false; results.replaceChildren(el('p', 'ns-sr-hint', 'Select the pharmacy station first.')); return; }
        controller?.abort(); controller = new AbortController();
        const url = new URL(panel.urls.catalog, location.origin);
        url.searchParams.set('kind', kind); url.searchParams.set('search', search.value.trim());
        if (kind === 'prescription') url.searchParams.set('store_id', station.value);
        results.hidden = false; results.replaceChildren(el('p', 'ns-sr-hint', 'Searching…'));
        try {
            const rows = await json(url, { signal: controller.signal });
            results.replaceChildren();
            if (!rows.length) { results.append(el('p', 'ns-sr-hint', 'No active ' + labels[kind].toLowerCase() + ' found. Add it in Clinical Masters first.')); return; }
            rows.forEach((item) => {
                const button = el('button', 'ns-sr-result'); button.type = 'button'; button.setAttribute('role', 'option');
                button.append(el('span', '', item.text));
                const extra = kind === 'prescription' ? 'Stock ' + (item.available ?? 0) + ' · ' + money(item.selling_price) : money(item.price);
                if (extra) button.append(el('small', '', extra));
                button.addEventListener('click', () => addService(item, kind));
                results.append(button);
            });
        } catch (error) {
            if (error.name !== 'AbortError') results.replaceChildren(el('p', 'ns-sr-hint', error.message));
        }
    };

    const renderGroups = () => {
        panel.groups.forEach((group) => {
            const box = dialog.querySelector(`[data-group="${group.kind}"]`);
            if (!box) return;
            box.querySelector('.ns-sr-count').textContent = group.items.length;
            box.classList.toggle('ns-sr-has', group.items.length > 0);
            const holder = box.querySelector('.ns-sr-items'); holder.replaceChildren();
            if (!group.items.length) { holder.append(el('p', 'ns-sr-none', 'No ' + group.label.toLowerCase() + ' requested.')); return; }
            group.items.forEach((item) => {
                const row = el('article', 'ns-sr-item');
                const top = el('div', 'ns-sr-item-top');
                top.append(el('strong', '', item.text), el('span', 'ns-sr-status ns-sr-' + item.status, item.status.charAt(0).toUpperCase() + item.status.slice(1)));
                row.append(top);
                row.append(el('small', '', [item.requested_at + ' EAT', item.doctor, item.requested_by ? 'by ' + item.requested_by : '', money(item.price)].filter(Boolean).join(' · ')));
                if (item.prescription) row.append(el('small', '', item.prescription));
                if (item.notes) row.append(el('small', '', 'Notes: ' + item.notes));
                if (item.order) row.append(el('small', 'ns-sr-order', 'Order ' + item.order + ' · ' + item.order_status));
                if (item.reviewed) row.append(el('small', '', 'Reviewed: ' + item.reviewed + (item.review_reason ? ' · ' + item.review_reason : '')));
                if (item.review_url) {
                    const actions = el('div', 'ns-sr-actions');
                    const approve = el('button', 'ns-sr-primary ns-sr-small', 'Approve & Send'); approve.type = 'button';
                    const cancel = el('button', 'ns-sr-ghost ns-sr-small', 'Cancel'); cancel.type = 'button';
                    approve.addEventListener('click', () => review(item, 'approve'));
                    cancel.addEventListener('click', () => review(item, 'cancel'));
                    actions.append(approve, cancel); row.append(actions);
                }
                holder.append(row);
            });
        });
    };

    const review = async (item, decision) => {
        let reason = null;
        if (decision === 'cancel') {
            if (window.Swal) {
                const answer = await Swal.fire({ title: 'Cancel request?', input: 'text', inputLabel: 'Cancellation reason', inputAttributes: { maxlength: 2000 }, showCancelButton: true, confirmButtonText: 'Cancel Request', cancelButtonText: 'Back',
                    inputValidator: (v) => (!v || v.trim().length < 3 ? 'Enter at least 3 characters.' : undefined) });
                if (!answer.isConfirmed) return;
                reason = answer.value.trim();
            } else {
                reason = (prompt('Cancellation reason') || '').trim();
                if (reason.length < 3) return;
            }
        }
        try {
            const data = await json(item.review_url, { method: 'POST', body: JSON.stringify({ version: item.version, decision, reason }) });
            changed = true; say(decision === 'approve' ? 'Approved and sent.' : 'Request cancelled.', 'ok');
            await loadPanel(panel.admission.id, false);
            return data;
        } catch (error) { say(error.message, 'error'); }
    };

    const loadPanel = async (id, reset = true) => {
        const url = dialog.dataset.panel.replace(/\/0\/service-panel/, '/' + id + '/service-panel');
        panel = await json(url);
        dialog.querySelector('[data-sr-field="number"]').textContent = panel.admission.number;
        dialog.querySelector('[data-sr-field="patient"]').textContent = panel.admission.patient + ' · ' + panel.admission.uhid;
        dialog.querySelector('[data-sr-field="bed"]').textContent = panel.admission.bed;
        if (reset) {
            doctor.replaceChildren(...panel.doctors.map((d) => { const o = el('option', '', d.name); o.value = d.id; return o; }));
            if (!panel.doctors.length) { const o = el('option', '', 'No active assigned doctor'); o.value = ''; doctor.append(o); }
        }
        const editable = panel.can_create;
        [kindSelect, search, $('nsSrSearchButton'), doctor].forEach((n) => { n.disabled = !editable; });
        station.disabled = !editable || kindSelect.value !== 'prescription';
        dialog.classList.toggle('ns-sr-readonly', !editable);
        if (!editable) say(panel.admission.active ? 'You can view requests. Creating requests needs Create permission.' : 'This admission is closed. Requests are read only.');
        renderGroups();
        refreshState();
    };

    const open = async (id) => {
        selected.clear(); list.querySelectorAll('.ns-sr-line').forEach((n) => n.remove());
        kindSelect.value = ''; station.value = ''; station.disabled = true; search.value = ''; results.hidden = true;
        requestKey = uuid(); changed = false; say('Loading…');
        dialog.querySelectorAll('.ns-sr-group').forEach((g) => { g.open = false; });
        if (!dialog.open) dialog.showModal();
        try { await loadPanel(id); if (message.textContent === 'Loading…') say(''); }
        catch (error) { say(error.message, 'error'); }
    };

    const close = () => {
        dialog.close();
        if (changed && dialog.dataset.reloadOnChange === '1') location.reload();
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-service-request]');
        if (trigger) { event.preventDefault(); open(trigger.dataset.serviceRequest); return; }
        if (dialog.open && !event.target.closest('.ns-sr-search')) results.hidden = true;
    });
    dialog.querySelectorAll('[data-sr-close]').forEach((b) => b.addEventListener('click', close));
    dialog.addEventListener('cancel', (event) => { event.preventDefault(); close(); });

    kindSelect.addEventListener('change', () => {
        const kind = kindSelect.value;
        station.disabled = kind !== 'prescription';
        if (kind !== 'prescription') station.value = '';
        station.options[0].textContent = kind === 'prescription' ? 'Select station' : (kind ? 'No station needed' : 'Select station');
        // With a single pharmacy station there is nothing to choose: select it.
        if (kind === 'prescription' && station.options.length === 2) station.value = station.options[1].value;
        search.value = '';
        if (kind) { const g = dialog.querySelector(`[data-group="${kind}"]`); if (g) g.open = true; }
        loadCatalog();
    });
    station.addEventListener('change', loadCatalog);
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(loadCatalog, 300); });
    search.addEventListener('focus', () => { if (kindSelect.value) loadCatalog(); });
    search.addEventListener('keydown', (event) => { if (event.key === 'Enter') { event.preventDefault(); loadCatalog(); } });
    $('nsSrSearchButton').addEventListener('click', loadCatalog);
    doctor.addEventListener('change', refreshState);

    submit.addEventListener('click', async () => {
        if (!selected.size || busy) return;
        for (const row of selected.values()) {
            if (row.kind === 'prescription' && (!row.quantity || !row.days || !String(row.instructions).trim())) { say('Enter quantity, days and instructions for every pharmacy item.', 'error'); return; }
        }
        busy = true; refreshState(); say('Sending…');
        const items = [...selected.values()].map((row) => Object.fromEntries(Object.entries(row).filter(([, v]) => v !== '' && v !== null)));
        try {
            await json(panel.urls.store, { method: 'POST', body: JSON.stringify({ request_key: requestKey, doctor_id: doctor.value, items }) });
            changed = true; requestKey = uuid();
            selected.clear(); list.querySelectorAll('.ns-sr-line').forEach((n) => n.remove());
            await loadPanel(panel.admission.id, false);
            const count = items.length + (items.length === 1 ? ' service' : ' services');
            say(panel.auto_send ? count + ' sent to the service queues.' : count + ' requested. ' + (panel.can_approve ? 'Approve them on the right to send to the service queues.' : 'They now wait for approval.'), 'ok');
        } catch (error) { say(error.message, 'error'); }
        finally { busy = false; refreshState(); }
    });
})();
