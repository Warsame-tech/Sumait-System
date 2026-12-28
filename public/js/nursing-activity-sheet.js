// Nursing Daily Activity Sheet window: load and save one day's readings and draw them on graph paper.
(() => {
    'use strict';
    const dialog = document.getElementById('nsActivitySheet');
    if (!dialog) return;
    const $ = (id) => document.getElementById(id);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const dateInput = $('nsDasDate'), message = $('nsDasMessage'), save = $('nsDasSave'), chart = $('nsDasChart'), legend = $('nsDasLegend');
    const inputs = [...dialog.querySelectorAll('[data-p]')];
    const PARAMS = ['temperature', 'heart_rate', 'respiratory_rate', 'blood_pressure', 'spo2', 'cvp'];
    // One line per measure; blood pressure gives two (min and max).
    const SERIES = [
        { key: 'temperature', field: 'value', label: 'Temperature', color: '#5b9bd5', marker: 'circle' },
        { key: 'heart_rate', field: 'value', label: 'Heart Rate', color: '#333333', marker: 'circle', dash: '2 3' },
        { key: 'blood_pressure', field: 'value', label: 'BP Min', color: '#4caf50', marker: 'square' },
        { key: 'blood_pressure', field: 'max', label: 'BP Max', color: '#f08c2e', marker: 'triangle' },
        { key: 'respiratory_rate', field: 'value', label: 'Respiratory Rate', color: '#6d6fd8', marker: 'triangle-down' },
        { key: 'spo2', field: 'value', label: 'SPO', color: '#e0457b', marker: 'circle' },
        { key: 'cvp', field: 'value', label: 'CVP', color: '#c9b21d', marker: 'diamond' },
    ];
    let sheet = null, dirty = false, busy = false;

    const say = (text, kind = '') => { message.textContent = text || ''; message.dataset.kind = kind; };
    const json = async (url, options = {}) => {
        const response = await fetch(url, { credentials: 'same-origin', ...options, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(options.body ? { 'Content-Type': 'application/json' } : {}) } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'The request could not be completed.'));
        return data;
    };
    const field = (p, slot, f) => dialog.querySelector(`[data-p="${p}"][data-slot="${slot}"][data-f="${f}"]`);

    const fill = (data) => {
        sheet = data; dirty = false;
        dialog.querySelector('[data-das="patient"]').textContent = data.admission.patient;
        dialog.querySelector('[data-das="number"]').textContent = data.admission.number;
        dialog.querySelector('[data-das="date"]').textContent = data.date_label;
        dialog.querySelector('[data-das="bed"]').textContent = data.admission.uhid + ' · ' + data.admission.bed;
        dateInput.min = data.min_date; dateInput.max = data.max_date; dateInput.value = data.date;
        PARAMS.forEach((p) => (data.readings[p] || []).forEach((r, slot) => {
            field(p, slot, 'time').value = r?.time || '';
            field(p, slot, 'value').value = r?.value ?? '';
            if (p === 'blood_pressure') field(p, slot, 'max').value = r?.max ?? '';
        }));
        inputs.forEach((i) => { i.disabled = !data.can_save; });
        save.hidden = !data.can_save;
        draw(collect());
    };

    // Readings as typed now, in the shape the server expects.
    const collect = () => Object.fromEntries(PARAMS.map((p) => [p, [0, 1, 2, 3].map((slot) => {
        const row = { time: field(p, slot, 'time').value || null, value: field(p, slot, 'value').value === '' ? null : Number(field(p, slot, 'value').value) };
        if (p === 'blood_pressure') row.max = field(p, slot, 'max').value === '' ? null : Number(field(p, slot, 'max').value);
        return row;
    })]));

    const svgEl = (tag, attrs = {}, text) => {
        const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attrs).forEach(([k, v]) => n.setAttribute(k, v));
        if (text !== undefined) n.textContent = text;
        return n;
    };
    const marker = (shape, x, y, color) => {
        const s = 4.5;
        if (shape === 'square') return svgEl('rect', { x: x - s, y: y - s, width: s * 2, height: s * 2, fill: color });
        if (shape === 'diamond') return svgEl('path', { d: `M${x} ${y - s - 1}L${x + s + 1} ${y}L${x} ${y + s + 1}L${x - s - 1} ${y}Z`, fill: color });
        if (shape === 'triangle') return svgEl('path', { d: `M${x} ${y - s - 1}L${x + s + 1} ${y + s}L${x - s - 1} ${y + s}Z`, fill: color });
        if (shape === 'triangle-down') return svgEl('path', { d: `M${x} ${y + s + 1}L${x + s + 1} ${y - s}L${x - s - 1} ${y - s}Z`, fill: color });
        return svgEl('circle', { cx: x, cy: y, r: s, fill: color });
    };
    const minutes = (t) => { const [h, m] = t.split(':').map(Number); return h * 60 + m; };

    // Graph paper: x = time of day (00:00–24:00), y = reading value. All measures share one scale, as on a paper chart.
    const draw = (readings) => {
        const W = 900, H = 380, L = 44, R = 12, T = 12, B = 30, w = W - L - R, h = H - T - B;
        const points = SERIES.map((s) => ({ ...s, pts: (readings[s.key] || []).filter((r) => r && r.time && r[s.field] !== null && r[s.field] !== undefined)
            .map((r) => ({ t: minutes(r.time), v: Number(r[s.field]), time: r.time })).sort((a, b) => a.t - b.t) }));
        const all = points.flatMap((s) => s.pts.map((p) => p.v));
        const yMax = Math.max(220, Math.ceil(Math.max(0, ...all) / 20) * 20), yMin = Math.min(0, Math.floor(Math.min(0, ...all) / 20) * 20);
        const X = (t) => L + (t / 1440) * w, Y = (v) => T + h - ((v - yMin) / (yMax - yMin)) * h;
        const svg = svgEl('svg', { viewBox: `0 0 ${W} ${H}`, role: 'img', 'aria-label': 'Vital signs over the day', class: 'ns-das-svg' });
        svg.append(svgEl('rect', { x: L, y: T, width: w, height: h, fill: '#f4fbf4', stroke: '#3fae5a' }));
        for (let m = 0; m <= 1440; m += 12) svg.append(svgEl('line', { x1: X(m), x2: X(m), y1: T, y2: T + h, stroke: m % 60 ? '#cdebd3' : '#7fcf8f', 'stroke-width': m % 60 ? .5 : 1 }));
        for (let v = yMin; v <= yMax; v += 4) svg.append(svgEl('line', { x1: L, x2: L + w, y1: Y(v), y2: Y(v), stroke: v % 20 ? '#cdebd3' : '#7fcf8f', 'stroke-width': v % 20 ? .5 : 1 }));
        for (let hr = 0; hr <= 24; hr += 2) svg.append(svgEl('text', { x: X(hr * 60), y: H - 10, 'text-anchor': 'middle', class: 'ns-das-axis' }, String(hr).padStart(2, '0') + ':00'));
        for (let v = yMin; v <= yMax; v += 20) svg.append(svgEl('text', { x: L - 6, y: Y(v) + 4, 'text-anchor': 'end', class: 'ns-das-axis' }, v));
        points.forEach((s) => {
            if (s.pts.length > 1) svg.append(svgEl('polyline', { points: s.pts.map((p) => X(p.t) + ',' + Y(p.v)).join(' '), fill: 'none', stroke: s.color, 'stroke-width': 2, ...(s.dash ? { 'stroke-dasharray': s.dash } : {}) }));
            s.pts.forEach((p) => { const m = marker(s.marker, X(p.t), Y(p.v), s.color); m.append(svgEl('title', {}, `${s.label}: ${p.v} at ${p.time}`)); svg.append(m); });
        });
        chart.replaceChildren(svg);
        legend.replaceChildren(...SERIES.map((s) => {
            const li = document.createElement('li');
            const key = svgEl('svg', { viewBox: '0 0 24 12', width: 24, height: 12, 'aria-hidden': 'true' });
            key.append(svgEl('line', { x1: 0, x2: 24, y1: 6, y2: 6, stroke: s.color, 'stroke-width': 2, ...(s.dash ? { 'stroke-dasharray': s.dash } : {}) }), marker(s.marker, 12, 6, s.color));
            li.append(key, document.createTextNode(s.label));
            return li;
        }));
        if (!all.length) chart.append(Object.assign(document.createElement('p'), { className: 'ns-das-empty', textContent: 'No readings for this date yet.' }));
    };

    const load = async (id, date = '') => {
        say('Loading…');
        const url = new URL(dialog.dataset.sheet.replace(/\/0\/activity-sheet/, '/' + id + '/activity-sheet'), location.origin);
        if (date) url.searchParams.set('date', date);
        try { fill(await json(url)); say(sheet.can_save ? '' : 'This sheet is read only.'); }
        catch (error) { say(error.message, 'error'); if (sheet) dateInput.value = sheet.date; }
    };

    const confirmDiscard = async () => {
        if (!dirty) return true;
        if (!window.Swal) return confirm('Discard the unsaved readings?');
        return (await Swal.fire({ title: 'Discard unsaved readings?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Discard', cancelButtonText: 'Keep editing' })).isConfirmed;
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-activity-sheet]');
        if (!trigger) return;
        event.preventDefault(); sheet = null;
        inputs.forEach((i) => { i.value = ''; });
        if (!dialog.open) dialog.showModal();
        load(trigger.dataset.activitySheet);
    });
    const close = async () => { if (await confirmDiscard()) { dirty = false; dialog.close(); } };
    dialog.querySelectorAll('[data-das-close]').forEach((b) => b.addEventListener('click', close));
    dialog.addEventListener('cancel', (event) => { event.preventDefault(); close(); });
    inputs.forEach((i) => i.addEventListener('input', () => { dirty = true; draw(collect()); }));
    dateInput.addEventListener('change', async () => {
        if (!sheet || !dateInput.value || dateInput.value === sheet.date) return;
        if (!(await confirmDiscard())) { dateInput.value = sheet.date; return; }
        load(sheet.admission.id, dateInput.value);
    });
    $('nsDasRefresh').addEventListener('click', async () => { if (sheet && (await confirmDiscard())) load(sheet.admission.id, sheet.date); });

    save.addEventListener('click', async () => {
        if (!sheet || busy) return;
        busy = true; save.disabled = true; say('Saving…');
        try {
            const data = await json(sheet.urls.save, { method: 'POST', body: JSON.stringify({ date: sheet.date, version: sheet.version, readings: collect() }) });
            fill(data); say(data.message, 'ok');
        } catch (error) { say(error.message, 'error'); }
        finally { busy = false; save.disabled = false; }
    });

    // Print the day's readings and graph on their own page.
    $('nsDasPrint').addEventListener('click', () => {
        if (!sheet) return;
        const esc = (v) => String(v ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
        const labels = { temperature: 'Temperature (F)', heart_rate: 'Heart Rate (b/M)', respiratory_rate: 'Respiratory Rate (b/M)', blood_pressure: 'Blood Pressure (mm/Hg)', spo2: 'SPO (%)', cvp: 'CVP (cmH₂O)' };
        const r = collect();
        const rows = PARAMS.map((p) => `<tr><th>${labels[p]}</th>${r[p].map((x) => `<td>${x.time ? esc(x.time) + ' — ' + esc(p === 'blood_pressure' ? (x.value ?? '') + '/' + (x.max ?? '') : x.value) : ''}</td>`).join('')}</tr>`).join('');
        const win = window.open('', '_blank', 'width=1000,height=800');
        if (!win) { say('Allow pop-ups to print the sheet.', 'warn'); return; }
        win.document.write(`<!DOCTYPE html><html><head><title>Daily Activity Sheet</title><style>body{font-family:Arial,sans-serif;margin:24px;color:#000}h1{font-size:18px;margin:0 0 6px}p{margin:0 0 12px;font-size:13px}table{border-collapse:collapse;width:100%;font-size:12px;margin-bottom:16px}th,td{border:1px solid #999;padding:5px 7px;text-align:left}svg{width:100%;height:auto}.ns-das-axis{font-size:11px;fill:#333}ul{list-style:none;padding:0;display:flex;gap:18px;justify-content:center;font-size:12px}li{display:flex;align-items:center;gap:5px}</style></head><body>
            <h1>Daily Activity Sheet</h1><p>Name: <b>${esc(sheet.admission.patient)}</b> · UHID: <b>${esc(sheet.admission.uhid)}</b> · IP Number: <b>${esc(sheet.admission.number)}</b> · ${esc(sheet.admission.bed)} · Date: <b>${esc(sheet.date_label)}</b></p>
            <table><thead><tr><th>Measure</th><th>Reading 1</th><th>Reading 2</th><th>Reading 3</th><th>Reading 4</th></tr></thead><tbody>${rows}</tbody></table>
            ${chart.innerHTML}<ul>${legend.innerHTML}</ul><p>Printed ${esc(new Date().toLocaleString())}</p></body></html>`);
        win.document.close(); win.focus(); win.print();
    });
})();
