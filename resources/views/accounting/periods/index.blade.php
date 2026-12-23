@extends('layouts.app')

@section('title', 'Accounting Periods')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $canApprove = (bool) ($canApprove ?? false);
        $canPost = (bool) ($canPost ?? false);
    @endphp

    <div class="w-full max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Accounting Periods
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage monthly accounting dates and posting controls.
                </p>
            </div>

            @if($canCreate)
                <div class="flex flex-wrap gap-2">
                    <button type="button" id="generatePeriodsButton"
                            class="rounded-xl border border-[var(--theme-secondary)]
                               px-4 py-2.5 text-sm font-semibold
                               text-[color:var(--theme-secondary-ink)] hover:bg-emerald-50">
                        Generate Monthly Periods
                    </button>
                    <button type="button" id="addPeriodButton"
                            class="rounded-xl bg-[var(--theme-secondary)] px-4 py-2.5
                               text-sm font-semibold text-white">
                        + Add Period
                    </button>
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div>
                    <label class="ap-label" for="filterYear">
                        Fiscal Year
                    </label>
                    <select id="filterYear" class="ap-input">
                        <option value="">All Fiscal Years</option>
                        @foreach($fiscalYears as $year)
                            <option value="{{ $year->id }}">
                                {{ $year->code }} — {{ $year->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="ap-label" for="filterStatus">
                        Status
                    </label>
                    <select id="filterStatus" class="ap-input">
                        <option value="">All Statuses</option>
                        <option value="draft">Draft</option>
                        <option value="open">Open</option>
                        <option value="closed">Closed</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button type="button" id="resetFilters"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm font-medium">
                        Reset Filters
                    </button>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200
                bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-[color:var(--theme-primary-ink)]">
                    Accounting Period Directory
                </h2>
            </div>
            <div class="p-4">
                <table id="periodsTable"
                       class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Code</th>
                        <th>Period</th>
                        <th>Fiscal Year</th>
                        <th>No.</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- PERIOD MODAL --}}
    <div id="periodModal"
         class="fixed inset-0 z-[100] hidden items-center
            justify-center bg-slate-950/60 p-3"
         role="dialog"
         aria-modal="true"
         aria-hidden="true"
         aria-labelledby="periodModalTitle">

        <div class="flex max-h-[94vh] w-full max-w-2xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex items-center justify-between
                    bg-[var(--theme-primary)] px-6 py-4 text-white">
                <div>
                    <h2 id="periodModalTitle" class="text-lg font-bold">
                        Add Accounting Period
                    </h2>
                    <p id="periodModalSubtitle"
                       class="mt-1 text-xs text-slate-200">
                        Configure period details.
                    </p>
                </div>
                <button id="closePeriodModal" type="button"
                        aria-label="Close"
                        class="rounded-lg px-3 py-1 text-2xl">
                    &times;
                </button>
            </div>

            <form id="periodForm"
                  class="flex min-h-0 flex-1 flex-col"
                  novalidate>
                @csrf

                <input id="periodId" type="hidden">

                <div class="min-h-0 flex-1 overflow-y-auto p-6">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label for="periodYear" class="ap-label">
                                Fiscal Year *
                            </label>
                            <select id="periodYear"
                                    name="fiscal_year_id"
                                    class="ap-input ap-select" required>
                                <option value="">Select Fiscal Year</option>
                                @foreach($fiscalYears as $year)
                                    @if($year->status !== 'closed')
                                        <option value="{{ $year->id }}">
                                            {{ $year->code }} — {{ $year->name }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="periodNumber" class="ap-label">
                                Period Number *
                            </label>
                            <input type="number"
                                   id="periodNumber"
                                   name="period_number"
                                   min="1"
                                   max="366"
                                   class="ap-input" required>
                        </div>

                        <div>
                            <label for="periodCode" class="ap-label">
                                Period Code *
                            </label>
                            <input type="text"
                                   id="periodCode"
                                   name="code"
                                   maxlength="40"
                                   placeholder="FY2026-P01"
                                   class="ap-input" required>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="periodName" class="ap-label">
                                Period Name *
                            </label>
                            <input type="text"
                                   id="periodName"
                                   name="name"
                                   maxlength="120"
                                   placeholder="January 2026"
                                   class="ap-input" required>
                        </div>

                        <div>
                            <label for="periodStart" class="ap-label">
                                Start Date *
                            </label>
                            <input type="date"
                                   id="periodStart"
                                   name="start_date"
                                   class="ap-input" required>
                        </div>

                        <div>
                            <label for="periodEnd" class="ap-label">
                                End Date *
                            </label>
                            <input type="date"
                                   id="periodEnd"
                                   name="end_date"
                                   class="ap-input" required>
                        </div>

                        <div class="sm:col-span-2">
                            <label for="periodNotes" class="ap-label">
                                Notes
                            </label>
                            <textarea id="periodNotes"
                                      name="notes"
                                      rows="3"
                                      maxlength="5000"
                                      class="ap-input"></textarea>
                        </div>
                    </div>

                    <div id="periodErrors"
                         role="alert"
                         class="mt-4 hidden rounded-lg bg-red-50 p-3
                            text-sm text-red-700"></div>
                </div>

                <div class="flex justify-end gap-3 border-t
                        border-slate-100 bg-slate-50 px-6 py-4">
                    <button type="button" id="cancelPeriodModal"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Cancel
                    </button>

                    <button type="submit" id="savePeriodButton"
                            class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5
                               text-sm font-semibold text-white
                               disabled:opacity-50">
                        Save Period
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
        .ap-label {
            display:block;
            margin-bottom:6px;
            font-size:12px;
            font-weight:600;
            color:var(--theme-primary-ink);
        }
        .ap-input {
            width:100%;
            min-height:42px;
            border:1px solid var(--theme-border);
            border-radius:8px;
            background:white;
            padding:9px 11px;
            font-size:13px;
            color:var(--theme-primary-ink);
        }
        .ap-input:focus {
            outline:none;
            border-color:var(--theme-secondary);
        }
        .ap-input:disabled {
            background:#f1f5f9;
            color:var(--theme-primary-ink);
        }
        #periodModal .select2-container { width:100%!important; }
        #periodModal .select2-selection--single {
            height:42px!important;
            border:1px solid var(--theme-border)!important;
            border-radius:8px!important;
        }
        #periodModal .select2-selection__rendered {
            line-height:40px!important;
        }
        #periodModal .select2-selection__arrow {
            height:40px!important;
        }
        #periodsTable thead th {
            background:#f8fafc;
            color:var(--theme-primary-ink);
            padding:12px;
            font-size:12px;
            white-space:nowrap;
        }
        #periodsTable tbody td {
            padding:11px;
            font-size:12px;
        }
        .ap-action {
            display:inline-block;
            margin:2px;
            border:1px solid var(--theme-border);
            border-radius:7px;
            padding:6px 10px;
            background:white;
            font-size:11px;
            font-weight:600;
            white-space:nowrap;
        }
        .ap-action:hover { background:#f1f5f9; }
        .ap-status {
            display:inline-block;
            border-radius:999px;
            padding:4px 10px;
            font-size:11px;
            font-weight:700;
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

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const canApprove = @json($canApprove);
            const canPost = @json($canPost);
            const csrf = @json(csrf_token());

            const routes = {
                index: @json(route('accounting.periods.index')),
                store: @json(route('accounting.periods.store')),
                update: @json(route('accounting.periods.update', ['accountingPeriod' => '__ID__'])),
                generate: @json(route('accounting.periods.generate')),
                open: @json(route('accounting.periods.open', ['accountingPeriod' => '__ID__'])),
                close: @json(route('accounting.periods.close', ['accountingPeriod' => '__ID__'])),
            };

            const urlFor = (url, id) =>
                url.replace('__ID__', encodeURIComponent(id));

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            const modal = el('periodModal');
            const form = el('periodForm');
            const saveButton = el('savePeriodButton');

            let mode = 'create';
            let current = null;
            let saving = false;

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        title: success ? 'Success' : 'Unable to Continue',
                        text: String(message),
                        icon: success ? 'success' : 'error',
                        confirmButtonColor: 'var(--theme-primary)',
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
                    text: message,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: 'var(--theme-primary)',
                    confirmButtonText: 'Yes, Continue',
                });

                return result.isConfirmed;
            }

            $('#periodYear').select2({
                dropdownParent: $('#periodModal'),
                width: '100%',
            });

            function resetForm() {
                form.reset();
                current = null;
                mode = 'create';

                el('periodErrors').classList.add('hidden');
                el('periodErrors').textContent = '';
                el('periodId').value = '';

                for (const field of form.elements) {
                    field.disabled = false;
                    field.readOnly = false;
                }

                $('#periodYear')
                    .prop('disabled', false)
                    .val('')
                    .trigger('change.select2');

                saveButton.classList.remove('hidden');
                saveButton.disabled = false;
                saveButton.textContent = 'Save Period';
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
                el('periodId').value = row.id;
                $('#periodYear')
                    .val(String(row.fiscal_year_id))
                    .trigger('change.select2');

                el('periodNumber').value = row.period_number;
                el('periodCode').value = row.code;
                el('periodName').value = row.name;
                el('periodStart').value = row.start_date;
                el('periodEnd').value = row.end_date;
                el('periodNotes').value = row.notes || '';
            }

            function addPeriod() {
                if (!canCreate) return;

                resetForm();
                mode = 'create';
                el('periodModalTitle').textContent = 'Add Accounting Period';
                el('periodModalSubtitle').textContent =
                    'Create a new draft accounting period.';
                openModal();
            }

            function editPeriod(row) {
                if (!canEdit || row.status !== 'draft') return;

                resetForm();
                mode = 'edit';
                current = row;
                fillForm(row);

                el('periodModalTitle').textContent = 'Edit Accounting Period';
                el('periodModalSubtitle').textContent =
                    'Edit draft accounting period details.';

                saveButton.textContent = 'Update Period';
                openModal();
            }

            function viewPeriod(row) {
                resetForm();
                mode = 'view';
                current = row;
                fillForm(row);

                el('periodModalTitle').textContent = 'Period Details';
                el('periodModalSubtitle').textContent =
                    `${row.code} — ${row.status.toUpperCase()}`;

                for (const field of form.elements) {
                    field.disabled = true;
                    field.readOnly = true;
                }

                $('#periodYear')
                    .prop('disabled', true)
                    .trigger('change.select2');

                saveButton.classList.add('hidden');
                openModal();
            }

            const table = $('#periodsTable').DataTable({
                processing: true,
                serverSide: true,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                scrollX: true,
                autoWidth: false,
                order: [[4, 'desc']],

                ajax: {
                    url: routes.index,
                    type: 'GET',
                    headers: { Accept: 'application/json' },
                    data: data => {
                        data.fiscal_year_id = el('filterYear').value;
                        data.status = el('filterStatus').value;
                    },
                    error: () => notify('Unable to load periods.', false),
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
                        data: 'fiscal_year',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'period_number',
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
                            const color = {
                                draft: 'background:#f1f5f9;color:var(--theme-primary-ink)',
                                open: 'background:color-mix(in srgb, var(--theme-secondary) 10%, white);color:var(--theme-secondary-ink)',
                                closed: 'background:color-mix(in srgb, var(--theme-accent) 10%, white);color:var(--theme-accent-ink)',
                            }[value] || '';

                            return `<span class="ap-status" style="${color}">` +
                                escapeHtml(String(value).toUpperCase()) +
                                '</span>';
                        },
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (value, type, row) {
                            if (type !== 'display') return '';

                            let html = `
                        <button type="button" class="ap-action"
                                data-action="view">View</button>
                    `;

                            if (row.status === 'draft' && canEdit) {
                                html += `
                            <button type="button" class="ap-action"
                                    data-action="edit">Edit</button>
                        `;
                            }

                            if (
                                row.status === 'draft'
                                && row.fiscal_year_status === 'open'
                                && canApprove
                            ) {
                                html += `
                            <button type="button" class="ap-action"
                                    data-action="open">Open</button>
                        `;
                            }

                            if (row.status === 'open' && canPost) {
                                html += `
                            <button type="button" class="ap-action"
                                    data-action="close">Close</button>
                        `;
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

            el('filterYear').addEventListener('change', reload);
            el('filterStatus').addEventListener('change', reload);

            el('resetFilters').addEventListener('click', function () {
                el('filterYear').value = '';
                el('filterStatus').value = '';
                table.search('');
                reload();
            });

            el('addPeriodButton')?.addEventListener('click', addPeriod);
            el('closePeriodModal').addEventListener('click', closeModal);
            el('cancelPeriodModal').addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;

                const editing = mode === 'edit';

                if (
                    (editing && !canEdit) ||
                    (!editing && !canCreate)
                ) return;

                const payload = new FormData(form);

                if (editing) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: editing
                        ? urlFor(routes.update, current.id)
                        : routes.store,
                    type: 'POST',
                    data: payload,
                    processData: false,
                    contentType: false,
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                    },

                    success: async response => {
                        saving = false;
                        closeModal();
                        reload();
                        await notify(response.message || 'Period saved.');
                    },

                    error: xhr => {
                        const errors = xhr.responseJSON?.errors || {};
                        const messages = Object.values(errors).flat();

                        if (messages.length) {
                            el('periodErrors').textContent = messages.join(' ');
                            el('periodErrors').classList.remove('hidden');
                        }

                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to save accounting period.',
                            false
                        );
                    },

                    complete: () => {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = editing
                            ? 'Update Period' : 'Save Period';
                    },
                });
            });

            el('generatePeriodsButton')?.addEventListener(
                'click',
                async function () {
                    if (!canCreate) return;

                    const fiscalYearId = el('filterYear').value;

                    if (!fiscalYearId) {
                        await notify(
                            'Select one Fiscal Year in the filter first.',
                            false
                        );
                        return;
                    }

                    const confirmed = await confirmAction(
                        'Generate Monthly Periods?',
                        'This creates monthly draft periods for the selected year. ' +
                        'It is only allowed if the year has no existing periods.'
                    );

                    if (!confirmed) return;

                    $.ajax({
                        url: routes.generate,
                        method: 'POST',
                        data: { fiscal_year_id: fiscalYearId },
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            Accept: 'application/json',
                        },
                        success: response => {
                            reload();
                            notify(response.message);
                        },
                        error: xhr => notify(
                            xhr.responseJSON?.message ||
                            'Unable to generate periods.',
                            false
                        ),
                    });
                }
            );

            $('#periodsTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);
                    let row = table.row(button.closest('tr')).data();

                    if (!row) {
                        row = table.row(button.closest('tr').prev()).data();
                    }

                    if (!row) return;

                    const action = button.data('action');

                    if (action === 'view') {
                        viewPeriod(row);
                        return;
                    }

                    if (action === 'edit') {
                        editPeriod(row);
                        return;
                    }

                    if (!['open', 'close'].includes(action)) return;

                    if (action === 'open' && !canApprove) return;
                    if (action === 'close' && !canPost) return;

                    const confirmed = await confirmAction(
                        action === 'open'
                            ? 'Open Accounting Period?'
                            : 'Close Accounting Period?',
                        `${row.code} — ${row.name}`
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
                        success: response => {
                            reload();
                            notify(response.message);
                        },
                        error: xhr => notify(
                            xhr.responseJSON?.message ||
                            'Unable to change period status.',
                            false
                        ),
                        complete: () => button.prop('disabled', false),
                    });
                }
            );
        });
    </script>
@endsection
