// Nursing Dashboard Transfer Patient window: move an inpatient to a free bed, optionally billing another ward's rate.
(() => {
    'use strict';
    const dialog = document.getElementById('nsTransferPatient');
    if (!dialog) return;
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const ward = $('nsTpWard'), billing = $('nsTpBilling'), reason = $('nsTpReason'), other = $('nsTpOther'), billingWhy = $('nsTpBillingReason');
    const submit = $('nsTpSubmit'), message = $('nsTpMessage'), hint = $('nsTpHint');
    let panel = null, requestKey = '', busy = false;

    const uuid = () => {
        const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    };
    const say = (text, kind = '') => { message.textContent = text || ''; message.dataset.kind = kind; };
    const option = (value, label) => { const o = document.createElement('option'); o.value = value; o.textContent = label; return o; };
    const json = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.body ? { 'Content-Type': 'application/json' } : {}) } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'The request could not be completed.'));
        return data;
    };
    const sync = () => {
        $('nsTpOtherRow').hidden = reason.value !== 'Other';
        const bed = ward.selectedOptions[0];
        const differs = billing.value !== '' && bed?.dataset.room && billing.value !== bed.dataset.room;
        $('nsTpBillingWhy').hidden = !differs;
        submit.disabled = busy || !panel || !ward.value || !reason.value;
    };

    const open = async (id) => {
        panel = null; requestKey = uuid(); say('Loading…'); hint.textContent = '';
        [ward, billing, reason].forEach((s) => s.replaceChildren(s.options[0])); other.value = ''; billingWhy.value = '';
        sync();
        if (!dialog.open) dialog.showModal();
        try {
            panel = await json(dialog.dataset.panel.replace(/\/0\/transfer-panel/, '/' + id + '/transfer-panel'));
            dialog.querySelector('[data-tp="patient"]').textContent = panel.admission.patient + ' · ' + panel.admission.uhid;
            dialog.querySelector('[data-tp="number"]').textContent = panel.admission.number;
            dialog.querySelector('[data-tp="bed"]').textContent = panel.admission.bed;
            dialog.querySelector('[data-tp="billing"]').textContent = panel.admission.billing;
            panel.wards.forEach((w) => {
                const group = document.createElement('optgroup'); group.label = w.label + ' · ' + w.rate;
                w.beds.forEach((b) => { const o = option(b.id, w.label.split(' · ')[0] + ' — ' + b.label); o.dataset.room = w.id; group.append(o); });
                ward.append(group);
            });
            panel.billing_wards.forEach((w) => billing.append(option(w.id, w.label)));
            billing.disabled = !panel.can_override;
            if (!panel.can_override) hint.textContent = 'Billing is the new ward\'s rate. A different billing ward needs Approve permission on Current Inpatients.';
            panel.reasons.forEach((r) => reason.append(option(r, r)));
            say(panel.wards.length ? '' : 'No free bed in your assigned rooms.', panel.wards.length ? '' : 'warn');
        } catch (error) { say(error.message, 'error'); }
        sync();
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-transfer-patient]');
        if (trigger) { event.preventDefault(); open(trigger.dataset.transferPatient); }
    });
    dialog.querySelectorAll('[data-tp-close]').forEach((b) => b.addEventListener('click', () => dialog.close()));
    [ward, billing, reason].forEach((s) => s.addEventListener('change', sync));

    $('nsTpForm').addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!panel || busy) return;
        const bed = ward.selectedOptions[0];
        if (!bed?.dataset.room || !reason.value) { say('Select the ward and the transfer reason.', 'error'); return; }
        const details = other.value.trim();
        if (reason.value === 'Other' && details.length < 3) { say('Describe the transfer reason.', 'error'); return; }
        const differs = billing.value !== '' && billing.value !== bed.dataset.room;
        if (differs && billingWhy.value.trim() === '') { say('Enter the reason for the different billing ward.', 'error'); return; }
        if (window.Swal && !(await Swal.fire({ title: 'Transfer patient?', text: `${panel.admission.patient} moves to ${bed.textContent}.`, icon: 'question', showCancelButton: true, confirmButtonText: 'Transfer' })).isConfirmed) return;
        busy = true; sync(); say('Transferring…');
        try {
            const data = await json(panel.url, { method: 'POST', body: JSON.stringify({ request_key: requestKey, room_id: bed.dataset.room, bed_id: bed.value,
                billing_room_id: differs ? billing.value : null, billing_override_reason: differs ? billingWhy.value.trim() : null,
                transfer_reason: reason.value === 'Other' ? 'Other: ' + details : reason.value }) });
            say(data.message || 'Transferred.', 'ok');
            dialog.close();
            if (window.Swal) await Swal.fire({ icon: 'success', title: 'Patient transferred', text: bed.textContent, timer: 1600, showConfirmButton: false });
            location.reload();
        } catch (error) { say(error.message, 'error'); }
        finally { busy = false; sync(); }
    });
})();
