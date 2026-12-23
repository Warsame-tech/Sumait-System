@extends('layouts.app')

@section('title', 'Doctors Management')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $departments = collect($departments ?? []);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Doctors Management</h1>
                <p class="mt-1 text-sm text-slate-500">Manage consultation doctors, professional qualifications and consultation fees.</p>
            </div>
            @if($canCreate)
                <button id="addDoctorButton" type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="user-round-plus" class="h-4 w-4"></i> Register Doctor
                </button>
            @endif
        </div>

        <div id="doctorFeedback" class="hidden" role="status"></div>

        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">Doctor Search</h2>
            </div>
            <form id="doctorSearchForm" class="p-4 md:p-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="doctor-field">
                        <label for="searchEmployeeName">Employee Name</label>
                        <input id="searchEmployeeName" name="employee_name" maxlength="150" class="doctor-input" placeholder="Employee name">
                    </div>
                    <div class="doctor-field">
                        <label for="searchEmployeeNo">Employee Number</label>
                        <input id="searchEmployeeNo" name="employee_no" maxlength="30" class="doctor-input" placeholder="Employee number">
                    </div>
                    <div class="doctor-field">
                        <label for="searchDepartment">Department</label>
                        <select id="searchDepartment" name="department_id" class="doctor-input">
                            <option value="">All Departments</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="doctor-field">
                        <label for="searchSpecialization">Specialization</label>
                        <input id="searchSpecialization" name="specialization" maxlength="150" class="doctor-input" placeholder="Specialization">
                    </div>
                    <div class="doctor-field">
                        <label for="searchMedicalLicense">Medical License</label>
                        <input id="searchMedicalLicense" name="medical_license_no" maxlength="100" class="doctor-input" placeholder="Medical license number">
                    </div>
                    <div class="doctor-field">
                        <label for="searchStatus">Status</label>
                        <select id="searchStatus" name="is_active" class="doctor-input">
                            <option value="">All Statuses</option>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button id="resetDoctorSearch" type="button" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700">Reset</button>
                    <button type="submit" class="rounded-lg bg-[var(--theme-primary)] px-6 py-2.5 text-sm font-semibold text-white">Search Doctors</button>
                </div>
            </form>
        </section>

        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">Doctors Directory</h2>
                <span class="text-xs text-slate-500">Consultation doctor profiles</span>
            </div>
            <div class="min-w-0 p-3 md:p-5">
                <table id="doctorsTable" class="display stripe hover w-full" style="width:100%" aria-label="Doctors directory">
                    <thead><tr>
                        <th>No.</th><th>Employee Number</th><th>Doctor Name</th><th>Department</th>
                        <th>Specialization</th><th>Medical License</th><th>First Visit Fee</th><th>Status</th><th>Actions</th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- SINGLE REGISTRATION / EDIT / VIEW MODAL --}}
    <div id="doctorModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-2 sm:p-4"
         role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="doctorModalTitle">
        <div class="flex max-h-[95vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex shrink-0 items-center justify-between border-b bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="doctorModalTitle" class="text-lg font-bold">Register Doctor</h2>
                    <p class="mt-1 text-xs text-slate-200">Employee information and consultation profile</p>
                </div>
                <button type="button" data-close-doctor class="rounded-lg p-2 hover:bg-white/10" aria-label="Close doctor dialog">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>
            <form id="doctorForm" class="min-h-0 overflow-y-auto" novalidate>
                <div class="space-y-5 p-4 md:p-6">
                    <div id="doctorFormError" class="hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert"></div>
                    <section class="rounded-xl border border-slate-200 p-4">
                        <h3 class="mb-4 text-sm font-bold text-[color:var(--theme-primary-ink)]">Employee Information</h3>
                        <div class="doctor-field mb-4">
                            <label for="doctorEmployee">Select Employee <span class="text-red-600">*</span></label>
                            <select id="doctorEmployee" name="employee_id" class="doctor-input" required><option value=""></option></select>
                            <p id="employeeEligibilityNote" class="mt-2 text-xs text-slate-500">Only active employees in active consultation departments are available.</p>
                            <p data-error="employee_id" class="doctor-error hidden"></p>
                        </div>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <div class="doctor-field"><label for="doctorEmployeeNo">Employee Number</label><input id="doctorEmployeeNo" class="doctor-input bg-slate-50" readonly></div>
                            <div class="doctor-field"><label for="doctorFullName">Full Name</label><input id="doctorFullName" class="doctor-input bg-slate-50" readonly></div>
                            <div class="doctor-field"><label for="doctorDepartment">Department</label><input id="doctorDepartment" class="doctor-input bg-slate-50" readonly></div>
                            <div class="doctor-field"><label for="doctorPhone">Employee Mobile</label><input id="doctorPhone" class="doctor-input bg-slate-50" readonly></div>
                        </div>
                        <img id="doctorPhotoPreview" class="mt-4 hidden h-24 w-24 rounded-xl border object-cover" alt="Employee photograph">
                    </section>
                    <section class="rounded-xl border border-slate-200 p-4">
                        <h3 class="mb-4 text-sm font-bold text-[color:var(--theme-primary-ink)]">Doctor Professional Information</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <div class="doctor-field">
                                <label for="doctorMedicalLicense">Medical License Number</label>
                                <input id="doctorMedicalLicense" name="medical_license_no" maxlength="100" class="doctor-input">
                                <p data-error="medical_license_no" class="doctor-error hidden"></p>
                            </div>
                            <div class="doctor-field">
                                <label for="doctorSpecialization">Specialization</label>
                                <input id="doctorSpecialization" name="specialization" maxlength="150" class="doctor-input">
                                <p data-error="specialization" class="doctor-error hidden"></p>
                            </div>
                            <div class="doctor-field">
                                <label for="doctorQualification">Qualification</label>
                                <input id="doctorQualification" name="qualification" maxlength="150" class="doctor-input">
                                <p data-error="qualification" class="doctor-error hidden"></p>
                            </div>
                            <div class="doctor-field">
                                <label for="doctorConsultationFee">First Visit Consultation Fee (USD) <span class="text-red-600">*</span></label>
                                <input id="doctorConsultationFee" name="consultation_fee" type="number" min="0" max="9999999999.99" step="0.01" inputmode="decimal" required class="doctor-input">
                                <p data-error="consultation_fee" class="doctor-error hidden"></p>
                            </div>
                            <div class="doctor-field">
                                <label for="doctorStatus">Status</label>
                                <select id="doctorStatus" name="is_active" class="doctor-input"><option value="1">Active</option><option value="0">Inactive</option></select>
                                <p data-error="is_active" class="doctor-error hidden"></p>
                            </div>
                            <div class="doctor-field">
                                <label for="doctorFollowUpFee">Follow-Up Fee</label>
                                <input id="doctorFollowUpFee" readonly value="$0.00 — Free" class="doctor-input bg-slate-50">
                            </div>
                        </div>
                        <p id="doctorRegistrationDate" class="mt-4 hidden text-xs text-slate-500"></p>
                    </section>
                </div>
                <div class="sticky bottom-0 flex justify-end gap-2 border-t bg-white px-5 py-4">
                    <button type="button" data-close-doctor class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700">Close</button>
                    <button id="saveDoctorButton" type="submit" class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Save Doctor</button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        .doctor-field label { display:block; margin-bottom:6px; color:var(--theme-primary-ink); font-size:12px; font-weight:600; }
        .doctor-input { width:100%; min-width:0; min-height:41px; border:1px solid var(--theme-border); border-radius:8px; padding:9px 11px; color:var(--theme-primary-ink); font-size:13px; }
        .doctor-input:focus { outline:none; border-color:var(--theme-secondary); box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent); }
        .doctor-input[readonly], .doctor-input:disabled { background:#f8fafc; }
        .doctor-error { margin-top:5px; color:var(--theme-accent-ink); font-size:12px; }
        #doctorModal .select2-container { width:100% !important; }
        #doctorModal .select2-selection--single { height:41px !important; border:1px solid var(--theme-border) !important; border-radius:8px !important; }
        #doctorModal .select2-selection__rendered { line-height:39px !important; font-size:13px; }
        #doctorModal .select2-selection__arrow { height:39px !important; }
        #doctorsTable { width:100% !important; }
        #doctorsTable thead th { background:#f8fafc; color:var(--theme-primary-ink); padding:13px 11px; font-size:12px; white-space:nowrap; }
        #doctorsTable tbody td { padding:12px 11px; color:var(--theme-primary-ink); font-size:12px; vertical-align:middle; }
        #doctorsTable_wrapper .dataTables_length, #doctorsTable_wrapper .dataTables_filter { margin-bottom:15px; }
        #doctorsTable_wrapper .dataTables_length select, #doctorsTable_wrapper .dataTables_filter input { border:1px solid var(--theme-border); padding:8px; border-radius:8px; }
        #doctorsTable_wrapper .dataTables_paginate .paginate_button.current { background:var(--theme-primary) !important; border:1px solid var(--theme-primary) !important; color:white !important; }
        .doctor-action-button { display:inline-flex; align-items:center; gap:5px; padding:7px 9px; border:1px solid var(--theme-primary); border-radius:5px; background:var(--theme-primary); color:var(--theme-primary-text); font-size:11px; font-weight:600; white-space:nowrap; }
        .doctor-action-button:hover { background:var(--theme-primary); }
        .doctor-action-button-secondary { background:white; border-color:#b8c8d5; color:var(--theme-primary-ink); }
        .doctor-action-button-danger { background:white; border-color:color-mix(in srgb, var(--theme-accent) 10%, white); color:var(--theme-accent-ink); }
        .doctor-action-button:disabled { opacity:.55; cursor:not-allowed; }
        @media(max-width:640px) { #doctorsTable_wrapper .dataTables_length, #doctorsTable_wrapper .dataTables_filter { float:none; text-align:left; } }
    </style>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';
            const $ = window.jQuery;
            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const urls = {
                index: @json(route('doctors.index')),
                store: @json(route('doctors.store')),
                update: @json(route('doctors.update', ['doctor' => '__ID__'])),
                status: @json(route('doctors.status', ['doctor' => '__ID__'])),
                employees: @json(route('doctors.eligible-employees')),
            };
            const csrf = @json(csrf_token());
            const byId = id => document.getElementById(id);
            const modal = byId('doctorModal');
            const form = byId('doctorForm');
            const saveButton = byId('saveDoctorButton');
            const $employee = $('#doctorEmployee');
            const escapeHtml = value => $('<div>').text(String(value ?? '')).html();
            const urlFor = (template, id) => template.replace('__ID__', encodeURIComponent(id));
            let selected = null;
            let viewMode = false;
            let saving = false;
            let previousFocus = null;
            let previousOverflow = '';
            const pendingStatus = new Set();

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({icon:success ? 'success' : 'error', title:success ? 'Success' : 'Unable to Continue', text:String(message), confirmButtonColor:'var(--theme-primary)'});
                }
                const feedback = byId('doctorFeedback');
                feedback.className = 'rounded-xl border p-4 text-sm ' + (success ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800');
                feedback.textContent = message;
            }

            function safeError(xhr, fallback) {
                if ([401,419].includes(xhr.status)) return 'Your session expired. Please sign in again.';
                if (xhr.status === 403) return 'You do not have permission to perform this action.';
                if (xhr.status === 409) return xhr.responseJSON?.message || 'A conflicting doctor profile was found.';
                if (xhr.status === 422) return 'Please correct the highlighted fields.';
                return fallback;
            }

            function employeeInfo(employee) {
                byId('doctorEmployeeNo').value = employee?.employee_no || '';
                byId('doctorFullName').value = employee?.full_name || '';
                byId('doctorDepartment').value = employee?.department_name || '';
                byId('doctorPhone').value = employee?.phone || '';
                const photo = byId('doctorPhotoPreview');
                photo.classList.add('hidden');
                photo.removeAttribute('src');
                if (employee?.photo_url) {
                    photo.src = employee.photo_url;
                    photo.classList.remove('hidden');
                }
            }
            byId('doctorPhotoPreview').addEventListener('error', function () { this.classList.add('hidden'); });

            $employee.select2({
                dropdownParent:$('#doctorModal'), width:'100%', placeholder:'Search employee name or number', allowClear:true,
                ajax:{
                    url:urls.employees, dataType:'json', delay:250,
                    data:params => ({q:params.term || '', page:params.page || 1, doctor_id:selected?.id || ''}),
                    processResults:response => response,
                    transport: function (params, success, failure) {
                        const request = $.ajax(params);
                        request.then(success).fail(function (xhr) {
                            if (xhr.statusText !== 'abort') notify(safeError(xhr, 'Unable to load eligible employees.'), false);
                            failure(xhr);
                        });
                        return request;
                    },
                },
                language:{noResults:() => 'No eligible employees found'},
            });
            $employee.on('select2:select', event => employeeInfo(event.params.data));
            $employee.on('select2:clear', () => employeeInfo(null));

            $.fn.dataTable.ext.errMode = 'none';
            const text = $.fn.dataTable.render.text();
            const table = $('#doctorsTable').DataTable({
                processing:true, serverSide:true, scrollX:true, autoWidth:false,
                pageLength:10, lengthMenu:[10,25,50,100], order:[[0,'desc']],
                ajax:{url:urls.index, data:function (data) {
                    $('#doctorSearchForm').serializeArray().forEach(field => { data[field.name] = field.value; });
                }, error:xhr => notify(safeError(xhr, 'Unable to load doctors. Please try again.'), false)},
                columns:[
                    {data:null, render:(data, type, row, meta) => meta.settings._iDisplayStart + meta.row + 1},
                    {data:'employee.employee_no', render:text},
                    {data:'employee.full_name', render:text},
                    {data:'employee.department_name', defaultContent:'—', render:text},
                    {data:'specialization', defaultContent:'—', render:text},
                    {data:'medical_license_no', defaultContent:'—', render:text},
                    {data:'consultation_fee', render:fee => '$' + escapeHtml(fee)},
                    {data:'is_active', render:active => active
                        ? '<span class="rounded-full bg-emerald-50 px-2 py-1 text-emerald-700">Active</span>'
                        : '<span class="rounded-full bg-slate-100 px-2 py-1 text-slate-600">Inactive</span>'},
                    {data:null, orderable:false, searchable:false, render:function (data, type, row) {
                        let buttons = '<button type="button" data-action="view" class="doctor-action-button doctor-action-button-secondary"><i data-lucide="eye" class="h-3 w-3"></i>View</button>';
                        if (canEdit) {
                            buttons += '<button type="button" data-action="edit" class="doctor-action-button"><i data-lucide="pencil" class="h-3 w-3"></i>Edit</button>';
                            buttons += '<button type="button" data-action="status" class="doctor-action-button ' + (row.is_active ? 'doctor-action-button-danger' : 'doctor-action-button-secondary') + '">' + (row.is_active ? 'Deactivate' : 'Activate') + '</button>';
                        }
                        return '<div class="flex items-center gap-1.5 whitespace-nowrap">' + buttons + '</div>';
                    }},
                ],
                language:{emptyTable:'No doctors have been registered.', zeroRecords:'No doctors match your search.'},
                drawCallback:() => { if (window.lucide) lucide.createIcons(); },
            });

            function clearErrors() {
                form.querySelectorAll('[data-error]').forEach(node => { node.textContent = ''; node.classList.add('hidden'); });
                form.querySelectorAll('[aria-invalid]').forEach(node => node.removeAttribute('aria-invalid'));
                byId('doctorFormError').classList.add('hidden');
            }

            function openDoctor(row = null, readonly = false) {
                if (!readonly && !(row ? canEdit : canCreate)) return;
                selected = row;
                viewMode = readonly;
                form.reset();
                clearErrors();
                form.querySelectorAll('input[name], select[name]').forEach(node => { node.disabled = readonly; node.readOnly = readonly; });
                $employee.empty().append(new Option('', '', true, true));
                employeeInfo(row?.employee);
                if (row) {
                    const employee = row.employee;
                    $employee.append(new Option(employee.employee_no + ' — ' + employee.full_name, employee.id, true, true));
                    ['medical_license_no','specialization','qualification','consultation_fee','is_active'].forEach(name => {
                        form.elements[name].value = name === 'is_active' ? (row.is_active ? '1' : '0') : (row[name] ?? '');
                    });
                }
                $employee.prop('disabled', readonly || !!row?.employee_locked).trigger('change');
                byId('employeeEligibilityNote').textContent = row?.employee_locked
                    ? 'The linked employee is fixed because this doctor has consultation history.'
                    : 'Only active employees in active consultation departments are available.';
                byId('doctorModalTitle').textContent = readonly ? 'View Doctor' : (row ? 'Edit Doctor' : 'Register Doctor');
                byId('doctorRegistrationDate').textContent = row ? 'Registered: ' + (row.created_at || '—') : '';
                byId('doctorRegistrationDate').classList.toggle('hidden', !row);
                saveButton.classList.toggle('hidden', readonly);
                saveButton.textContent = row ? 'Update Doctor' : 'Save Doctor';
                previousFocus = document.activeElement;
                previousOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                modal.setAttribute('aria-hidden', 'false');
                modal.querySelector('[data-close-doctor]').focus();
                if (window.lucide) lucide.createIcons();
            }

            function closeDoctor() {
                if (saving) return;
                $employee.select2('close');
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = previousOverflow;
                previousFocus?.focus();
            }

            $('#addDoctorButton').on('click', () => openDoctor());
            $('[data-close-doctor]').on('click', closeDoctor);
            modal.addEventListener('click', event => { if (event.target === modal) closeDoctor(); });
            modal.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); closeDoctor(); }
                if (event.key !== 'Tab') return;
                const focusable = [...modal.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), [tabindex="0"]')].filter(node => node.getClientRects().length);
                const first = focusable[0], last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
                if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
            });

            $('#doctorSearchForm').on('submit', function (event) { event.preventDefault(); table.ajax.reload(); });
            $('#resetDoctorSearch').on('click', function () { byId('doctorSearchForm').reset(); table.search('').ajax.reload(); });

            $('#doctorsTable').on('click', '[data-action]', async function () {
                const row = table.row($(this).closest('tr')).data();
                if (!row) return;
                const action = this.dataset.action;
                if (action === 'view') return openDoctor(row, true);
                if (action === 'edit') return openDoctor(row);
                if (!canEdit || pendingStatus.has(row.id)) return;
                if (!window.Swal) return notify('Confirmation service unavailable. Please reload the page.', false);
                pendingStatus.add(row.id);
                this.disabled = true;
                try {
                    const result = await Swal.fire({
                        title:row.is_active ? 'Deactivate Doctor?' : 'Activate Doctor?',
                        text:row.is_active ? 'This doctor will no longer be available for future consultations. Existing records will be preserved.' : 'Make this doctor available for future consultations?',
                        icon:'question', showCancelButton:true, confirmButtonColor:'var(--theme-primary)',
                    });
                    if (!result.isConfirmed) return;
                    const response = await $.ajax({url:urlFor(urls.status, row.id), method:'PATCH', headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'}});
                    table.ajax.reload(null, false);
                    notify(response.message);
                } catch (xhr) {
                    notify(xhr.status === 422 ? Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') : safeError(xhr, 'Unable to change doctor status.'), false);
                } finally {
                    pendingStatus.delete(row.id);
                    this.disabled = false;
                }
            });

            $('#doctorForm').on('submit', function (event) {
                event.preventDefault();
                if (saving || viewMode || !(selected ? canEdit : canCreate)) return;
                clearErrors();
                const data = {};
                ['employee_id','medical_license_no','specialization','qualification','consultation_fee','is_active'].forEach(name => { data[name] = form.elements[name].value; });
                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving…';
                form.querySelectorAll('[name]').forEach(node => { node.disabled = true; });
                $.ajax({
                    url:selected ? urlFor(urls.update, selected.id) : urls.store,
                    method:selected ? 'PUT' : 'POST', data,
                    headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'},
                }).done(function (response) {
                    saving = false;
                    closeDoctor();
                    table.ajax.reload(null, !selected);
                    notify(response.message);
                }).fail(function (xhr) {
                    const errors = xhr.responseJSON?.errors || {};
                    Object.entries(errors).forEach(([field, messages]) => {
                        const node = form.querySelector('[data-error="' + field + '"]');
                        if (node) { node.textContent = messages[0]; node.classList.remove('hidden'); }
                        form.elements[field]?.setAttribute('aria-invalid', 'true');
                    });
                    byId('doctorFormError').textContent = safeError(xhr, 'Unable to save doctor. Please try again.');
                    byId('doctorFormError').classList.remove('hidden');
                    byId('doctorFormError').scrollIntoView({block:'nearest'});
                }).always(function () {
                    saving = false;
                    saveButton.disabled = false;
                    saveButton.textContent = selected ? 'Update Doctor' : 'Save Doctor';
                    form.querySelectorAll('[name]').forEach(node => { node.disabled = false; });
                    $employee.prop('disabled', !!selected?.employee_locked);
                });
            });
        });
    </script>
@endsection
