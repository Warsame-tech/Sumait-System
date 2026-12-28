// Nursing Dashboard windows: Change Doctor, Discharge Intimation, Discharge Summary / General Template, Nursing Assessment Form.
(() => {
    'use strict';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const byId = (id) => document.getElementById(id);
    const uuid = () => {
        const b = crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    };
    const json = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.body ? { 'Content-Type': 'application/json' } : {}) } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'The request could not be completed.'));
        return data;
    };
    const post = (url, body) => json(url, { method: 'POST', body: JSON.stringify(body) });
    const panelUrl = (dialog, id) => dialog.dataset.panel.replace('/admissions/0/', '/admissions/' + id + '/');
    const say = (dialog, text, kind = '') => { const m = dialog.querySelector('[data-win="message"]'); m.textContent = text || ''; m.dataset.kind = kind; };
    const patientLine = (dialog, a) => { dialog.querySelector('[data-win="patient"]').textContent = `Patient: ${a.patient} · ${a.uhid} · IP Number: ${a.number}` + (a.age_sex ? ` · ${a.age_sex}` : ''); };
    const option = (value, label) => { const o = document.createElement('option'); o.value = value; o.textContent = label; return o; };
    const confirmBox = async (title, text, confirmButtonText = 'Yes') => !window.Swal || (await Swal.fire({ title, text, icon: 'question', showCancelButton: true, confirmButtonText })).isConfirmed;
    const done = async (title, text = '') => { if (window.Swal) await Swal.fire({ icon: 'success', title, text, timer: 1500, showConfirmButton: false }); };
    const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Closing with unsaved changes asks first (Close buttons and the Escape key).
    const guard = (dialog, isDirty, onClose = () => {}) => {
        const close = async () => { if (isDirty() && !(await confirmBox('Discard changes?', 'Your changes are not saved.', 'Discard'))) return; onClose(); dialog.close(); };
        dialog.querySelectorAll('[data-win-close]').forEach((b) => b.addEventListener('click', close));
        dialog.addEventListener('cancel', (event) => { event.preventDefault(); if (!window.Swal?.isVisible()) close(); });
    };

    const triggers = {};
    document.addEventListener('click', (event) => {
        for (const [attr, handler] of Object.entries(triggers)) {
            const t = event.target.closest(`[${attr}]`);
            if (t) { event.preventDefault(); handler(t); return; }
        }
    });

    /* ---------- Change Doctor ---------- */
    const cd = byId('nsChangeDoctor');
    if (cd) {
        let panel = null;
        guard(cd, () => false);
        const initials = (name) => name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');
        const render = () => {
            const list = byId('nsCdList'); list.replaceChildren();
            if (!panel.doctors.length) { list.textContent = 'No active doctor in the admission departments.'; return; }
            panel.doctors.forEach((d) => {
                const card = document.createElement('button'); card.type = 'button'; card.className = 'ns-cd-card'; if (d.role) card.dataset.role = d.role;
                card.innerHTML = `<span class="ns-cd-avatar">${d.photo ? `<img src="${escapeHtml(d.photo)}" alt="">` : escapeHtml(initials(d.name))}</span>`
                    + `<span class="ns-cd-text"><strong>${escapeHtml(d.name)}</strong><small>${escapeHtml(d.department)}${d.specialization && d.specialization !== d.department ? ' · ' + escapeHtml(d.specialization) : ''}</small></span>`
                    + (d.role ? `<span class="ns-cd-role">Current ${d.role}</span>` : '');
                card.addEventListener('click', () => choose(d));
                list.append(card);
            });
        };
        const choose = async (d) => {
            if (d.role === 'primary') { say(cd, `${d.name} is already the primary doctor.`, 'warn'); return; }
            const secondaryOk = d.same_department;
            const result = await Swal.fire({
                title: d.name, showCancelButton: true, confirmButtonText: 'Change Doctor', focusConfirm: false,
                html: `<div class="ns-cd-swal"><label><input type="radio" name="nsCdRole" value="primary" checked> Primary doctor</label>`
                    + `<label${secondaryOk ? '' : ' class="is-off"'}><input type="radio" name="nsCdRole" value="secondary" ${secondaryOk && d.role !== 'secondary' ? '' : 'disabled'}> Secondary doctor</label>`
                    + (secondaryOk ? '' : '<small>Secondary doctor must be in the patient\'s current department.</small>')
                    + `<textarea id="nsCdReason" rows="3" maxlength="2000" placeholder="Reason for the change"></textarea></div>`,
                preConfirm: () => {
                    const reason = document.getElementById('nsCdReason').value.trim();
                    if (reason.length < 3) { Swal.showValidationMessage('Enter the reason (at least 3 letters).'); return false; }
                    return { role: document.querySelector('input[name="nsCdRole"]:checked').value, reason };
                },
            });
            if (!result.isConfirmed) return;
            say(cd, 'Saving…');
            try {
                await post(panel.url, { request_key: uuid(), doctor_id: d.id, role: result.value.role, reason: result.value.reason });
                cd.close(); await done('Doctor changed', `${d.name} is now the ${result.value.role} doctor.`); location.reload();
            } catch (error) { say(cd, error.message, 'error'); }
        };
        triggers['data-change-doctor'] = async (t) => {
            panel = null; byId('nsCdList').replaceChildren(); say(cd, 'Loading…'); cd.querySelector('[data-win="patient"]').textContent = '';
            if (!cd.open) cd.showModal();
            try { panel = await json(panelUrl(cd, t.dataset.changeDoctor)); patientLine(cd, panel.admission); render(); say(cd, ''); }
            catch (error) { say(cd, error.message, 'error'); }
        };
    }

    /* ---------- Discharge Intimation ---------- */
    const di = byId('nsDischarge');
    if (di) {
        let panel = null, id = null, dirty = false, busy = false;
        const form = byId('nsDiForm'), date = byId('nsDiDate'), time = byId('nsDiTime'), notes = byId('nsDiNotes');
        guard(di, () => dirty);
        form.addEventListener('input', () => { dirty = true; });
        const sync = () => { byId('nsDiSubmit').disabled = busy || !panel?.can_save; byId('nsDiCancel').hidden = !panel?.stay.active || !panel?.can_save; byId('nsDiCancel').disabled = busy; };
        const load = async () => {
            panel = null; dirty = false; form.reset(); say(di, 'Loading…'); sync();
            try {
                panel = await json(panelUrl(di, id));
                const s = panel.stay, at = (s.active && s.at) || panel.now;
                patientLine(di, panel.admission);
                di.querySelector('[data-win="ward"]').textContent = panel.admission.ward;
                [date.value, time.value] = at.split('T'); date.min = panel.min.slice(0, 10);
                byId('nsDiNurse').value = panel.nurse;
                if (s.active) {
                    if (s.type) form.querySelector(`input[name="discharge_type"][value="${s.type}"]`).checked = true;
                    notes.value = s.reason && s.reason !== panel.types[s.type] ? s.reason : '';
                }
                const state = byId('nsDiState');
                state.hidden = !s.active;
                state.textContent = s.active ? `Discharge intimation sent${s.type ? ': ' + panel.types[s.type] : ''} · discharge ${at.replace('T', ' ')} · by ${s.by || '—'} on ${s.updated || '—'}` : '';
                say(di, panel.can_save ? '' : 'You can view this intimation only.', panel.can_save ? '' : 'warn');
            } catch (error) { say(di, error.message, 'error'); }
            sync();
        };
        const send = async (body, title) => {
            busy = true; sync(); say(di, 'Saving…');
            try { await post(panel.url, { version: panel.stay.version, ...body }); dirty = false; di.close(); await done(title); location.reload(); }
            catch (error) { say(di, error.message, 'error'); }
            finally { busy = false; sync(); }
        };
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!panel?.can_save || busy) return;
            const type = form.querySelector('input[name="discharge_type"]:checked')?.value;
            if (!date.value || !time.value || !type) { say(di, 'Enter the discharge date, time and type.', 'error'); return; }
            if (!(await confirmBox('Send discharge intimation?', `${panel.admission.patient} · ${panel.types[type]} · ${date.value} ${time.value}`, 'Send'))) return;
            send({ discharge_notice: true, expected_discharge_at: `${date.value} ${time.value}:00`, discharge_type: type, reason: notes.value.trim() || null }, 'Discharge intimation sent');
        });
        byId('nsDiCancel').addEventListener('click', async () => {
            const r = await Swal.fire({ title: 'Cancel discharge intimation?', input: 'text', inputPlaceholder: 'Reason', showCancelButton: true, confirmButtonText: 'Cancel Intimation', cancelButtonText: 'Back',
                inputValidator: (v) => (v.trim().length < 3 ? 'Enter the reason (at least 3 letters).' : undefined) });
            if (r.isConfirmed) send({ discharge_notice: false, reason: r.value.trim() }, 'Discharge intimation cancelled');
        });
        byId('nsDiRefresh').addEventListener('click', async () => { if (!dirty || (await confirmBox('Discard changes?', 'Reload the saved intimation.', 'Reload'))) load(); });
        triggers['data-discharge'] = (t) => { id = t.dataset.discharge; if (!di.open) di.showModal(); load(); };
    }

    /* ---------- Discharge Summary / General Template ---------- */
    const doc = byId('nsDocument');
    if (doc) {
        let panel = null, id = null, kind = null, current = null, templateId = null, dirty = false, busy = false, ready = false;
        const jq = window.jQuery, editor = byId('nsDocEditor'), template = byId('nsDocTemplate'), saved = byId('nsDocSaved');
        const code = () => (ready ? jq(editor).summernote('code') : editor.value);
        const setCode = (html) => { if (ready) jq(editor).summernote('code', html); else editor.value = html; dirty = false; };
        const editorOn = (on) => { if (ready) jq(editor).summernote(on ? 'enable' : 'disable'); else editor.readOnly = !on; };
        const init = () => {
            if (ready || !jq?.fn?.summernote) { if (!ready) say(doc, 'The text editor could not load; HTML is shown as text.', 'warn'); return; }
            jq(editor).summernote({ height: 420, minHeight: 240, dialogsInBody: false, disableDragAndDrop: true, fontNames: ['Arial', 'Helvetica', 'Times New Roman', 'Georgia'],
                fontSizes: ['10', '11', '12', '14', '16', '18', '24'], styleTags: ['p', 'h1', 'h2', 'h3'],
                toolbar: [['history', ['undo', 'redo']], ['style', ['style']], ['font', ['bold', 'italic', 'underline', 'clear']], ['size', ['fontsize']], ['color', ['color']], ['paragraph', ['ul', 'ol', 'paragraph']], ['table', ['table']], ['insert', ['hr']]],
                callbacks: {
                    onChange: () => { dirty = true; },
                    // Pasted content arrives as plain text; the saved HTML is cleaned again on the server.
                    onPaste: (event) => { const text = (event.originalEvent || event).clipboardData?.getData('text/plain'); event.preventDefault(); if (text) jq(editor).summernote('insertText', text); },
                    onImageUpload: () => say(doc, 'Images are not supported in documents.', 'warn'),
                } });
            ready = true;
        };
        guard(doc, () => dirty);
        editor.addEventListener('input', () => { dirty = true; });
        const sync = () => {
            const canSave = !!panel?.can_save;
            byId('nsDocSave').disabled = busy || !canSave; template.disabled = busy || !canSave; byId('nsDocAsTemplate').hidden = !panel?.can_template;
            byId('nsDocInfo').textContent = current ? `Saved ${current.label || ''}` : (kind === 'discharge_summary' ? 'Not saved yet' : 'New document');
            editorOn(canSave && !busy);
        };
        const fillSaved = () => {
            saved.replaceChildren(option('', 'New document'));
            panel.documents.forEach((d) => saved.append(option(d.id, d.label)));
            saved.value = current ? String(current.id) : '';
            byId('nsDocSavedWrap').hidden = kind !== 'general' || !panel.documents.length;
        };
        const load = async (keepId = null) => {
            panel = await json(panelUrl(doc, id) + '?kind=' + encodeURIComponent(kind));
            byId('nsDocTitle').textContent = panel.title; patientLine(doc, panel.admission);
            template.replaceChildren(option('', '-Select Template-'));
            panel.templates.forEach((t) => template.append(option(t.id, t.name)));
            current = keepId ? panel.documents.find((d) => d.id === keepId) : (kind === 'discharge_summary' ? panel.documents[0] || null : null);
            templateId = current?.nursing_template_id || null; template.value = templateId || '';
            fillSaved();
        };
        triggers['data-document'] = async (t) => {
            id = t.dataset.document; kind = t.dataset.kind; panel = null; current = null; busy = false;
            init(); setCode(''); say(doc, 'Loading…'); sync();
            if (!doc.open) doc.showModal();
            try { await load(); setCode(current?.body || ''); say(doc, panel.can_save ? (current || panel.templates.length ? '' : 'Write the document or ask a supervisor to add a template.') : 'You can view this document only.', panel.can_save ? '' : 'warn'); }
            catch (error) { say(doc, error.message, 'error'); }
            sync();
        };
        template.addEventListener('change', async () => {
            if (!template.value) return;
            if (dirty || (code().replace(/<[^>]*>|&nbsp;|\s/g, '') !== '')) {
                if (!(await confirmBox('Replace the text?', 'The template replaces the text in the editor.', 'Replace'))) { template.value = templateId || ''; return; }
            }
            busy = true; sync(); say(doc, 'Loading template…');
            try { const r = await post(panel.urls.render, { kind, template_id: template.value }); templateId = r.id; setCode(r.body); dirty = true; say(doc, `Template "${r.name}" loaded. Review it, then Save.`); }
            catch (error) { template.value = templateId || ''; say(doc, error.message, 'error'); }
            finally { busy = false; sync(); }
        });
        saved.addEventListener('change', async () => {
            if (dirty && !(await confirmBox('Discard changes?', 'Open another document without saving.', 'Open'))) { saved.value = current ? String(current.id) : ''; return; }
            current = panel.documents.find((d) => String(d.id) === saved.value) || null;
            templateId = current?.nursing_template_id || null; template.value = templateId || '';
            setCode(current?.body || ''); say(doc, ''); sync();
        });
        byId('nsDocSave').addEventListener('click', async () => {
            if (!panel?.can_save || busy) return;
            busy = true; sync(); say(doc, 'Saving…');
            try {
                const r = await post(panel.urls.save, { kind, id: current?.id || null, version: current?.version || null, template_id: templateId, title: current?.title || null, body: code() });
                await load(r.document.id); setCode(current?.body || r.document.body); say(doc, r.message || 'Saved.', 'ok');
            } catch (error) { say(doc, error.message, 'error'); }
            finally { busy = false; sync(); }
        });
        byId('nsDocAsTemplate').addEventListener('click', async () => {
            const r = await Swal.fire({ title: 'Save as Template', input: 'text', inputPlaceholder: 'Template name', showCancelButton: true, confirmButtonText: 'Save Template',
                text: 'Patient details stay in the text as written. Use [[patient_name]], [[uhid]] and the other [[placeholders]] to fill them per patient.',
                inputValidator: (v) => (v.trim().length < 2 ? 'Enter the template name.' : undefined) });
            if (!r.isConfirmed) return;
            try { await post(panel.urls.template, { kind, name: r.value.trim(), body: code() }); const keep = current?.id || null; const html = code(), was = dirty; await load(keep); setCode(html); dirty = was; say(doc, 'Template saved.', 'ok'); }
            catch (error) { say(doc, error.message, 'error'); }
            sync();
        });
        byId('nsDocPrint').addEventListener('click', () => {
            if (!panel) return;
            const w = window.open('', '_blank', 'width=900,height=1000');
            if (!w) { say(doc, 'Allow pop-ups to print.', 'error'); return; }
            const a = panel.admission;
            w.document.write(`<!DOCTYPE html><html><head><title>${escapeHtml(panel.title)}</title><style>body{font-family:Arial,sans-serif;font-size:13px;color:#111;margin:24px}header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #333;padding-bottom:10px;margin-bottom:14px}header img{height:60px}header h1{font-size:18px;margin:0}header p{margin:2px 0;font-size:12px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #777;padding:4px;vertical-align:top}footer{margin-top:40px;display:flex;justify-content:space-between;font-size:12px}@page{margin:14mm}</style></head><body>`
                + `<header><img src="${escapeHtml(panel.print.logo)}" alt=""><div><h1>${escapeHtml(panel.print.hospital)}</h1><p>${escapeHtml(a.patient)} · ${escapeHtml(a.uhid)} · ${escapeHtml(a.number)} · ${escapeHtml(a.ward)}</p></div></header>`
                + code() + `<footer><span>Printed ${escapeHtml(new Date().toLocaleString())}</span><span>Signature: ____________________</span></footer></body></html>`);
            w.document.close(); w.focus();
            let printed = false;
            const go = () => { if (printed) return; printed = true; try { w.print(); } catch (e) { /* window closed */ } };
            const logo = w.document.querySelector('img');
            if (logo && !logo.complete) { logo.onload = logo.onerror = go; setTimeout(go, 3000); } else go();
        });
    }

    /* ---------- Nursing Assessment Form ---------- */
    const as = byId('nsAssessment');
    if (as) {
        let panel = null, id = null, key = '', dirty = false, busy = false;
        const form = byId('nsAsForm');
        const details = () => form.querySelectorAll('.ns-as-yes').forEach((f) => { const yes = f.querySelector('input[value="yes"]').checked; const d = f.querySelector('.ns-as-details'); d.hidden = !yes; });
        guard(as, () => dirty);
        form.addEventListener('input', () => { dirty = true; details(); });
        form.addEventListener('change', details);
        const sync = () => { byId('nsAsSave').disabled = busy || !panel?.can_save; };
        triggers['data-assessment'] = async (t) => {
            id = t.dataset.assessment; panel = null; dirty = false; key = uuid(); form.reset(); details(); say(as, 'Loading…'); sync();
            if (!as.open) as.showModal();
            try {
                panel = await json(panelUrl(as, id));
                const a = panel.admission, set = (k, v) => { as.querySelector(`[data-as="${k}"]`).textContent = v || '—'; };
                set('name', [a.patient, a.age_sex].filter(Boolean).join(' · ')); set('number', a.number); set('uhid', a.uhid); set('diagnosis', a.diagnosis);
                byId('nsAsLast').textContent = panel.last ? `Filled from the last assessment: ${panel.last}` : 'No assessment saved yet.';
                Object.entries(panel.values).forEach(([k, v]) => {
                    if (k === 'form') return;
                    const radio = form.querySelector(`input[type="radio"][name="${k}"][value="${CSS.escape(String(v))}"]`);
                    if (radio) radio.checked = true; else if (form.elements[k] && form.elements[k].type !== 'radio') form.elements[k].value = v;
                });
                form.elements.assessment_at.value = panel.now; form.elements.assessment_at.min = panel.min; form.elements.assessment_at.max = panel.now;
                byId('nsAsStaff').value = panel.staff;
                details(); say(as, panel.can_save ? '' : 'You can view the form only.', panel.can_save ? '' : 'warn');
            } catch (error) { say(as, error.message, 'error'); }
            sync();
        };
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (!panel?.can_save || busy) return;
            if (!form.elements.assessment_at.value) { say(as, 'Enter the assessment time.', 'error'); return; }
            const body = { request_key: key };
            new FormData(form).forEach((v, k) => { if (String(v).trim() !== '') body[k] = k === 'assessment_at' ? v.replace('T', ' ') + ':00' : v; });
            busy = true; sync(); say(as, 'Saving…');
            try { await post(panel.url, body); dirty = false; key = uuid(); as.close(); await done('Assessment saved', panel.admission.patient); }
            catch (error) { say(as, error.message, 'error'); }
            finally { busy = false; sync(); }
        });
    }
})();
