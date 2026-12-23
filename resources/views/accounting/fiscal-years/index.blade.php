@extends('layouts.app')

@section('title', 'Fiscal Year Management')

@section('content')

    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $canApprove = (bool) ($canApprove ?? false);
        $canPost = (bool) ($canPost ?? false);
    @endphp

    <div class="w-full max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Fiscal Year Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Configure financial years, control accounting dates
                    and manage fiscal-year lifecycle.
                </p>
            </div>

            @if($canCreate)
                <button type="button" id="addFiscalYear"
                        class="rounded-xl bg-[var(--theme-secondary)] px-5 py-3
                           text-sm font-semibold text-white
                           hover:bg-[var(--theme-secondary)]">
                    + Add Fiscal Year
                </button>
            @endif
        </div>

        {{-- INFO CARDS --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold text-slate-500">
                    Total Fiscal Years
                </p>
                <p id="fyTotal" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    —
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold text-slate-500">
                    Current Open Year
                </p>
                <p id="fyCurrent" class="mt-2 text-lg font-bold text-[color:var(--theme-secondary-ink)]">
                    —
                </p>
            </div>

            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <p class="text-xs font-semibold text-slate-500">
                    Accounting Currency
                </p>
                <p class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    USD
                </p>
            </div>
        </div>

        {{-- FILTERS --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-end gap-4">
                <div class="min-w-[220px]">
                    <label class="fy-label" for="filterFiscalStatus">
                        Fiscal Year Status
                    </label>
                    <select id="filterFiscalStatus" class="fy-input">
                        <option value="">All Statuses</option>
                        <option value="draft">Draft</option>
                        <option value="open">Open</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>

                <button type="button" id="resetFiscalFilters"
                        class="rounded-lg border border-slate-300
                           px-5 py-2.5 text-sm font-medium">
                    Reset Filters
                </button>
            </div>
        </section>

        {{-- DATA TABLE --}}
        <section class="overflow-hidden rounded-2xl border
                    border-slate-200 bg-white shadow-sm">

            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-[color:var(--theme-primary-ink)]">
                    Financial Years
                </h2>
            </div>

            <div class="p-4">
                <table id="fiscalYearsTable"
                       class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Financial Year</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Status</th>
                        <th>Current</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ADD / EDIT / VIEW MODAL --}}
    <div id="fiscalYearModal"
         role="dialog"
         aria-modal="true"
         aria-hidden="true"
         aria-labelledby="fiscalModalTitle"
         class="fixed inset-0 z-[100] hidden items-center justify-center
            bg-slate-950/60 p-3">

        <div class="flex max-h-[95vh] w-full max-w-2xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-6 py-4 text-white">
                <div>
                    <h2 id="fiscalModalTitle"
                        class="text-lg font-bold">
                        Add Fiscal Year
                    </h2>
                    <p id="fiscalModalSubtitle"
                       class="mt-1 text-xs text-slate-200">
                        Configure a new financial year.
                    </p>
                </div>

                <button type="button"
                        id="closeFiscalModal"
                        aria-label="Close"
                        class="rounded-lg px-3 py-2 text-xl hover:bg-white/10">
                    &times;
                </button>
            </div>

            <form id="fiscalYearForm"
                  class="flex min-h-0 flex-1 flex-col"
                  novalidate>
                @csrf

                <input type="hidden" id="fiscalYearId">

                <div class="min-h-0 flex-1 overflow-y-auto p-6">
                    <div id="fyLockedNotice"
                         class="mb-4 hidden rounded-lg border
                            border-amber-200 bg-amber-50 p-3
                            text-sm text-amber-800">
                        This fiscal year is protected.
                        Open and closed financial years cannot be
                        edited through this form.
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                        <div>
                            <label class="fy-label" for="fiscalCode">
                                Fiscal Year Code *
                            </label>
                            <input type="text"
                                   id="fiscalCode"
                                   name="code"
                                   maxlength="20"
                                   placeholder="FY2027"
                                   class="fy-input"
                                   required>
                        </div>

                        <div>
                            <label class="fy-label" for="fiscalName">
                                Fiscal Year Name *
                            </label>
                            <input type="text"
                                   id="fiscalName"
                                   name="name"
                                   maxlength="100"
                                   placeholder="Financial Year 2027"
                                   class="fy-input"
                                   required>
                        </div>

                        <div>
                            <label class="fy-label" for="fiscalStartDate">
                                Start Date *
                            </label>
                            <input type="date"
                                   id="fiscalStartDate"
                                   name="start_date"
                                   class="fy-input"
                                   required>
                        </div>

                        <div>
                            <label class="fy-label" for="fiscalEndDate">
                                End Date *
                            </label>
                            <input type="date"
                                   id="fiscalEndDate"
                                   name="end_date"
                                   class="fy-input"
                                   required>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="fy-label" for="fiscalNotes">
                                Notes
                            </label>
                            <textarea id="fiscalNotes"
                                      name="notes"
                                      maxlength="5000"
                                      rows="4"
                                      class="fy-input"
                                      placeholder="Additional information"></textarea>
                        </div>

                        <div class="sm:col-span-2">
                            <p class="rounded-lg bg-slate-50 p-3
                                  text-xs text-slate-600">
                                All fiscal years begin in Draft status.
                                Opening and closing require separate,
                                authorized actions.
                            </p>
                        </div>
                    </div>

                    <div id="fiscalErrors"
                         role="alert"
                         class="mt-4 hidden rounded-lg bg-red-50
                            p-3 text-sm text-red-700"></div>
                </div>

                <div class="flex shrink-0 justify-end gap-3
                        border-t border-slate-200
                        bg-slate-50 px-6 py-4">

                    <button id="cancelFiscalModal"
                            type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Cancel
                    </button>

                    <button id="saveFiscalYear"
                            type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5
                               text-sm font-semibold text-white
                               hover:bg-[var(--theme-secondary)]
                               disabled:opacity-50">
                        Save Fiscal Year
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- PAGE ASSETS --}}
    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <style>
        .fy-label {
            display: block;
            margin-bottom: 6px;
            font-size: 12px;
            font-weight: 600;
            color:var(--theme-primary-ink);
        }

        .fy-input {
            display: block;
            width: 100%;
            min-height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 9px;
            padding: 9px 11px;
            background: #fff;
            font-size: 13px;
            color:var(--theme-primary-ink);
        }

        .fy-input:focus {
            outline: none;
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        .fy-input:disabled {
            background: #f1f5f9;
            color:var(--theme-primary-ink);
        }

        #fiscalYearsTable {
            width: 100% !important;
        }

        #fiscalYearsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            padding: 12px;
            font-size: 12px;
            white-space: nowrap;
        }

        #fiscalYearsTable tbody td {
            padding: 12px;
            font-size: 12px;
        }

        .fy-action {
            display: inline-flex;
            align-items: center;
            margin: 2px;
            padding: 6px 10px;
            border: 1px solid var(--theme-border);
            border-radius: 7px;
            font-size: 11px;
            font-weight: 600;
            white-space: nowrap;
            background: white;
        }

        .fy-action:hover:not(:disabled) {
            background: #f1f5f9;
        }

        .fy-action:disabled {
            opacity: .5;
            cursor: not-allowed;
        }

        .fy-badge {
            display: inline-flex;
            align-items: center;
            border-radius: 9999px;
            padding: 4px 10px;
            font-size: 11px;
            font-weight: 700;
        }

        .fy-draft {
            background: #f1f5f9;
            color:var(--theme-primary-ink);
        }

        .fy-open {
            background: color-mix(in srgb, var(--theme-secondary) 10%, white);
            color:var(--theme-secondary-ink);
        }

        .fy-closed {
            background: color-mix(in srgb, var(--theme-accent) 10%, white);
            color:var(--theme-accent-ink);
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const byId = id => document.getElementById(id);

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const canApprove = @json($canApprove);
            const canPost = @json($canPost);

            const routes = {
                index: @json(route('accounting.fiscal-years.index')),
                store: @json(route('accounting.fiscal-years.store')),
                update: @json(route('accounting.fiscal-years.update', ['fiscalYear' => '__ID__'])),
                open: @json(route('accounting.fiscal-years.open', ['fiscalYear' => '__ID__'])),
                close: @json(route('accounting.fiscal-years.close', ['fiscalYear' => '__ID__'])),
            };

            const csrf = @json(csrf_token());

            const modal = byId('fiscalYearModal');
            const form = byId('fiscalYearForm');
            const saveButton = byId('saveFiscalYear');

            let mode = 'create';
            let selected = null;
            let saving = false;

            const urlFor = (template, id) =>
                template.replace('__ID__', encodeURIComponent(id));

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: String(message),
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                alert(message);
                return Promise.resolve();
            }

            async function confirmAction(title, description) {
                if (!window.Swal) {
                    await notify('Confirmation service is unavailable.', false);
                    return false;
                }

                const result = await Swal.fire({
                    title,
                    text: description,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'var(--theme-primary)',
                    confirmButtonText: 'Yes, Continue',
                    cancelButtonText: 'Cancel',
                });

                return result.isConfirmed;
            }

            function clearErrors() {
                byId('fiscalErrors').textContent = '';
                byId('fiscalErrors').classList.add('hidden');
            }

            function showErrors(xhr) {
                const errors = xhr.responseJSON?.errors || {};
                const messages = Object.values(errors).flat();

                if (!messages.length) return;

                byId('fiscalErrors').textContent = messages.join(' ');
                byId('fiscalErrors').classList.remove('hidden');
            }

            function resetForm() {
                form.reset();
                clearErrors();

                mode = 'create';
                selected = null;

                byId('fiscalYearId').value = '';

                for (const field of form.elements) {
                    field.disabled = false;
                    field.readOnly = false;
                }

                saveButton.classList.remove('hidden');
                saveButton.disabled = false;
                saveButton.textContent = 'Save Fiscal Year';

                byId('fyLockedNotice').classList.add('hidden');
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

            function fillForm(row) {
                byId('fiscalYearId').value = row.id;
                byId('fiscalCode').value = row.code;
                byId('fiscalName').value = row.name;
                byId('fiscalStartDate').value = row.start_date;
                byId('fiscalEndDate').value = row.end_date;
                byId('fiscalNotes').value = row.notes || '';
            }

            function addYear() {
                if (!canCreate) return;

                resetForm();
                mode = 'create';

                byId('fiscalModalTitle').textContent =
                    'Add Fiscal Year';

                byId('fiscalModalSubtitle').textContent =
                    'Create a new draft fiscal year.';

                openModal();
            }

            function editYear(row) {
                if (!canEdit || row.status !== 'draft') return;

                resetForm();
                mode = 'edit';
                selected = row;

                fillForm(row);

                byId('fiscalModalTitle').textContent =
                    'Edit Fiscal Year';

                byId('fiscalModalSubtitle').textContent =
                    'Update draft financial-year information.';

                saveButton.textContent = 'Update Fiscal Year';

                openModal();
            }

            function viewYear(row) {
                resetForm();

                mode = 'view';
                selected = row;

                fillForm(row);

                byId('fiscalModalTitle').textContent =
                    'Fiscal Year Details';

                byId('fiscalModalSubtitle').textContent =
                    row.code + ' — ' + row.status.toUpperCase();

                for (const field of form.elements) {
                    field.disabled = true;
                    field.readOnly = true;
                }

                saveButton.classList.add('hidden');

                if (row.status !== 'draft') {
                    byId('fyLockedNotice').classList.remove('hidden');
                }

                openModal();
            }

            const table = $('#fiscalYearsTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                paging: true,
                ordering: true,
                scrollX: true,
                autoWidth: false,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                order: [[2, 'desc']],

                ajax: {
                    url: routes.index,
                    method: 'GET',
                    headers: { Accept: 'application/json' },
                    data: function (data) {
                        data.status = byId('filterFiscalStatus').value;
                    },
                    dataSrc: function (response) {
                        byId('fyTotal').textContent =
                            response.recordsTotal ?? 0;

                        // Current-year information is derived from
                        // an unfiltered lookup when necessary.
                        // The table only displays the requested page.
                        return response.data || [];
                    },
                    error: function () {
                        notify('Unable to load fiscal years.', false);
                    },
                },

                columns: [
                    {
                        data: 'code',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'name',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'start_date',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'end_date',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'status',
                        render: function (value) {
                            const classes = {
                                draft: 'fy-draft',
                                open: 'fy-open',
                                closed: 'fy-closed',
                            };

                            return '<span class="fy-badge ' +
                                (classes[value] || 'fy-draft') + '">' +
                                escapeHtml(String(value).toUpperCase()) +
                                '</span>';
                        },
                    },
                    {
                        data: 'is_current',
                        render: function (value) {
                            return value
                                ? '<span class="font-bold text-[color:var(--theme-secondary-ink)]">Yes</span>'
                                : '<span class="text-slate-400">No</span>';
                        },
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (value, type, row) {
                            if (type !== 'display') return '';

                            let actions = `
                        <button type="button"
                                class="fy-action text-[color:var(--theme-primary-ink)]"
                                data-action="view">
                            View
                        </button>
                    `;

                            if (row.status === 'draft') {
                                if (canEdit) {
                                    actions += `
                                <button type="button"
                                        class="fy-action text-[color:var(--theme-secondary-ink)]"
                                        data-action="edit">
                                    Edit
                                </button>
                            `;
                                }

                                if (canApprove) {
                                    actions += `
                                <button type="button"
                                        class="fy-action text-blue-700"
                                        data-action="open">
                                    Open Year
                                </button>
                            `;
                                }
                            }

                            if (row.status === 'open' && canPost) {
                                actions += `
                            <button type="button"
                                    class="fy-action text-amber-700"
                                    data-action="close">
                                Close Year
                            </button>
                        `;
                            }

                            return '<div class="flex flex-wrap">' +
                                actions + '</div>';
                        },
                    },
                ],
            });

            function reloadTable() {
                table.ajax.reload(null, false);
            }

            byId('filterFiscalStatus').addEventListener(
                'change',
                reloadTable
            );

            byId('resetFiscalFilters').addEventListener('click', () => {
                byId('filterFiscalStatus').value = '';
                table.search('');
                reloadTable();
            });

            byId('addFiscalYear')?.addEventListener('click', addYear);

            byId('closeFiscalModal').addEventListener('click', closeModal);
            byId('cancelFiscalModal').addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            document.addEventListener('keydown', event => {
                if (event.key === 'Escape' &&
                    !modal.classList.contains('hidden')) {
                    closeModal();
                }
            });

            /*
            |--------------------------------------------------------------------------
            | ADD / UPDATE
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;

                const editing = mode === 'edit';

                if (
                    (editing && !canEdit) ||
                    (!editing && !canCreate)
                ) return;

                clearErrors();

                const payload = new FormData(form);

                if (editing) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: editing
                        ? urlFor(routes.update, selected.id)
                        : routes.store,

                    method: 'POST',
                    data: payload,
                    processData: false,
                    contentType: false,

                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                    },

                    success: async function (response) {
                        saving = false;
                        closeModal();

                        reloadTable();

                        await notify(
                            response.message ||
                            'Fiscal year saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        showErrors(xhr);

                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to save fiscal year.',
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = editing
                            ? 'Update Fiscal Year'
                            : 'Save Fiscal Year';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | VIEW / EDIT / OPEN / CLOSE
            |--------------------------------------------------------------------------
            */

            $('#fiscalYearsTable tbody').on(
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
                        viewYear(row);
                        return;
                    }

                    if (action === 'edit') {
                        editYear(row);
                        return;
                    }

                    if (!['open', 'close'].includes(action)) return;

                    if (action === 'open' && !canApprove) return;
                    if (action === 'close' && !canPost) return;

                    const confirmed = await confirmAction(
                        action === 'open'
                            ? 'Open Fiscal Year?'
                            : 'Close Fiscal Year?',
                        action === 'open'
                            ? `Open ${row.code} for accounting transactions?`
                            : `Attempt to close ${row.code}? All periods, journals and year-end controls must be completed.`
                    );

                    if (!confirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url: urlFor(routes[action], row.id),
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            Accept: 'application/json',
                        },

                        success: function (response) {
                            reloadTable();
                            notify(
                                response.message ||
                                'Fiscal year updated.'
                            );
                        },

                        error: function (xhr) {
                            notify(
                                xhr.responseJSON?.message ||
                                'Unable to change fiscal year status.',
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
            | CURRENT FISCAL YEAR DISPLAY
            |--------------------------------------------------------------------------
            |
            | A summary endpoint would be ideal for larger datasets.
            | For now this read retrieves the open fiscal year via the
            | same server-side DataTables endpoint.
            |
            */

            function loadCurrentYear() {
                $.ajax({
                    url: routes.index,
                    method: 'GET',
                    data: {
                        draw: 1,
                        start: 0,
                        length: 10,
                        status: 'open',
                    },
                    headers: { Accept: 'application/json' },

                    success: function (response) {
                        const current = (response.data || [])
                            .find(year => year.is_current);

                        byId('fyCurrent').textContent =
                            current ? current.code : 'None';
                    },

                    error: function () {
                        byId('fyCurrent').textContent = 'Unavailable';
                    },
                });
            }

            table.on('draw', loadCurrentYear);
            loadCurrentYear();
        });
    </script>

@endsection
