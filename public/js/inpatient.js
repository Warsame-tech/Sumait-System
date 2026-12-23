(() => {
    const root = document.querySelector('[data-ipd-root]');
    if (!root) return;
    const base = root.dataset.ipdRoot;
    const $ = window.jQuery;
    let roomCache;
    const esc = value => { const span = document.createElement('span'); span.textContent = value ?? ''; return span.innerHTML; };
    const choose = (select, options, placeholder) => {
        select.replaceChildren(new Option(placeholder, ''));
        options.forEach(item => select.add(new Option(item.label, item.id)));
        if ($) $(select).trigger('change');
    };
    const enhance = parent => parent.querySelectorAll('[data-searchable]').forEach(select => {
        if ($?.fn.select2 && !$(select).hasClass('select2-hidden-accessible')) $(select).select2({ width: '100%', dropdownParent: $(select.closest('dialog') || root), placeholder: select.options[0]?.textContent });
    });
    enhance(root);
    async function request(url, options = {}) {
        const response = await fetch(url, { ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, ...options.headers } });
        const result = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(response.status >= 500 ? 'The request could not be completed. Please try again.' : [...new Set([result.message, ...Object.values(result.errors || {}).flat()].filter(Boolean))].join('\n') || 'Request failed. Refresh and try again.');
        return result;
    }
    function open(id, title) {
        document.querySelectorAll('.ipd-dialog[open]').forEach(dialog => dialog.close());
        const dialog = document.getElementById(id);
        const heading = dialog.querySelector('[data-dialog-title]');
        if (heading && title) heading.textContent = title;
        const form = dialog.querySelector('form');
        if (form) {
            form.reset();
            const errors = form.querySelector('[data-form-errors]'); errors.hidden = true; errors.textContent = '';
            form.querySelectorAll('button[type=submit]').forEach(button => { button.disabled = false; button.hidden = false; });
            const fieldset = form.querySelector('fieldset'); if (fieldset) fieldset.disabled = false;
            form.dataset.readonly = 'false';
        }
        dialog.showModal(); enhance(dialog); return dialog;
    }
    function fill(form, data) {
        form.querySelectorAll('[name]').forEach(input => {
            if (!Object.prototype.hasOwnProperty.call(data, input.name)) return;
            if (input.type === 'checkbox') input.checked = !!data[input.name];
            else if (!(input.type === 'hidden' && input.name === 'exclusive_occupancy')) input.value = data[input.name] ?? '';
            if (input.tagName === 'SELECT' && $) $(input).trigger('change');
        });
    }
    function setup(form, path, method = 'POST') { form.dataset.endpoint = base + path; form.dataset.method = method; }
    root.addEventListener('click', event => { if (event.target.closest('[data-close-dialog]')) event.target.closest('dialog').close(); });
    root.querySelectorAll('[data-ipd-form]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault(); if (form.dataset.busy === 'true' || form.dataset.readonly === 'true') return;
        form.dataset.busy = 'true'; const button = form.querySelector('button[type=submit]'); button.disabled = true;
        const errors = form.querySelector('[data-form-errors]'); errors.hidden = true;
        try {
            const body = new FormData(form); if (form.dataset.method === 'PUT') body.set('_method', 'PUT');
            const result = await request(form.dataset.endpoint, { method: 'POST', body });
            form.closest('dialog').close();
            await Swal.fire({ title: 'Saved', text: result.message, icon: 'success', confirmButtonColor: '#1b9f49' });
            window.location.reload();
        } catch (error) { errors.textContent = error.message; errors.hidden = false; errors.scrollIntoView({ block: 'nearest' }); }
        finally { form.dataset.busy = 'false'; button.disabled = false; }
    }));
    const roomForm = document.querySelector('#ipdRoom form');
    root.querySelector('[data-new-room]')?.addEventListener('click', () => { open('ipdRoom', 'Add Room'); setup(roomForm, '/rooms'); });
    roomForm?.querySelector('[data-room-type]').addEventListener('change', () => {
        if (roomForm.dataset.method === 'POST') {
            const vip = roomForm.elements.room_type.value === 'vip';
            roomForm.querySelector('[type=checkbox][name=exclusive_occupancy]').checked = vip;
            roomForm.elements.billing_basis.value = vip ? 'per_room' : 'per_bed';
        }
    });
    function rules(rows) {
        const body = document.querySelector('[data-policy-rules]'); body.replaceChildren();
        rows.forEach(row => {
            const tr = document.createElement('tr');
            tr.innerHTML = ['from_hour', 'to_hour', 'charge_percentage'].map(key => `<td><input type="number" min="0" ${key === 'charge_percentage' ? 'max="100"' : ''} step="0.001" data-rule="${key}" value="${esc(row[key] ?? '')}" required></td>`).join('') + '<td><button type="button" data-remove-rule>Remove</button></td>';
            body.append(tr);
        }); renumber();
    }
    function renumber() { root.querySelectorAll('[data-policy-rules] tr').forEach((tr, index) => tr.querySelectorAll('[data-rule]').forEach(input => input.name = `rules[${index}][${input.dataset.rule}]`)); }
    root.querySelector('[data-add-rule]')?.addEventListener('click', () => {
        const rows = [...root.querySelectorAll('[data-policy-rules] tr')].map(tr => Object.fromEntries([...tr.querySelectorAll('[data-rule]')].map(input => [input.dataset.rule, input.value])));
        rows.push({ from_hour: rows.at(-1)?.to_hour ?? 0, to_hour: '', charge_percentage: '' }); rules(rows);
    });
    root.addEventListener('click', event => { if (event.target.closest('[data-remove-rule]')) { event.target.closest('tr').remove(); renumber(); } });
    root.querySelector('[data-new-policy]')?.addEventListener('click', () => { const dialog = open('ipdPolicy', 'Add Charging Policy'); setup(dialog.querySelector('form'), '/policies'); rules([{ from_hour: 0 }]); });
    async function available(form, admissionId) {
        const rooms = await request(base + '/availability' + (admissionId ? '?admission_id=' + admissionId : ''));
        form._rooms = rooms;
        choose(form.querySelector('[data-assign-room]'), rooms, rooms.length ? 'Select room' : 'No assignable rooms or beds');
        choose(form.querySelector('[data-assign-bed]'), [], 'Select room first');
    }
    root.querySelectorAll('[data-assign-room]').forEach(select => {
        const change = () => { const form = select.closest('form'), room = form._rooms?.find(item => String(item.id) === select.value); choose(form.querySelector('[data-assign-bed]'), room?.beds || [], 'Select bed'); };
        if ($) $(select).on('change', change); else select.addEventListener('change', change);
    });
    function bedEditor(room, bed = null) {
        const dialog = open('ipdBed', bed ? 'Edit Bed' : 'Add Bed'), form = dialog.querySelector('form');
        setup(form, `/rooms/${room.id}/beds${bed ? '/' + bed.id : ''}`, bed ? 'PUT' : 'POST');
        dialog.querySelector('[data-bed-context]').textContent = `Room ${room.room_number} · Maximum ${room.maximum_beds} · Configured ${room.beds.length}`;
        if (bed) fill(form, bed);
    }
    root.addEventListener('click', async event => {
        const button = event.target.closest('button'); if (!button) return;
        try {
            if (button.hasAttribute('data-room-edit')) {
                const data = await request(base + '/rooms/' + button.dataset.roomEdit);
                open('ipdRoom', 'Edit Room'); setup(roomForm, '/rooms/' + data.room.id, 'PUT'); fill(roomForm, data.room);
            } else if (button.hasAttribute('data-room-view')) {
                const data = await request(base + '/rooms/' + button.dataset.roomView); roomCache = data.room;
                const room = data.room, dialog = open('ipdDetail', 'Room ' + room.room_number);
                const values = { Code: room.room_code, Name: room.room_name || '—', Type: room.room_type, 'Maximum Beds': room.maximum_beds, 'Configured Beds': room.beds.length, 'Remaining Slots': room.maximum_beds - room.beds.length,
                    'Physically Available Beds': room.beds.filter(bed => bed.status === 'available').length, 'Occupied Beds': room.beds.filter(bed => bed.status === 'occupied').length,
                    'Available to Assign': room.status !== 'active' || (room.exclusive_occupancy && room.beds.some(bed => bed.status === 'occupied')) ? 0 : room.beds.filter(bed => bed.status === 'available').length,
                    'Billing Basis': room.billing_basis.replaceAll('_', ' '), 'Base Rate': 'USD ' + room.base_rate, 'Charging Policy': room.policy?.name || 'Not configured', 'Exclusive Occupancy': room.exclusive_occupancy ? 'Yes' : 'No', Status: room.exclusive_occupancy && room.beds.some(bed => bed.status === 'occupied') ? 'Exclusive · In use' : room.status, Notes: room.notes || '—' };
                dialog.querySelector('[data-detail-body]').innerHTML = '<dl class="ipd-details">' + Object.entries(values).map(([key, value]) => `<div><dt>${esc(key)}</dt><dd>${esc(value)}</dd></div>`).join('') + '</dl><h3>Beds</h3>' + (data.can_create && room.status === 'active' && room.beds.length < room.maximum_beds ? '<button type="button" data-add-bed>Add Bed</button>' : '<p class="ipd-muted">' + (room.beds.length >= room.maximum_beds ? 'Room capacity reached.' : 'Activate this room to add beds.') + '</p>') + '<div class="ipd-scroll"><table class="ipd-table"><thead><tr><th>Bed Code</th><th>Bed Number</th><th>Status</th><th>Current Patient</th><th>Action</th></tr></thead><tbody>' + room.beds.map(bed => `<tr><td>${esc(bed.bed_code)}</td><td>${esc(bed.bed_number)}</td><td>${esc(bed.status)}</td><td>${esc(data.patients[bed.id] || (bed.status === 'occupied' ? 'Occupied' : '—'))}</td><td>${data.can_edit && bed.status !== 'occupied' ? `<button type="button" data-edit-bed="${bed.id}">Edit</button>` : ''}</td></tr>`).join('') + '</tbody></table></div>';
            } else if (button.hasAttribute('data-add-bed')) bedEditor(roomCache);
            else if (button.hasAttribute('data-edit-bed')) bedEditor(roomCache, roomCache.beds.find(bed => String(bed.id) === button.dataset.editBed));
            else if (button.hasAttribute('data-policy-edit') || button.hasAttribute('data-policy-view')) {
                const view = button.hasAttribute('data-policy-view'), id = button.dataset.policyEdit || button.dataset.policyView, data = await request(base + '/policies/' + id);
                const dialog = open('ipdPolicy', view ? 'View Charging Policy' : 'Edit Charging Policy'), form = dialog.querySelector('form');
                setup(form, '/policies/' + id, 'PUT'); fill(form, data); rules(data.rules); form.dataset.readonly = String(view);
                form.querySelector('fieldset').disabled = view; form.querySelector('button[type=submit]').hidden = view;
            } else if (button.hasAttribute('data-admission-view') || button.hasAttribute('data-transfer')) {
                const id = button.dataset.admissionView || button.dataset.transfer, data = await request(base + '/current/' + id);
                if (button.hasAttribute('data-transfer')) {
                    const dialog = open('ipdTransfer'), form = dialog.querySelector('form'); setup(form, '/current/' + id + '/transfer');
                    dialog.querySelector('[data-transfer-context]').textContent = `${data.admission.admission_number} — ${data.admission.patient}\nCurrent Room ${data.admission.room} / Bed ${data.admission.bed} · ${data.admission.room_type}\nAssigned since ${data.admission.assigned_at}`;
                    fill(form, { request_key: data.request_key, assigned_at: data.now_local }); form.elements.assigned_at.max = data.now_local; await available(form, id);
                } else { const dialog = open('ipdDetail', data.admission.admission_number); dialog.querySelector('[data-detail-body]').style.whiteSpace = ''; dialog.querySelector('[data-detail-body]').innerHTML = `<p><a class="ipd-link" href="${base}/current/${id}?print=1" target="_blank" rel="noopener">Print Admission</a></p>` + data.html; }
            }
        } catch (error) {
            const dialog = document.querySelector('.ipd-dialog[open]');
            if (dialog) { const errors = dialog.querySelector('[data-form-errors]'); if (errors) { errors.textContent = error.message; errors.hidden = false; } else dialog.querySelector('[data-detail-body]').textContent = error.message; }
            else Swal.fire({ title: 'Unable to complete request', text: error.message, icon: 'error' });
        }
    });
})();
