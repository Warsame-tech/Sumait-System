@extends('layouts.app')

@section('title', 'Departments Management')

@section('content')

    @php
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP - DEPARTMENTS MANAGEMENT
        |--------------------------------------------------------------------------
        | One Blade file:
        | - Wide, responsive listing
        | - Laravel server-side DataTables pagination
        | - Add/Edit modal
        | - Select2
        | - SweetAlert2 notifications and status confirmation
        | - Group-based permissions
        |
        | Controller must return:
        | - canCreate
        | - canEdit
        |
        | DataTables JSON includes:
        | id, name, code, type, has_consultation,
        | has_admission, is_active
        |--------------------------------------------------------------------------
        */

        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center
                justify-between gap-4">

            <div class="min-w-0">
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)]
                       md:text-2xl">
                    Departments Management
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Manage hospital departments and operational settings.
                </p>
            </div>

            @if($canCreate)
                <button
                    type="button"
                    id="addDepartmentButton"
                    class="inline-flex shrink-0 items-center gap-2
                       rounded-xl bg-[var(--theme-secondary)] px-5 py-3
                       text-sm font-semibold text-white
                       shadow-sm transition hover:bg-[var(--theme-secondary)]"
                >
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add Department
                </button>
            @endif
        </div>

        {{-- SAFE FEEDBACK FALLBACK --}}
        <div
            id="departmentFeedback"
            role="status"
            aria-live="polite"
            class="hidden"
        ></div>

        {{-- WIDE DEPARTMENTS CARD --}}
        <section
            class="w-full min-w-0 overflow-hidden rounded-2xl
               border border-slate-200 bg-white shadow-sm"
        >

            <div class="flex flex-wrap items-center
                    justify-between gap-3 border-b
                    border-slate-100 px-5 py-5">

                <div>
                    <h2 class="flex items-center gap-2
                           text-base font-bold text-[color:var(--theme-primary-ink)]">
                        <i
                            data-lucide="building-2"
                            class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"
                        ></i>

                        Department Directory
                    </h2>


                </div>


            </div>

            {{-- RESPONSIVE TABLE AREA --}}
            <div class="w-full min-w-0 p-3 md:p-5">

                <table
                    id="departmentsTable"
                    class="display stripe hover w-full"
                    style="width:100%"
                    aria-label="Hospital departments"
                >
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Department</th>
                        <th>Code</th>
                        <th>Type</th>
                        <th>Consultation</th>
                        <th>Admission</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>

                    <tbody></tbody>
                </table>

            </div>

        </section>
    </div>


    {{-- ==========================================================
         ADD / EDIT DEPARTMENT MODAL
    =========================================================== --}}

    <div
        id="departmentModal"
        class="fixed inset-0 z-[100] hidden items-center
           justify-center bg-slate-950/60 p-3 sm:p-5"
        role="dialog"
        aria-modal="true"
        aria-labelledby="departmentModalTitle"
        aria-hidden="true"
    >

        <div
            class="flex max-h-[92vh] w-full max-w-2xl
               flex-col overflow-hidden rounded-2xl
               bg-white shadow-2xl"
        >

            {{-- MODAL HEADER --}}
            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">

                <div class="flex items-center gap-3">

                    <div class="flex h-10 w-10 items-center
                            justify-center rounded-lg bg-white/10">

                        <i
                            data-lucide="building-2"
                            class="h-5 w-5"
                        ></i>
                    </div>

                    <div>
                        <h2
                            id="departmentModalTitle"
                            class="text-lg font-semibold"
                        >
                            Add Department
                        </h2>

                        <p class="text-xs text-slate-200">
                            Department information
                        </p>
                    </div>

                </div>

                <button
                    type="button"
                    id="closeDepartmentModal"
                    aria-label="Close modal"
                    class="rounded-lg p-2 transition hover:bg-white/10"
                >
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>


            <form
                id="departmentForm"
                class="flex min-h-0 flex-1 flex-col"
                novalidate
            >
                @csrf

                <input
                    type="hidden"
                    id="departmentId"
                    value=""
                >

                <div class="min-h-0 flex-1 overflow-y-auto">

                    <div class="grid grid-cols-1 gap-4 p-5
                            sm:grid-cols-2 sm:p-6">

                        {{-- NAME --}}
                        <div class="sm:col-span-2">
                            <label
                                for="departmentName"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Department Name
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                id="departmentName"
                                name="name"
                                maxlength="150"
                                required
                                class="w-full rounded-lg border
                                   border-slate-300 px-3 py-2.5
                                   text-sm outline-none transition
                                   focus:border-[var(--theme-secondary)]
                                   focus:ring-2 focus:ring-emerald-100"
                                placeholder="e.g. Emergency Department"
                            >

                            <p
                                data-error="name"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        {{-- CODE --}}
                        <div>
                            <label
                                for="departmentCode"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Department Code
                                <span class="text-red-500">*</span>
                            </label>

                            <input
                                type="text"
                                id="departmentCode"
                                name="code"
                                maxlength="50"
                                required
                                class="w-full rounded-lg border
                                   border-slate-300 px-3 py-2.5
                                   text-sm uppercase outline-none
                                   transition focus:border-[var(--theme-secondary)]
                                   focus:ring-2 focus:ring-emerald-100"
                                placeholder="e.g. EMERGENCY"
                            >

                            <p
                                data-error="code"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        {{-- TYPE --}}
                        <div>
                            <label
                                for="departmentType"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Department Type
                                <span class="text-red-500">*</span>
                            </label>

                            <select
                                id="departmentType"
                                name="type"
                                required
                                class="w-full"
                            >
                                <option value="">Select Type</option>
                                <option value="clinical">Clinical</option>
                                <option value="diagnostic">Diagnostic</option>
                                <option value="administrative">
                                    Administrative
                                </option>
                                <option value="support">Support</option>
                            </select>

                            <p
                                data-error="type"
                                class="mt-1 text-xs text-red-600"
                            ></p>
                        </div>

                        {{-- CONSULTATION --}}
                        <div>
                            <label
                                for="departmentConsultation"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Has Consultation?
                            </label>

                            <select
                                id="departmentConsultation"
                                name="has_consultation"
                                class="w-full rounded-lg border
                                   border-slate-300 px-3 py-2.5
                                   text-sm focus:border-[var(--theme-secondary)]"
                            >
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>

                        {{-- ADMISSION --}}
                        <div>
                            <label
                                for="departmentAdmission"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Has Admission?
                            </label>

                            <select
                                id="departmentAdmission"
                                name="has_admission"
                                class="w-full rounded-lg border
                                   border-slate-300 px-3 py-2.5
                                   text-sm focus:border-[var(--theme-secondary)]"
                            >
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                        </div>

                        {{-- STATUS --}}
                        <div class="sm:col-span-2">
                            <label
                                for="departmentStatus"
                                class="mb-1.5 block text-sm
                                   font-medium text-slate-700"
                            >
                                Department Status
                            </label>

                            <select
                                id="departmentStatus"
                                name="is_active"
                                class="w-full rounded-lg border
                                   border-slate-300 px-3 py-2.5
                                   text-sm focus:border-[var(--theme-secondary)]"
                            >
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>

                    </div>
                </div>

                {{-- MODAL FOOTER --}}
                <div
                    class="flex shrink-0 justify-end gap-3
                       border-t border-slate-100 bg-slate-50
                       px-5 py-4 sm:px-6"
                >
                    <button
                        type="button"
                        id="cancelDepartmentModal"
                        class="rounded-lg border border-slate-300
                           bg-white px-5 py-2.5 text-sm
                           font-medium text-slate-700
                           transition hover:bg-slate-100"
                    >
                        Cancel
                    </button>

                    <button
                        type="submit"
                        id="saveDepartmentButton"
                        class="rounded-lg bg-[var(--theme-secondary)]
                           px-5 py-2.5 text-sm font-semibold
                           text-white transition hover:bg-[var(--theme-secondary)]
                           disabled:cursor-not-allowed
                           disabled:opacity-60"
                    >
                        Save Department
                    </button>
                </div>

            </form>
        </div>
    </div>


    {{-- ==========================================================
         PAGE-SPECIFIC ASSETS
    =========================================================== --}}

    <link
        rel="stylesheet"
        href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"
    >


    <style>
        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #departmentsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #departmentsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #departmentsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #departmentsTable tbody tr:hover {
            background: #f8fafc;
        }

        #departmentsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #departmentsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #departmentsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #departmentsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #departmentsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #departmentsTable_wrapper .dataTables_length,
        #departmentsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #departmentsTable_wrapper .dataTables_length select,
        #departmentsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #departmentsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #departmentsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #departmentsTable_wrapper .dataTables_info,
        #departmentsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #departmentsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #departmentsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #departmentsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #departmentModal .select2-container {
            width: 100% !important;
        }

        #departmentModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #departmentModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #departmentModal .select2-container--default
        .select2-selection--single
        .select2-selection__arrow {
            height: 40px;
        }

        /*
        |--------------------------------------------------------------------------
        | RESPONSIVE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 767px) {
            #departmentsTable_wrapper .dataTables_length,
            #departmentsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #departmentsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #departmentsTable_wrapper .dataTables_info,
            #departmentsTable_wrapper .dataTables_paginate {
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

            /*
            |--------------------------------------------------------------------------
            | CONFIGURATION
            |--------------------------------------------------------------------------
            */

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const indexUrl = @json(route('departments.index'));
            const storeUrl = @json(route('departments.store'));

            const updateUrlTemplate =
                @json(route('departments.update', ['department' => '__ID__']));

            const statusUrlTemplate =
                @json(route('departments.status', ['department' => '__ID__']));

            const csrfToken =
                document.querySelector('#departmentForm input[name="_token"]')?.value;

            const modal = document.getElementById('departmentModal');
            const form = document.getElementById('departmentForm');
            const feedback = document.getElementById('departmentFeedback');

            const saveButton =
                document.getElementById('saveDepartmentButton');

            const modalTitle =
                document.getElementById('departmentModalTitle');

            let saving = false;
            let lastFocusedElement = null;

            /*
            |--------------------------------------------------------------------------
            | HELPERS
            |--------------------------------------------------------------------------
            */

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

            function clearErrors() {
                document.querySelectorAll('[data-error]')
                    .forEach(element => {
                        element.textContent = '';
                    });
            }

            function showMessage(message, success = true) {
                const safeMessage = String(
                    message || 'Unable to complete the operation.'
                );

                if (window.Swal) {
                    return window.Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: safeMessage,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.textContent = safeMessage;

                feedback.className = success
                    ? 'rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800'
                    : 'rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800';
            }

            /*
             * Only display recognized safe server messages.
             * Never display raw exception text or HTML responses.
             */
            function getSafeErrorMessage(xhr, fallback) {
                const data = xhr.responseJSON;

                if (xhr.status === 422 && data?.errors) {
                    const messages = Object.values(data.errors)
                        .flat()
                        .filter(message => typeof message === 'string');

                    return [...new Set(messages)].join('\n') ||
                        'Please correct the highlighted fields.';
                }

                const allowedMessages = [
                    'You do not have permission to perform this action.',
                    'A department with this code already exists. Please use a different code.',
                    'This operation conflicts with related hospital records.',
                    'The department could not be saved because of a database constraint. Please check the information or contact the administrator.',
                    'An unexpected error prevented this department from being saved. Please contact the administrator if it continues.',
                    'Unable to validate department information. Please try again.',
                ];

                if (allowedMessages.includes(data?.message)) {
                    return data.message;
                }

                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please refresh the page and sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                return fallback;
            }

            /*
            |--------------------------------------------------------------------------
            | MODAL
            |--------------------------------------------------------------------------
            */

            function setModalOpen(open) {
                if (open) {
                    lastFocusedElement = document.activeElement;

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    modal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';

                    setTimeout(() => {
                        document.getElementById('departmentName').focus();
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

                document.getElementById('departmentId').value = '';

                document.getElementById('departmentStatus').value = '1';

                $('#departmentType')
                    .val('')
                    .trigger('change');
            }

            /*
            |--------------------------------------------------------------------------
            | SELECT2 INITIALIZATION
            |--------------------------------------------------------------------------
            */

            $('#departmentType').select2({
                dropdownParent: $('#departmentModal'),
                width: '100%',
                placeholder: 'Select Department Type',
                allowClear: true,
            });

            /*
            |--------------------------------------------------------------------------
            | DATATABLES - LARAVEL SERVER-SIDE PAGINATION
            |--------------------------------------------------------------------------
            */

            const table = $('#departmentsTable').DataTable({
                processing: true,
                serverSide: true,

                searching: true,
                ordering: true,
                paging: true,

                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],

                order: [[1, 'asc']],

                autoWidth: false,

                // Wide table with scrolling on smaller screens.
                scrollX: true,
                scrollCollapse: true,

                deferRender: true,

                ajax: {
                    url: indexUrl,
                    type: 'GET',

                    error: function () {
                        showMessage(
                            'Unable to load departments. Please try again.',
                            false
                        );

                        $('#departmentsTable_processing').hide();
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
                        render: $.fn.dataTable.render.text(),
                        width: '22%',
                    },
                    {
                        data: 'code',
                        render: $.fn.dataTable.render.text(),
                        width: '12%',
                    },
                    {
                        data: 'type',
                        width: '13%',

                        render: function (data) {
                            const value = String(data || '');

                            return escapeHtml(
                                value.charAt(0).toUpperCase() +
                                value.slice(1)
                            );
                        },
                    },
                    {
                        data: 'has_consultation',
                        width: '12%',
                        className: 'text-center',

                        render: function (data) {
                            return data
                                ? '<span class="font-medium text-emerald-700">Yes</span>'
                                : '<span class="text-slate-400">No</span>';
                        },
                    },
                    {
                        data: 'has_admission',
                        width: '11%',
                        className: 'text-center',

                        render: function (data) {
                            return data
                                ? '<span class="font-medium text-emerald-700">Yes</span>'
                                : '<span class="text-slate-400">No</span>';
                        },
                    },
                    {
                        data: 'is_active',
                        width: '12%',

                        render: function (data) {
                            return data
                                ? '<span class="inline-flex rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active</span>'
                                : '<span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Inactive</span>';
                        },
                    },
                    {
                        data: null,
                        width: '180px',
                        orderable: false,
                        searchable: false,

                        render: function (data, type, row) {
                            if (!canEdit) {
                                return '—';
                            }

                            return `
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            <button
                                type="button"
                                data-action="edit"
                                data-id="${Number(row.id)}"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[color:var(--theme-primary-ink)] transition hover:bg-slate-50"
                            >
                                Edit
                            </button>

                            <button
                                type="button"
                                data-action="status"
                                data-id="${Number(row.id)}"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                            >
                                ${row.is_active ? 'Deactivate' : 'Activate'}
                            </button>
                        </div>
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No departments found.',
                    zeroRecords: 'No matching departments found.',
                    processing: 'Loading departments...',
                },
            });

            /*
             * Recalculate column sizes when the available
             * table width changes after sidebar collapse.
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

            /*
             * Observe changes in the table container width.
             */
            const tableContainer =
                document.querySelector('#departmentsTable_wrapper');

            if (tableContainer && window.ResizeObserver) {
                const observer = new ResizeObserver(adjustTableWidth);
                observer.observe(tableContainer.parentElement);
            }

            /*
            |--------------------------------------------------------------------------
            | ADD DEPARTMENT
            |--------------------------------------------------------------------------
            */

            function openAddModal() {
                if (!canCreate) return;

                resetForm();

                modalTitle.textContent = 'Add Department';
                saveButton.textContent = 'Save Department';

                setModalOpen(true);
            }

            /*
            |--------------------------------------------------------------------------
            | EDIT DEPARTMENT
            |--------------------------------------------------------------------------
            */

            function openEditModal(row) {
                if (!canEdit || !row) return;

                resetForm();

                document.getElementById('departmentId').value =
                    row.id;

                document.getElementById('departmentName').value =
                    row.name;

                document.getElementById('departmentCode').value =
                    row.code;

                $('#departmentType')
                    .val(row.type)
                    .trigger('change');

                document.getElementById('departmentConsultation').value =
                    row.has_consultation ? '1' : '0';

                document.getElementById('departmentAdmission').value =
                    row.has_admission ? '1' : '0';

                document.getElementById('departmentStatus').value =
                    row.is_active ? '1' : '0';

                modalTitle.textContent = 'Edit Department';
                saveButton.textContent = 'Update Department';

                setModalOpen(true);
            }

            /*
            |--------------------------------------------------------------------------
            | MODAL EVENTS
            |--------------------------------------------------------------------------
            */

            document.getElementById('addDepartmentButton')
                ?.addEventListener('click', openAddModal);

            document.getElementById('closeDepartmentModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('cancelDepartmentModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            modal.addEventListener('click', function (event) {
                if (event.target === modal && !saving) {
                    setModalOpen(false);
                }
            });

            document.addEventListener('keydown', function (event) {
                if (modal.classList.contains('hidden')) return;

                if (event.key === 'Escape' && !saving) {
                    setModalOpen(false);
                }

                if (event.key === 'Tab') {
                    const focusable = Array.from(
                        modal.querySelectorAll(
                            'button:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex="0"]'
                        )
                    ).filter(element =>
                        element.getClientRects().length > 0
                    );

                    if (!focusable.length) return;

                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];

                    if (
                        event.shiftKey &&
                        document.activeElement === first
                    ) {
                        event.preventDefault();
                        last.focus();
                    } else if (
                        !event.shiftKey &&
                        document.activeElement === last
                    ) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE DEPARTMENT
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving) return;

                saving = true;

                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                clearErrors();

                const id =
                    document.getElementById('departmentId').value;

                const isEdit = id !== '';

                const payload = {
                    name:
                        document.getElementById('departmentName')
                            .value.trim(),

                    code:
                        document.getElementById('departmentCode')
                            .value.trim().toUpperCase(),

                    type:
                    document.getElementById('departmentType').value,

                    has_consultation:
                    document.getElementById('departmentConsultation')
                        .value,

                    has_admission:
                    document.getElementById('departmentAdmission')
                        .value,

                    is_active:
                    document.getElementById('departmentStatus')
                        .value,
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
                            'Department saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (
                            xhr.status === 422 &&
                            xhr.responseJSON?.errors
                        ) {
                            const errors = xhr.responseJSON.errors;

                            Object.keys(errors).forEach(field => {
                                const target = document.querySelector(
                                    `[data-error="${field}"]`
                                );

                                if (target) {
                                    target.textContent =
                                        Array.isArray(errors[field])
                                            ? errors[field][0]
                                            : '';
                                }
                            });
                        }

                        showMessage(
                            getSafeErrorMessage(
                                xhr,
                                'Unable to save the department. Please try again or contact the administrator.'
                            ),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;

                        saveButton.textContent = isEdit
                            ? 'Update Department'
                            : 'Save Department';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | EDIT / ACTIVATE / DEACTIVATE ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#departmentsTable tbody').on(
                'click',
                'button[data-action]',
                async function () {

                    const button = $(this);

                    const rowData = table
                        .row(button.closest('tr'))
                        .data();

                    if (!rowData) return;

                    const action = button.data('action');

                    if (action === 'edit') {
                        openEditModal(rowData);
                        return;
                    }

                    if (action !== 'status' || !canEdit) {
                        return;
                    }

                    if (!window.Swal) {
                        showMessage(
                            'Confirmation service is unavailable. Please try again.',
                            false
                        );
                        return;
                    }

                    const newStatus = !rowData.is_active;

                    const result = await window.Swal.fire({
                        title: newStatus
                            ? 'Activate Department?'
                            : 'Deactivate Department?',

                        text:
                            'Are you sure you want to change this department status?',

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
                                'Department status updated.'
                            );
                        },

                        error: function (xhr) {
                            showMessage(
                                getSafeErrorMessage(
                                    xhr,
                                    'Unable to update department status. Please try again.'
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

        });
    </script>

@endsection
