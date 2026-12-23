(() => {
    const form = document.getElementById('pharmacySaleForm');
    if (!form) return;
    const submitButton = form.querySelector('[data-sale-submit]');
    let submitting = false;
    form.addEventListener('submit', event => {
        if (submitting) { event.preventDefault(); return; }
        submitting = true;
        if (submitButton) submitButton.disabled = true;
    });
    window.addEventListener('pageshow', () => {
        submitting = false;
        if (submitButton) submitButton.disabled = false;
    });
    const rows = [...form.querySelectorAll('[data-medicine]')];
    document.getElementById('medicineSearch').addEventListener('input', function () {
        const term = this.value.toLowerCase();
        rows.forEach(row => row.hidden = !row.dataset.medicine.includes(term));
    });
    function scaled(value, places) {
        const s = String(value || '0');
        if (!/^\d*(\.\d*)?$/.test(s)) return 0n;
        const p = s.split('.');
        return BigInt(p[0] || '0') * 10n ** BigInt(places) + BigInt((p[1] || '').padEnd(places, '0').slice(0, places) || '0');
    }
    function money(v) {
        const negative = v < 0n;
        if (negative) v = -v;
        return (negative ? '-' : '') + (v / 100n) + '.' + String(v % 100n).padStart(2, '0');
    }
    function estimate() {
        let gross = 0n, discount = 0n;
        rows.forEach(row => {
            const checkbox = row.querySelector('[type=checkbox]');
            const selected = checkbox.checked && !checkbox.disabled;
            row.classList.toggle('is-selected', selected);
            row.querySelectorAll('[data-selected-required]').forEach(input => input.required = selected);
            const quantity = scaled(row.querySelector('[name$="[quantity]"]').value, 3);
            const available = row.dataset.available === undefined ? null : scaled(row.dataset.available, 3);
            row.querySelector('[name$="[quantity]"]').setCustomValidity?.(selected && available !== null && quantity > available ? 'Quantity exceeds stock in the selected Pharmacy Store.' : '');
            const price = scaled(row.dataset.price, 4);
            const lineGross = (quantity * price + 50000n) / 100000n;
            const lineDiscount = scaled(row.querySelector('[name$="[discount]"]').value, 2);
            row.querySelector('[data-line-net]').textContent = money(selected ? lineGross - lineDiscount : 0n);
            if (selected) { gross += lineGross; discount += lineDiscount; }
        });
        const paid = scaled(form.querySelector('[name=paid_amount]').value, 2);
        for (const [key, value] of Object.entries({ gross, discount, net: gross - discount, outstanding: gross - discount - paid })) {
            document.querySelector('[data-estimate="' + key + '"]').textContent = 'USD ' + money(value);
        }
    }
    form.querySelectorAll('#dispenseLines input,[name=paid_amount]').forEach(input => input.addEventListener('input', estimate));
    estimate();
    rows.forEach(row => {
        const dialog = row.querySelector('dialog');
        row.querySelector('[data-open-options]').addEventListener('click', () => dialog.showModal());
        row.querySelector('[data-close-options]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    });
    let patientTimer, patientRequest;
    document.getElementById('patientSearch')?.addEventListener('input', function () {
        clearTimeout(patientTimer);
        patientRequest?.abort();
        const term = this.value;
        patientTimer = setTimeout(async () => {
            if (term.length < 2) return;
            patientRequest = new AbortController();
            try {
                const response = await fetch(form.dataset.patientUrl + '?search=' + encodeURIComponent(term), { headers: { Accept: 'application/json' }, signal: patientRequest.signal });
                if (!response.ok) return;
                const patients = await response.json();
                const select = document.getElementById('patientChoice');
                select.replaceChildren(new Option('Outside / walk-in customer', ''));
                patients.forEach(patient => select.add(new Option(patient.label, patient.id)));
            } catch (error) { if (error.name !== 'AbortError') console.warn('Patient search is unavailable.'); }
        }, 300);
    });
})();
