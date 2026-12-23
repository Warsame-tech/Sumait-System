@extends('layouts.app')

@section('title', 'Cost Center Management')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Cost Center Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Organize hospital financial reporting by service,
                    department, and administrative responsibility.
                </p>
            </div>

            @if($canCreate)
                <button id="addCostCenter" type="button"
                        class="rounded-xl bg-[var(--theme-secondary)] px-5 py-3
                           text-sm font-semibold text-white
                           hover:bg-[var(--theme-secondary)]">
                    + Add Cost Center
                </button>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white
                p-5 shadow-sm">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label for="filterDepartment" class="cc-label">
                        Department
                    </label>
                    <select id="filterDepartment" class="cc-input">
                        <option value="">All Departments</option>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="filterStatus" class="cc-label">
                        Status
                    </label>
                    <select id="filterStatus" class="cc-input">
                        <option value="">All Statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button id="resetFilters" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Reset Filters
                    </button>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border
                border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-[color:var(--theme-primary-ink)]">
                    Cost Center Directory
                </h2>
            </div>

            <div class="p-4">
                <table id="costCentersTable"
                       class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Cost Center</th>
                        <th>Department</th>
                        <th>Parent</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- SINGLE ADD / EDIT / VIEW MODAL --}}
    <div id="costCenterModal"
         role="dialog"
         aria-modal="true"
         aria-hidden="true"
         aria-labelledby="costCenterModalTitle"
         class="fixed inset-0 z-[100] hidden items-center
            justify-center bg-slate-950/60 p-3">

        <div class="flex max-h-[94vh] w-full max-w-2xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-6 py-4 text-white">
                <div>
                    <h2 id="costCenterModalTitle"
                        class="text-lg font-bold">
                        Add Cost Center
                    </h2>
                    <p id="costCenterModalSubtitle"
                       class="mt-1 text-xs text-slate-200">
                        Create a hospital reporting center.
                    </p>
                </div>

                <button type="button" id="closeCostCenterModal"
                        aria-label="Close"
                        class="rounded-lg px-3 py-1 text-2xl">
                    &times;
                </button>
            </div>

            <form id="costCenterForm"
                  class="flex min-h-0 flex-1 flex-col"
                  novalidate>
                @csrf

                <input id="costCenterId" type="hidden">

                <div class="min-h-0 flex-1 overflow-y-auto p-6">

                    <div id="structureNotice"
                         class="mb-4 hidden rounded-lg border
                            border-amber-200 bg-amber-50
                            p-3 text-sm text-amber-800">
                        This cost center has child centers or financial
                        references. Only name and description may be edited.
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="centerCode" class="cc-label">
                                Cost Center Code *
                            </label>
                            <input id="centerCode"
                                   name="code"
                                   maxlength="30"
                                   class="cc-input"
                                   placeholder="CC-LAB"
                                   required>
                        </div>

                        <div>
                            <label for="centerName" class="cc-label">
                                Cost Center Name *
                            </label>
                            <input id="centerName"
                                   name="name"
                                   maxlength="150"
                                   class="cc-input"
                                   placeholder="Laboratory"
                                   required>
                        </div>

                        <div>
                            <label for="centerDepartment" class="cc-label">
                                Department
                            </label>
                            <select id="centerDepartment"
                                    name="department_id"
                                    class="cc-input cc-select">
                                <option value="">No Department</option>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}">
                                        {{ $department->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="centerParent" class="cc-label">
                                Parent Cost Center
                            </label>
                            <select id="centerParent"
                                    name="parent_id"
                                    class="cc-input cc-select">
                                <option value="">No Parent</option>
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="centerDescription" class="cc-label">
                                Description
                            </label>
                            <textarea id="centerDescription"
                                      name="description"
                                      maxlength="5000"
                                      rows="4"
                                      class="cc-input"></textarea>
                        </div>
                    </div>

                    <div id="centerErrors"
                         role="alert"
                         class="mt-4 hidden rounded-lg bg-red-50
                            p-3 text-sm text-red-700"></div>
                </div>

                <div class="flex shrink-0 justify-end gap-3
                        border-t border-slate-200 bg-slate-50
                        px-6 py-4">
                    <button id="cancelCostCenterModal" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Cancel
                    </button>

                    <button id="saveCostCenter" type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5
                               text-sm font-semibold text-white
                               disabled:opacity-50">
                        Save Cost Center
                    </button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">

    <style>
        .cc-label {
            display:block;
            margin-bottom:6px;
            font-size:12px;
            font-weight:600;
            color:var(--theme-primary-ink);
        }
        .cc-input {
            width:100%;
            min-height:42px;
            padding:9px 11px;
            border:1px solid var(--theme-border);
            border-radius:8px;
            background:white;
            color:var(--theme-primary-ink);
            font-size:13px;
        }
        .cc-input:focus {
            outline:none;
            border-color:var(--theme-secondary);
            box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }
        .cc-input:disabled {
            background:#f1f5f9;
            color:var(--theme-primary-ink);
        }
        #costCenterModal .select2-container {
            width:100%!important;
        }
        #costCenterModal .select2-selection--single {
            height:42px!important;
            border:1px solid var(--theme-border)!important;
            border-radius:8px!important;
        }
        #costCenterModal .select2-selection__rendered {
            line-height:40px!important;
        }
        #costCenterModal .select2-selection__arrow {
            height:40px!important;
        }
        #costCentersTable thead th {
            background:#f8fafc;
            color:var(--theme-primary-ink);
            padding:12px;
            white-space:nowrap;
            font-size:12px;
        }
        #costCentersTable tbody td {
            padding:11px;
            font-size:12px;
        }
        .cc-action {
            display:inline-block;
            margin:2px;
            padding:6px 10px;
            border:1px solid var(--theme-border);
            border-radius:7px;
            background:white;
            font-size:11px;
            font-weight:600;
            white-space:nowrap;
        }
        .cc-action:hover:not(:disabled) {
            background:#f1f5f9;
        }
        .cc-action:disabled {
            opacity:.5;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const el = id => document.getElementById(id);
            const csrf = @json(csrf_token());
            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const urls = {
                index: @json(route('accounting.cost-centers.index')),
                store: @json(route('accounting.cost-centers.store')),
                update: @json(route('accounting.cost-centers.update', ['costCenter' => '__ID__'])),
                status: @json(route('accounting.cost-centers.status', ['costCenter' => '__ID__'])),
                options: @json(route('accounting.cost-centers.options')),
            };

            const urlFor = (url, id) =>
                url.replace('__ID__', encodeURIComponent(id));

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            const modal = el('costCenterModal');
            const form = el('costCenterForm');
            const saveButton = el('saveCostCenter');

            let mode = 'create';
            let selected = null;
            let saving = false;

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon:success ? 'success' : 'error',
                        title:success ? 'Success' : 'Unable to Continue',
                        text:String(message),
                        confirmButtonColor:'var(--theme-primary)',
                    });
                }

                alert(message);
                return Promise.resolve();
            }

            async function confirmAction(title, message) {
                if (!window.Swal) {
                    await notify('Confirmation service unavailable.', false);
                    return false;
                }

                const result = await Swal.fire({
                    title,
                    text:message,
                    icon:'question',
                    showCancelButton:true,
                    confirmButtonColor:'var(--theme-primary)',
                });

                return result.isConfirmed;
            }

            $('#centerDepartment, #centerParent').select2({
                dropdownParent:$('#costCenterModal'),
                width:'100%',
            });

            function setSelect(id, value) {
                $('#' + id)
                    .val(value === null || value === undefined
                        ? '' : String(value))
                    .trigger('change.select2');
            }

            function clearErrors() {
                el('centerErrors').textContent = '';
                el('centerErrors').classList.add('hidden');
            }

            function resetForm() {
                form.reset();
                clearErrors();

                mode = 'create';
                selected = null;

                el('costCenterId').value = '';

                for (const field of form.elements) {
                    field.disabled = false;
                    field.readOnly = false;
                }

                $('#centerDepartment, #centerParent')
                    .prop('disabled', false)
                    .trigger('change.select2');

                el('structureNotice').classList.add('hidden');

                saveButton.classList.remove('hidden');
                saveButton.disabled = false;
                saveButton.textContent = 'Save Cost Center';
            }

            function openModal() {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }

            function closeModal() {
                if (saving) return;

                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }

            function loadParents(selectedParent = '', ownId = '') {
                return $.ajax({
                    url:urls.options,
                    method:'GET',
                    headers:{Accept:'application/json'},
                }).then(function (response) {
                    const select = el('centerParent');
                    select.innerHTML = '<option value="">No Parent</option>';

                    (response.data || []).forEach(center => {
                        if (String(center.id) === String(ownId)) return;

                        const option = new Option(
                            `${center.code} — ${center.name}`,
                            center.id
                        );

                        select.add(option);
                    });

                    setSelect('centerParent', selectedParent);
                });
            }

            function addCenter() {
                if (!canCreate) return;

                resetForm();

                el('costCenterModalTitle').textContent =
                    'Add Cost Center';

                el('costCenterModalSubtitle').textContent =
                    'Create a hospital financial reporting center.';

                loadParents().then(openModal).catch(() =>
                    notify('Unable to load parent cost centers.', false)
                );
            }

            function fillForm(row) {
                el('costCenterId').value = row.id;
                el('centerCode').value = row.code;
                el('centerName').value = row.name;
                el('centerDescription').value = row.description || '';
                setSelect('centerDepartment', row.department_id);
            }

            function editCenter(row) {
                if (!canEdit) return;

                resetForm();
                mode = 'edit';
                selected = row;
                fillForm(row);

                el('costCenterModalTitle').textContent =
                    'Edit Cost Center';

                el('costCenterModalSubtitle').textContent =
                    'Update hospital financial reporting details.';

                loadParents(row.parent_id, row.id).then(function () {
                    if (row.structure_locked) {
                        ['centerCode', 'centerDepartment', 'centerParent']
                            .forEach(id => {
                                el(id).disabled = true;
                            });

                        $('#centerDepartment, #centerParent')
                            .trigger('change.select2');

                        el('structureNotice').classList.remove('hidden');
                    }

                    saveButton.textContent = 'Update Cost Center';
                    openModal();
                }).catch(() =>
                    notify('Unable to load parent cost centers.', false)
                );
            }

            function viewCenter(row) {
                resetForm();
                mode = 'view';
                selected = row;
                fillForm(row);

                el('costCenterModalTitle').textContent =
                    'Cost Center Details';

                el('costCenterModalSubtitle').textContent =
                    row.code + ' — ' + row.name;

                loadParents(row.parent_id, row.id).then(function () {
                    for (const field of form.elements) {
                        field.disabled = true;
                        field.readOnly = true;
                    }

                    $('#centerDepartment, #centerParent')
                        .trigger('change.select2');

                    saveButton.classList.add('hidden');
                    openModal();
                }).catch(() =>
                    notify('Unable to load cost center details.', false)
                );
            }

            const table = $('#costCentersTable').DataTable({
                processing:true,
                serverSide:true,
                pageLength:10,
                lengthMenu:[10,25,50,100],
                scrollX:true,
                autoWidth:false,
                order:[[0,'asc']],

                ajax:{
                    url:urls.index,
                    method:'GET',
                    headers:{Accept:'application/json'},
                    data:function (data) {
                        data.department_id = el('filterDepartment').value;
                        data.active = el('filterStatus').value;
                    },
                    error:function (xhr) {
                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to load cost centers.',
                            false
                        );
                    },
                },

                columns:[
                    {
                        data:'code',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'name',
                        render:function (value, type, row) {
                            if (type !== 'display') return value ?? '';

                            const tag = row.is_system
                                ? '<span class="ml-2 rounded bg-slate-100 px-2 py-1 text-[10px]">System</span>'
                                : '';

                            return '<span class="font-semibold text-[color:var(--theme-primary-ink)]">' +
                                escapeHtml(value) + '</span>' + tag;
                        },
                    },
                    {
                        data:'department',
                        render:value => escapeHtml(value || '—'),
                    },
                    {
                        data:'parent',
                        render:value => escapeHtml(value || '—'),
                    },
                    {
                        data:'is_active',
                        render:value => value
                            ? '<span class="font-bold text-emerald-700">Active</span>'
                            : '<span class="font-bold text-red-700">Inactive</span>',
                    },
                    {
                        data:null,
                        orderable:false,
                        searchable:false,
                        render:function (value, type, row) {
                            if (type !== 'display') return '';

                            let html =
                                '<button type="button" class="cc-action" data-action="view">View</button>';

                            if (canEdit) {
                                html +=
                                    '<button type="button" class="cc-action text-[color:var(--theme-secondary-ink)]" data-action="edit">Edit</button>';

                                html +=
                                    '<button type="button" class="cc-action text-amber-700" data-action="status">' +
                                    (row.is_active ? 'Deactivate' : 'Activate') +
                                    '</button>';
                            }

                            return '<div class="flex flex-wrap">' +
                                html + '</div>';
                        },
                    },
                ],
            });

            function reload() {
                table.ajax.reload(null, false);
            }

            el('filterDepartment').addEventListener('change', reload);
            el('filterStatus').addEventListener('change', reload);

            el('resetFilters').addEventListener('click', function () {
                el('filterDepartment').value = '';
                el('filterStatus').value = '';
                table.search('');
                reload();
            });

            el('addCostCenter')?.addEventListener('click', addCenter);
            el('closeCostCenterModal').addEventListener('click', closeModal);
            el('cancelCostCenterModal').addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;

                const editing = mode === 'edit';

                if ((editing && !canEdit) || (!editing && !canCreate)) {
                    return;
                }

                clearErrors();

                const payload = new FormData();

                payload.append('name', el('centerName').value.trim());
                payload.append(
                    'description',
                    el('centerDescription').value
                );

                if (!editing || !selected.structure_locked) {
                    payload.append('code', el('centerCode').value.trim());
                    payload.append(
                        'department_id',
                        el('centerDepartment').value
                    );
                    payload.append(
                        'parent_id',
                        el('centerParent').value
                    );
                }

                if (editing) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url:editing
                        ? urlFor(urls.update, selected.id)
                        : urls.store,
                    method:'POST',
                    data:payload,
                    processData:false,
                    contentType:false,
                    headers:{
                        'X-CSRF-TOKEN':csrf,
                        Accept:'application/json',
                    },
                    success:async function (response) {
                        saving = false;
                        closeModal();
                        reload();
                        await notify(response.message || 'Cost center saved.');
                    },
                    error:function (xhr) {
                        const errors = xhr.responseJSON?.errors || {};
                        const messages = Object.values(errors).flat();

                        if (messages.length) {
                            el('centerErrors').textContent =
                                messages.join(' ');
                            el('centerErrors').classList.remove('hidden');
                        }

                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to save cost center.',
                            false
                        );
                    },
                    complete:function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = editing
                            ? 'Update Cost Center'
                            : 'Save Cost Center';
                    },
                });
            });

            $('#costCentersTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);

                    let row = table.row(
                        button.closest('tr')
                    ).data();

                    if (!row) {
                        row = table.row(
                            button.closest('tr').prev()
                        ).data();
                    }

                    if (!row) return;

                    const action = button.data('action');

                    if (action === 'view') {
                        viewCenter(row);
                        return;
                    }

                    if (action === 'edit') {
                        editCenter(row);
                        return;
                    }

                    if (action !== 'status' || !canEdit) return;

                    const confirmed = await confirmAction(
                        row.is_active
                            ? 'Deactivate Cost Center?'
                            : 'Activate Cost Center?',
                        row.code + ' — ' + row.name
                    );

                    if (!confirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url:urlFor(urls.status, row.id),
                        method:'PATCH',
                        headers:{
                            'X-CSRF-TOKEN':csrf,
                            Accept:'application/json',
                        },
                        success:function (response) {
                            reload();
                            notify(
                                response.message ||
                                'Cost center status updated.'
                            );
                        },
                        error:function (xhr) {
                            notify(
                                xhr.responseJSON?.message ||
                                'Unable to change cost center status.',
                                false
                            );
                        },
                        complete:function () {
                            button.prop('disabled', false);
                        },
                    });
                }
            );
        });
    </script>
@endsection
