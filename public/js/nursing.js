// An open nursing window (<dialog>) covers the whole page, so SweetAlert popups are opened inside it to stay clickable.
(() => {
    if (!window.Swal || Swal.__nsInDialog) return;
    const fire = Swal.fire.bind(Swal);
    Swal.fire = (...args) => {
        const open = [...document.querySelectorAll('dialog[open]')].pop();
        if (!open) return fire(...args);
        const options = typeof args[0] === 'object' && args[0] !== null ? { ...args[0] } : { title: args[0], text: args[1], icon: args[2] };
        if (!options.target) options.target = open;
        return fire(options);
    };
    Swal.__nsInDialog = true;
})();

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
    // The Service Request window lives in nursing-service-request.js.
})();
