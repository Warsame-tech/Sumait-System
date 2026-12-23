@extends('layouts.app')

@section('title', 'States Management')

@section('content')

    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">

            <div>
                <h1 class="flex items-center gap-2 text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    <i data-lucide="map" class="h-6 w-6 text-[color:var(--theme-secondary-ink)]"></i>
                    States Management
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Manage states and regions for hospital master data.
                </p>
            </div>

            @if($canCreate)
                <button
                    type="button"
                    id="addStateButton"
                    class="inline-flex items-center gap-2 rounded-xl
                       bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold
                       text-white shadow-sm transition hover:bg-[var(--theme-secondary)]"
                >
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add State
                </button>
            @endif
        </div>

        {{-- SAFE MESSAGE FALLBACK --}}
        <div
            id="stateFeedback"
            class="hidden"
            role="status"
            aria-live="polite"
        ></div>

        {{-- STATE LISTING --}}
        <section
            class="w-full min-w-0 overflow-hidden rounded-2xl
               border border-slate-200 bg-white shadow-sm"
        >
            <div class="border-b border-slate-100 px-5 py-5">
                <h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]">
                    <i data-lucide="map-pin" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                    State Directory
                </h2>
                <p class="mt-1 text-xs text-slate-500">
                    Browse, search and manage registered states.
                </p>
            </div>

            <div class="w-full min-w-0 p-3 md:p-5">
                <table
                    id="statesTable"
                    class="display stripe hover w-full"
                    style="width:100%"
                    aria-label="States directory"
                >
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>State / Region</th>
                        <th>Code</th>
                        <th>Status</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- =========================================================
         SINGLE TAILWIND ADD / EDIT / VIEW MODAL
    ========================================================= --}}
    <div
        id="stateModal"
        class="fixed inset-0 z-[100] hidden items-center
           justify-center bg-slate-950/60 p-3 sm:p-5"
        role="dialog"
        aria-modal="true"
        aria-labelledby="stateModalTitle"
        aria-hidden="true"
    >
        <div
            class="flex max-h-[92vh] w-full max-w-xl flex-col
               overflow-hidden rounded-2xl bg-white shadow-2xl"
        >

            {{-- MODAL HEADER --}}
            <div
                class="flex shrink-0 items-center justify-between
                   bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6"
            >
                <div class="flex items-center gap-3">
                    <div
                        class="flex h-10 w-10 items-center justify-center
                           rounded-lg bg-white/10"
                    >
                        <i data-lucide="map" class="h-5 w-5"></i>
                    </div>

                    <div>
                        <h2
                            id="stateModalTitle"
                            class="text-lg font-semibold"
                        >
                            Add State
                        </h2>
                        <p class="text-xs text-slate-200">
                            State information
                        </p>
                    </div>
                </div>

                <button
                    id="closeStateModal"
                    type="button"
                    class="rounded-lg p-2 hover:bg-white/10"
                    aria-label="Close modal"
                >
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form
                id="stateForm"
                class="flex min-h-0 flex-1 flex-col"
                novalidate
            >
                @csrf

                <input type="hidden" id="stateId">

                <div class="min-h-0 flex-1 overflow-y-auto">
                    <div class="grid grid-cols-1 gap-4 p-5 sm:p-6">

                        {{-- STATE NAME --}}
                        <div>
                            <label
                                for="stateName"
                                class="mb-1.5 block text-sm font-medium text-slate-700"
                            >
                                State / Region Name
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                id="stateName"
                                name="name"
                                maxlength="150"
                                required
                                placeholder="e.g. Banaadir"
                                class="w-full rounded-lg border border-slate-300
                                   px-3 py-2.5 text-sm outline-none
                                   focus:border-[var(--theme-secondary)]
                                   focus:ring-2 focus:ring-emerald-100"
                            >

                            <p
                                data-state-error="name"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        {{-- STATE CODE --}}
                        <div>
                            <label
                                for="stateCode"
                                class="mb-1.5 block text-sm font-medium text-slate-700"
                            >
                                State Code
                                <span class="text-xs font-normal text-slate-400">
                                (Optional)
                            </span>
                            </label>

                            <input
                                type="text"
                                id="stateCode"
                                name="code"
                                maxlength="20"
                                placeholder="e.g. BN"
                                class="w-full rounded-lg border border-slate-300
                                   px-3 py-2.5 text-sm uppercase outline-none
                                   focus:border-[var(--theme-secondary)]
                                   focus:ring-2 focus:ring-emerald-100"
                            >

                            <p
                                data-state-error="code"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        {{-- STATUS --}}
                        <div>
                            <label
                                for="stateStatus"
                                class="mb-1.5 block text-sm font-medium text-slate-700"
                            >
                                State Status
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                id="stateStatus"
                                name="is_active"
                                class="w-full rounded-lg border border-slate-300
                                   px-3 py-2.5 text-sm outline-none
                                   focus:border-[var(--theme-secondary)]"
                            >
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>

                            <p
                                data-state-error="is_active"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        <p
                            id="stateViewInfo"
                            class="hidden rounded-lg bg-slate-50 p-3
                               text-xs text-slate-500"
                        >
                            This information is read-only.
                            Select Edit to make changes.
                        </p>
                    </div>
                </div>

                {{-- MODAL FOOTER --}}
                <div
                    class="flex shrink-0 justify-end gap-3 border-t
                       border-slate-100 bg-slate-50 px-5 py-4 sm:px-6"
                >
                    <button
                        id="cancelStateModal"
                        type="button"
                        class="rounded-lg border border-slate-300
                           bg-white px-5 py-2.5 text-sm font-medium
                           text-slate-700 hover:bg-slate-100"
                    >
                        Close
                    </button>

                    <button
                        id="saveStateButton"
                        type="submit"
                        class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5
                           text-sm font-semibold text-white
                           hover:bg-[var(--theme-secondary)]
                           disabled:cursor-not-allowed
                           disabled:opacity-60"
                    >
                        Save State
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- =========================================================
         PAGE ASSETS
    ========================================================= --}}
    <link
        rel="stylesheet"
        href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"
    >

    <style>
        #statesTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #statesTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #statesTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #statesTable tbody tr:hover {
            background: #f8fafc;
        }

        #statesTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #statesTable_wrapper .dataTables_length,
        #statesTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #statesTable_wrapper .dataTables_length select,
        #statesTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: white;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
        }

        #statesTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #statesTable_wrapper .dataTables_info,
        #statesTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #statesTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            border-color: var(--theme-primary) !important;
            color: #fff !important;
            border-radius: 8px;
        }

        @media (max-width: 767px) {
            #statesTable_wrapper .dataTables_length,
            #statesTable_wrapper .dataTables_filter {
                float: none;
                width: 100%;
                text-align: left;
            }

            #statesTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #statesTable_wrapper .dataTables_info,
            #statesTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const indexUrl = @json(route('states.index'));
            const storeUrl = @json(route('states.store'));

            const updateUrlTemplate =
                @json(route('states.update', ['state' => '__ID__']));

            const statusUrlTemplate =
                @json(route('states.status', ['state' => '__ID__']));

            const csrfToken =
                document.querySelector('#stateForm input[name="_token"]').value;

            const modal = document.getElementById('stateModal');
            const form = document.getElementById('stateForm');
            const feedback = document.getElementById('stateFeedback');
            const saveButton = document.getElementById('saveStateButton');
            const modalTitle = document.getElementById('stateModalTitle');

            const nameInput = document.getElementById('stateName');
            const codeInput = document.getElementById('stateCode');
            const statusInput = document.getElementById('stateStatus');

            let saving = false;
            let viewMode = false;
            let lastFocusedElement = null;

            function escapeHtml(value) {
                return $('<div>')
                    .text(String(value ?? ''))
                    .html();
            }

            function urlFor(template, id) {
                return template.replace(
                    '__ID__',
                    encodeURIComponent(id)
                );
            }

            function booleanValue(value) {
                return value === true ||
                    value === 1 ||
                    value === '1' ||
                    value === 'true';
            }

            function clearErrors() {
                document.querySelectorAll('[data-state-error]')
                    .forEach(element => {
                        element.textContent = '';
                    });
            }

            function showErrors(errors) {
                Object.entries(errors || {}).forEach(([field, messages]) => {
                    const target = document.querySelector(
                        `[data-state-error="${field}"]`
                    );

                    if (target) {
                        target.textContent = Array.isArray(messages)
                            ? String(messages[0] || '')
                            : '';
                    }
                });
            }

            function showMessage(message, success = true) {
                const text = String(
                    message || 'Unable to complete the operation.'
                );

                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: text,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.textContent = text;

                feedback.className = success
                    ? 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800'
                    : 'rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800';
            }

            function safeError(xhr, fallback) {
                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                if (xhr.status === 422) {
                    return 'Please correct the highlighted fields.';
                }

                if (xhr.status === 409) {
                    return 'A state with this name or code already exists, or the operation conflicts with related records.';
                }

                return fallback;
            }

            function setModalOpen(open) {
                if (open) {
                    lastFocusedElement = document.activeElement;

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    modal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';

                    setTimeout(() => nameInput.focus(), 0);
                } else {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    modal.setAttribute('aria-hidden', 'true');

                    document.body.style.overflow = '';
                    lastFocusedElement?.focus();
                }
            }

            function resetForm() {
                form.reset();
                clearErrors();

                document.getElementById('stateId').value = '';
                statusInput.value = '1';

                nameInput.readOnly = false;
                codeInput.readOnly = false;
                statusInput.disabled = false;

                viewMode = false;

                saveButton.classList.remove('hidden');
                document.getElementById('stateViewInfo')
                    .classList.add('hidden');
            }

            function openAddModal() {
                if (!canCreate) return;

                resetForm();

                modalTitle.textContent = 'Add State';
                saveButton.textContent = 'Save State';

                setModalOpen(true);
            }

            function fillForm(row) {
                document.getElementById('stateId').value =
                    row.id;

                nameInput.value = row.name ?? '';
                codeInput.value = row.code ?? '';

                statusInput.value =
                    booleanValue(row.is_active) ? '1' : '0';
            }

            function openEditModal(row) {
                if (!canEdit || !row) return;

                resetForm();
                fillForm(row);

                modalTitle.textContent = 'Edit State';
                saveButton.textContent = 'Update State';

                setModalOpen(true);
            }

            function openViewModal(row) {
                if (!row) return;

                resetForm();
                fillForm(row);

                viewMode = true;

                nameInput.readOnly = true;
                codeInput.readOnly = true;
                statusInput.disabled = true;

                modalTitle.textContent = 'View State';
                saveButton.classList.add('hidden');

                document.getElementById('stateViewInfo')
                    .classList.remove('hidden');

                setModalOpen(true);
            }

            /*
            |--------------------------------------------------------------------------
            | SERVER-SIDE DATATABLE
            |--------------------------------------------------------------------------
            */

            const table = $('#statesTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                ordering: true,
                paging: true,

                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],

                order: [[1, 'asc']],
                autoWidth: false,
                scrollX: true,
                scrollCollapse: true,
                deferRender: true,

                ajax: {
                    url: indexUrl,
                    type: 'GET',
                    headers: {
                        'Accept': 'application/json',
                    },
                    error: function () {
                        showMessage(
                            'Unable to load states. Please try again.',
                            false
                        );
                        $('#statesTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '60px',
                        className: 'text-center',
                    },
                    {
                        data: 'name',
                        render: $.fn.dataTable.render.text(),
                        width: '30%',
                    },
                    {
                        data: 'code',
                        width: '13%',
                        render: function (data, type) {
                            if (type !== 'display') {
                                return data ?? '';
                            }

                            return escapeHtml(data || '—');
                        },
                    },
                    {
                        data: 'is_active',
                        width: '14%',
                        render: function (data) {
                            return booleanValue(data)
                                ? '<span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active</span>'
                                : '<span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Inactive</span>';
                        },
                    },
                    {
                        data: 'created_at',
                        width: '17%',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        width: '25%',
                        render: function (data, type, row) {
                            if (type !== 'display') return '';

                            let buttons = `
                        <button
                            type="button"
                            data-action="view"
                            class="rounded-lg border border-slate-200
                                   px-3 py-2 text-xs font-semibold
                                   text-[color:var(--theme-primary-ink)] hover:bg-slate-50">
                            View
                        </button>
                    `;

                            if (canEdit) {
                                buttons += `
                            <button
                                type="button"
                                data-action="edit"
                                class="rounded-lg border border-slate-200
                                       px-3 py-2 text-xs font-semibold
                                       text-[color:var(--theme-primary-ink)] hover:bg-slate-50">
                                Edit
                            </button>

                            <button
                                type="button"
                                data-action="status"
                                class="rounded-lg border border-slate-200
                                       px-3 py-2 text-xs font-semibold
                                       text-slate-700 hover:bg-slate-50">
                                ${booleanValue(row.is_active)
                                    ? 'Deactivate'
                                    : 'Activate'}
                            </button>
                        `;
                            }

                            return `
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            ${buttons}
                        </div>
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No states found.',
                    zeroRecords: 'No matching states found.',
                    processing: 'Loading states...',
                },
            });

            /*
            |--------------------------------------------------------------------------
            | MODAL EVENTS
            |--------------------------------------------------------------------------
            */

            document.getElementById('addStateButton')
                ?.addEventListener('click', openAddModal);

            document.getElementById('closeStateModal')
                .addEventListener('click', function () {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('cancelStateModal')
                .addEventListener('click', function () {
                    if (!saving) setModalOpen(false);
                });

            modal.addEventListener('click', function (event) {
                if (event.target === modal && !saving) {
                    setModalOpen(false);
                }
            });

            document.addEventListener('keydown', function (event) {
                if (
                    event.key === 'Escape' &&
                    !modal.classList.contains('hidden') &&
                    !saving
                ) {
                    setModalOpen(false);
                }
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE STATE
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || viewMode) return;

                const id = document.getElementById('stateId').value;
                const isEdit = id !== '';

                if (
                    (isEdit && !canEdit) ||
                    (!isEdit && !canCreate)
                ) {
                    return;
                }

                clearErrors();

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                const payload = {
                    name: nameInput.value.trim(),
                    code: codeInput.value.trim().toUpperCase(),
                    is_active: statusInput.value,
                };

                $.ajax({
                    url: isEdit
                        ? urlFor(updateUrlTemplate, id)
                        : storeUrl,

                    method: isEdit ? 'PUT' : 'POST',

                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },

                    data: payload,

                    success: function (response) {
                        setModalOpen(false);
                        table.ajax.reload(null, false);

                        showMessage(
                            response.message ||
                            'State saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (
                            xhr.status === 422 &&
                            xhr.responseJSON?.errors
                        ) {
                            showErrors(xhr.responseJSON.errors);
                        }

                        showMessage(
                            safeError(
                                xhr,
                                'Unable to save the state. Please try again.'
                            ),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;

                        saveButton.textContent = isEdit
                            ? 'Update State'
                            : 'Save State';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | VIEW / EDIT / STATUS ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#statesTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);

                    let rowData = table
                        .row(button.closest('tr'))
                        .data();

                    if (!rowData) {
                        rowData = table.row(
                            button.closest('tr').prev()
                        ).data();
                    }

                    if (!rowData) return;

                    const action = button.data('action');

                    if (action === 'view') {
                        openViewModal(rowData);
                        return;
                    }

                    if (action === 'edit') {
                        openEditModal(rowData);
                        return;
                    }

                    if (action !== 'status' || !canEdit) {
                        return;
                    }

                    if (!window.Swal) {
                        showMessage(
                            'Confirmation service is unavailable.',
                            false
                        );
                        return;
                    }

                    const activate = !booleanValue(
                        rowData.is_active
                    );

                    const confirmation = await Swal.fire({
                        title: activate
                            ? 'Activate State?'
                            : 'Deactivate State?',

                        text: activate
                            ? 'This state will become available for selection.'
                            : 'This state will no longer be available for new selections.',

                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, Continue',
                        cancelButtonText: 'Cancel',
                        confirmButtonColor: 'var(--theme-primary)',
                        cancelButtonColor: 'var(--theme-primary)',
                        reverseButtons: true,
                    });

                    if (!confirmation.isConfirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url: urlFor(
                            statusUrlTemplate,
                            rowData.id
                        ),

                        method: 'PATCH',

                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },

                        success: function (response) {
                            table.ajax.reload(null, false);

                            showMessage(
                                response.message ||
                                'State status updated successfully.'
                            );
                        },

                        error: function (xhr) {
                            showMessage(
                                safeError(
                                    xhr,
                                    'Unable to update state status.'
                                ),
                                false
                            );
                        },

                        complete: function () {
                            button.prop('disabled', false);
                        },
                    });
                }
            );

            /*
            |--------------------------------------------------------------------------
            | RESPONSIVE DATATABLE WIDTH
            |--------------------------------------------------------------------------
            */

            let resizeScheduled = false;

            function adjustTableWidth() {
                if (resizeScheduled) return;

                resizeScheduled = true;

                requestAnimationFrame(() => {
                    resizeScheduled = false;
                    table.columns.adjust();
                });
            }

            window.addEventListener('resize', adjustTableWidth);

            const tableContainer =
                document.querySelector('#statesTable_wrapper');

            if (
                tableContainer &&
                tableContainer.parentElement &&
                window.ResizeObserver
            ) {
                const observer = new ResizeObserver(adjustTableWidth);
                observer.observe(tableContainer.parentElement);
            }

            if (window.lucide?.createIcons) {
                window.lucide.createIcons();
            }
        });
    </script>

@endsection
