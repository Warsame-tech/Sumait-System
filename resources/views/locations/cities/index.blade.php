@extends('layouts.app')

@section('title', 'Cities Management')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $states = collect($states ?? []);
        $lookupError = (bool) ($lookupError ?? false);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    <i data-lucide="map-pin" class="h-6 w-6 text-[color:var(--theme-secondary-ink)]"></i>
                    Cities Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage cities and districts under their respective states.
                </p>
            </div>

            @if($canCreate)
                <button
                    type="button"
                    id="addCityButton"
                    class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)]
                       px-5 py-3 text-sm font-semibold text-white
                       shadow-sm hover:bg-[var(--theme-secondary)]"
                >
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add City
                </button>
            @endif
        </div>

        @if($lookupError)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Unable to load the State directory. Please contact the administrator.
            </div>
        @endif

        <div id="cityFeedback" role="status" aria-live="polite" class="hidden"></div>

        {{-- CITIES DIRECTORY --}}
        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 px-5 py-5">
                <div>
                    <h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]">
                        <i data-lucide="map" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                        City Directory
                    </h2>
                    <p class="mt-1 text-xs text-slate-500">
                        Search, filter and manage registered cities.
                    </p>
                </div>

                <div class="w-full sm:w-64">
                    <label for="cityStateFilter" class="mb-1 block text-xs font-semibold text-slate-600">
                        Filter by State
                    </label>
                    <select id="cityStateFilter" class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                        <option value="">All States</option>
                        @foreach($states as $state)
                            <option value="{{ $state->id }}">
                                {{ $state->name }}
                                {{ $state->is_active ? '' : '(Inactive)' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="w-full min-w-0 p-3 md:p-5">
                <table id="citiesTable"
                       class="display stripe hover w-full"
                       style="width:100%"
                       aria-label="Hospital city directory">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>City / District</th>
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

    {{-- SINGLE ADD / EDIT / VIEW TAILWIND MODAL --}}
    <div id="cityModal"
         class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-3 sm:p-5"
         role="dialog"
         aria-modal="true"
         aria-labelledby="cityModalTitle"
         aria-hidden="true">

        <div class="flex max-h-[92vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10">
                        <i data-lucide="map-pin" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 id="cityModalTitle" class="text-lg font-semibold">Add City</h2>
                        <p class="text-xs text-slate-200">City information</p>
                    </div>
                </div>
                <button type="button" id="closeCityModal" aria-label="Close modal"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="cityForm" class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf
                <input type="hidden" id="cityId">

                <div class="min-h-0 flex-1 overflow-y-auto">
                    <div class="grid grid-cols-1 gap-4 p-5 sm:p-6">

                        {{-- PARENT STATE --}}
                        <div>
                            <label for="cityState" class="mb-1.5 block text-sm font-medium text-slate-700">
                                State / Region <span class="text-red-500">*</span>
                            </label>
                            <select id="cityState" name="state_id" required class="w-full">
                                <option value="">Select State</option>
                                @foreach($states as $state)
                                    <option value="{{ $state->id }}"
                                            data-active="{{ $state->is_active ? '1' : '0' }}">
                                        {{ $state->name }}
                                        {{ $state->is_active ? '' : '(Inactive)' }}
                                    </option>
                                @endforeach
                            </select>
                            <p data-city-error="state_id" class="mt-1 text-xs text-red-600"></p>
                        </div>

                        {{-- CITY NAME --}}
                        <div>
                            <label for="cityName" class="mb-1.5 block text-sm font-medium text-slate-700">
                                City / District Name <span class="text-red-500">*</span>
                            </label>
                            <input type="text"
                                   id="cityName"
                                   name="name"
                                   maxlength="150"
                                   required
                                   placeholder="e.g. Mogadishu"
                                   class="w-full rounded-lg border border-slate-300
                                      px-3 py-2.5 text-sm outline-none
                                      focus:border-[var(--theme-secondary)]
                                      focus:ring-2 focus:ring-emerald-100">
                            <p data-city-error="name" class="mt-1 text-xs text-red-600"></p>
                        </div>

                        {{-- CITY CODE --}}
                        <div>
                            <label for="cityCode" class="mb-1.5 block text-sm font-medium text-slate-700">
                                City Code
                                <span class="text-xs font-normal text-slate-400">(Optional)</span>
                            </label>
                            <input type="text"
                                   id="cityCode"
                                   name="code"
                                   maxlength="20"
                                   placeholder="e.g. MOG"
                                   class="w-full rounded-lg border border-slate-300
                                      px-3 py-2.5 text-sm uppercase outline-none
                                      focus:border-[var(--theme-secondary)]">
                            <p data-city-error="code" class="mt-1 text-xs text-red-600"></p>
                        </div>

                        {{-- STATUS --}}
                        <div>
                            <label for="cityStatus" class="mb-1.5 block text-sm font-medium text-slate-700">
                                City Status <span class="text-red-500">*</span>
                            </label>
                            <select id="cityStatus"
                                    name="is_active"
                                    class="w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                            <p data-city-error="is_active" class="mt-1 text-xs text-red-600"></p>
                        </div>

                        <p id="cityViewInfo"
                           class="hidden rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
                            This information is read-only.
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 justify-end gap-3 border-t border-slate-100 bg-slate-50 px-5 py-4 sm:px-6">
                    <button type="button"
                            id="cancelCityModal"
                            class="rounded-lg border border-slate-300 bg-white px-5 py-2.5
                               text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Close
                    </button>
                    <button type="submit"
                            id="saveCityButton"
                            class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5
                               text-sm font-semibold text-white hover:bg-[var(--theme-secondary)]
                               disabled:cursor-not-allowed disabled:opacity-60">
                        Save City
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
        #citiesTable {
            width: 100% !important;
            border-collapse: collapse;
        }
        #citiesTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }
        #citiesTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }
        #citiesTable tbody tr:hover {
            background: #f8fafc;
        }
        #citiesTable_wrapper {
            width: 100%;
            min-width: 0;
        }
        #citiesTable_wrapper .dataTables_length,
        #citiesTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }
        #citiesTable_wrapper .dataTables_length select,
        #citiesTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 8px 10px;
            background: white;
            font-size: 13px;
        }
        #citiesTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }
        #citiesTable_wrapper .dataTables_info,
        #citiesTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
        }
        #citiesTable_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--theme-primary) !important;
            border-color: var(--theme-primary) !important;
            color: white !important;
            border-radius: 8px;
        }
        #cityModal .select2-container {
            width: 100% !important;
        }
        #cityModal .select2-selection--single {
            min-height: 43px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }
        #cityModal .select2-selection__rendered {
            line-height: 41px !important;
            padding-left: 12px !important;
            font-size: 13px;
        }
        #cityModal .select2-selection__arrow {
            height: 41px !important;
        }
        @media (max-width: 767px) {
            #citiesTable_wrapper .dataTables_length,
            #citiesTable_wrapper .dataTables_filter {
                float: none;
                width: 100%;
                text-align: left;
            }
            #citiesTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }
            #citiesTable_wrapper .dataTables_info,
            #citiesTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const indexUrl = @json(route('cities.index'));
            const storeUrl = @json(route('cities.store'));

            const updateUrlTemplate =
                @json(route('cities.update', ['city' => '__ID__']));

            const statusUrlTemplate =
                @json(route('cities.status', ['city' => '__ID__']));

            const csrfToken =
                document.querySelector('#cityForm input[name="_token"]').value;

            const modal = document.getElementById('cityModal');
            const form = document.getElementById('cityForm');
            const saveButton = document.getElementById('saveCityButton');
            const modalTitle = document.getElementById('cityModalTitle');
            const feedback = document.getElementById('cityFeedback');

            const stateSelect = $('#cityState');
            const stateFilter = $('#cityStateFilter');
            const nameInput = document.getElementById('cityName');
            const codeInput = document.getElementById('cityCode');
            const statusInput = document.getElementById('cityStatus');

            let saving = false;
            let viewMode = false;
            let lastFocusedElement = null;

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function bool(value) {
                return value === true ||
                    value === 1 ||
                    value === '1' ||
                    value === 'true';
            }

            function urlFor(template, id) {
                return template.replace(
                    '__ID__',
                    encodeURIComponent(id)
                );
            }

            function clearErrors() {
                document.querySelectorAll('[data-city-error]')
                    .forEach(element => {
                        element.textContent = '';
                    });
            }

            function showErrors(errors) {
                Object.entries(errors || {}).forEach(([field, messages]) => {
                    const target = document.querySelector(
                        `[data-city-error="${field}"]`
                    );
                    if (target) {
                        target.textContent = Array.isArray(messages)
                            ? String(messages[0] || '')
                            : '';
                    }
                });
            }

            function notify(message, success = true) {
                const text = String(
                    message || 'Unable to complete the operation.'
                );

                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.textContent = text;
                feedback.className = success
                    ? 'rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800'
                    : 'rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800';
            }

            function safeError(xhr, fallback) {
                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Session expired. Please sign in again.';
                }
                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }
                if (xhr.status === 422) {
                    return 'Please correct the highlighted fields.';
                }
                if (xhr.status === 409) {
                    return 'A duplicate city exists or the operation conflicts with related records.';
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
                    setTimeout(() => {
                        if (!viewMode) nameInput.focus();
                    }, 0);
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

                document.getElementById('cityId').value = '';
                stateSelect.val('').trigger('change');
                statusInput.value = '1';

                nameInput.readOnly = false;
                codeInput.readOnly = false;
                statusInput.disabled = false;
                stateSelect.prop('disabled', false);

                viewMode = false;
                saveButton.classList.remove('hidden');
                document.getElementById('cityViewInfo')
                    .classList.add('hidden');

                stateSelect.find('option[data-active="0"]')
                    .prop('disabled', true);
            }

            function fillForm(row) {
                document.getElementById('cityId').value = row.id;
                nameInput.value = row.name ?? '';
                codeInput.value = row.code ?? '';
                statusInput.value = bool(row.is_active) ? '1' : '0';

                /*
                 * Show an existing inactive parent State during
                 * View, while not offering it for new selections.
                 */
                const option = stateSelect.find('option').filter(function () {
                    return this.value === String(row.state_id);
                });

                if (option.length) option.prop('disabled', false);

                stateSelect.val(String(row.state_id)).trigger('change');
            }

            function openAdd(row = null) {
                if (!canCreate) return;

                resetForm();
                modalTitle.textContent = 'Add City';
                saveButton.textContent = 'Save City';
                setModalOpen(true);
            }

            function openEdit(row) {
                if (!canEdit || !row) return;

                resetForm();
                fillForm(row);
                modalTitle.textContent = 'Edit City';
                saveButton.textContent = 'Update City';
                setModalOpen(true);
            }

            function openView(row) {
                if (!row) return;

                resetForm();
                fillForm(row);
                viewMode = true;

                nameInput.readOnly = true;
                codeInput.readOnly = true;
                statusInput.disabled = true;
                stateSelect.prop('disabled', true).trigger('change');

                modalTitle.textContent = 'View City';
                saveButton.classList.add('hidden');
                document.getElementById('cityViewInfo')
                    .classList.remove('hidden');

                setModalOpen(true);
            }

            stateSelect.select2({
                width: '100%',
                dropdownParent: $('#cityModal'),
                placeholder: 'Select State',
                allowClear: true,
            });

            stateFilter.select2({
                width: '100%',
                placeholder: 'All States',
                allowClear: true,
            });

            const table = $('#citiesTable').DataTable({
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
                    headers: { 'Accept': 'application/json' },
                    data: function (data) {
                        data.state_id = stateFilter.val() || '';
                    },
                    error: function () {
                        notify('Unable to load cities. Please try again.', false);
                        $('#citiesTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '55px',
                        className: 'text-center',
                    },
                    {
                        data: 'name',
                        width: '25%',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'state_name',
                        width: '20%',
                        render: function (data, type, row) {
                            if (type !== 'display') return data ?? '';

                            return escapeHtml(data) +
                                (!bool(row.state_is_active)
                                    ? ' <span class="text-xs text-amber-700">(Inactive)</span>'
                                    : '');
                        },
                    },
                    {
                        data: 'code',
                        width: '10%',
                        render: function (data) {
                            return escapeHtml(data || '—');
                        },
                    },
                    {
                        data: 'is_active',
                        width: '12%',
                        render: function (data) {
                            return bool(data)
                                ? '<span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active</span>'
                                : '<span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Inactive</span>';
                        },
                    },
                    {
                        data: 'created_at',
                        width: '14%',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        width: '19%',
                        render: function (data, type, row) {
                            if (type !== 'display') return '';

                            let html = `
                        <button type="button"
                                data-action="view"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[color:var(--theme-primary-ink)] hover:bg-slate-50">
                            View
                        </button>
                    `;

                            if (canEdit) {
                                html += `
                            <button type="button"
                                    data-action="edit"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[color:var(--theme-primary-ink)] hover:bg-slate-50">
                                Edit
                            </button>
                            <button type="button"
                                    data-action="status"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                ${bool(row.is_active)
                                    ? 'Deactivate'
                                    : 'Activate'}
                            </button>
                        `;
                            }

                            return `<div class="flex items-center gap-2 whitespace-nowrap">${html}</div>`;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No cities found.',
                    zeroRecords: 'No matching cities found.',
                    processing: 'Loading cities...',
                },
            });

            stateFilter.on('change', function () {
                table.ajax.reload();
            });

            document.getElementById('addCityButton')
                ?.addEventListener('click', openAdd);

            document.getElementById('closeCityModal')
                .addEventListener('click', function () {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('cancelCityModal')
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

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || viewMode) return;

                const id = document.getElementById('cityId').value;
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

                $.ajax({
                    url: isEdit
                        ? urlFor(updateUrlTemplate, id)
                        : storeUrl,
                    method: isEdit ? 'PUT' : 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    data: {
                        state_id: stateSelect.val(),
                        name: nameInput.value.trim(),
                        code: codeInput.value.trim().toUpperCase(),
                        is_active: statusInput.value,
                    },
                    success: function (response) {
                        setModalOpen(false);
                        table.ajax.reload(null, false);
                        notify(response.message || 'City saved successfully.');
                    },
                    error: function (xhr) {
                        if (
                            xhr.status === 422 &&
                            xhr.responseJSON?.errors
                        ) {
                            showErrors(xhr.responseJSON.errors);
                        }
                        notify(
                            safeError(xhr, 'Unable to save the city. Please try again.'),
                            false
                        );
                    },
                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = isEdit
                            ? 'Update City'
                            : 'Save City';
                    },
                });
            });

            $('#citiesTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);
                    let rowData = table.row(button.closest('tr')).data();

                    if (!rowData) {
                        rowData = table.row(
                            button.closest('tr').prev()
                        ).data();
                    }

                    if (!rowData) return;

                    const action = button.data('action');

                    if (action === 'view') {
                        openView(rowData);
                        return;
                    }
                    if (action === 'edit') {
                        openEdit(rowData);
                        return;
                    }
                    if (action !== 'status' || !canEdit) return;

                    if (!window.Swal) {
                        notify('Confirmation service is unavailable.', false);
                        return;
                    }

                    const activating = !bool(rowData.is_active);

                    const result = await Swal.fire({
                        title: activating ? 'Activate City?' : 'Deactivate City?',
                        text: activating
                            ? 'This city will become available for selection when its State is active.'
                            : 'This city will no longer be offered for new selections.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, Continue',
                        cancelButtonText: 'Cancel',
                        confirmButtonColor: 'var(--theme-primary)',
                        cancelButtonColor: 'var(--theme-primary)',
                        reverseButtons: true,
                    });

                    if (!result.isConfirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url: urlFor(statusUrlTemplate, rowData.id),
                        method: 'PATCH',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                        success: function (response) {
                            table.ajax.reload(null, false);
                            notify(response.message || 'City status updated.');
                        },
                        error: function (xhr) {
                            notify(
                                safeError(xhr, 'Unable to update city status.'),
                                false
                            );
                        },
                        complete: function () {
                            button.prop('disabled', false);
                        },
                    });
                }
            );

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

            const wrapper = document.querySelector('#citiesTable_wrapper');

            if (
                wrapper?.parentElement &&
                window.ResizeObserver
            ) {
                const observer = new ResizeObserver(adjustTableWidth);
                observer.observe(wrapper.parentElement);
            }

            if (window.lucide?.createIcons) {
                window.lucide.createIcons();
            }
        });
    </script>

@endsection
