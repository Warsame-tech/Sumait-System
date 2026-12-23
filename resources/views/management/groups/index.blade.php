@extends('layouts.app')

@section('title', 'Groups Management')

@section('content')

    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Groups Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage user groups and their account availability.
                    Menu permissions are managed separately.
                </p>
            </div>

            @if($canCreate)
                <button type="button"
                        id="addGroupButton"
                        class="inline-flex items-center gap-2 rounded-xl
                           bg-[var(--theme-secondary)] px-5 py-3 text-sm
                           font-semibold text-white hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add Group
                </button>
            @endif
        </div>

        <div id="groupFeedback" class="hidden" role="status"></div>

        {{-- GROUPS TABLE --}}
        <section class="w-full min-w-0 overflow-hidden rounded-2xl
                    border border-slate-200 bg-white shadow-sm">

            <div class="border-b border-slate-100 px-5 py-5">
                <h2 class="flex items-center gap-2 font-bold text-[color:var(--theme-primary-ink)]">
                    <i data-lucide="users-round"
                       class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                    Group Directory
                </h2>
            </div>

            <div class="w-full min-w-0 p-3 md:p-5">
                <table id="groupsTable"
                       class="display stripe hover w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Group Name</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Users</th>
                        <th>Created</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>


    {{-- =========================================================
         ADD / EDIT GROUP MODAL
    ========================================================= --}}

    <div id="groupModal"
         class="fixed inset-0 z-[100] hidden items-center justify-center
            bg-slate-950/60 p-3 sm:p-5"
         role="dialog"
         aria-modal="true"
         aria-labelledby="groupModalTitle"
         aria-hidden="true">

        <div class="flex max-h-[94vh] w-full max-w-xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="groupModalTitle" class="text-lg font-semibold">
                        Add Group
                    </h2>
                    <p class="mt-1 text-xs text-slate-200">
                        Group details and account availability
                    </p>
                </div>

                <button type="button" id="closeGroupModal"
                        aria-label="Close group form"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="groupForm" class="flex min-h-0 flex-col" novalidate>
                @csrf

                <input type="hidden" id="groupId">

                <div class="space-y-5 overflow-y-auto p-5 sm:p-6">

                    <div>
                        <label for="groupName" class="group-label">
                            Group Name <span class="text-red-600">*</span>
                        </label>
                        <input id="groupName"
                               name="name"
                               type="text"
                               maxlength="150"
                               required
                               placeholder="Enter group name"
                               class="group-input">
                        <p data-error="name" class="group-error"></p>
                    </div>

                    <div>
                        <label for="groupDescription" class="group-label">
                            Description
                        </label>
                        <textarea id="groupDescription"
                                  name="description"
                                  rows="4"
                                  maxlength="2000"
                                  placeholder="Describe the purpose of this group"
                                  class="group-input"></textarea>
                        <p data-error="description" class="group-error"></p>
                    </div>

                    <div>
                        <label for="groupStatus" class="group-label">
                            Group Status <span class="text-red-600">*</span>
                        </label>

                        <select id="groupStatus"
                                name="is_active"
                                class="group-input"
                                required>
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>

                        <p data-error="is_active" class="group-error"></p>

                        <p class="mt-2 text-xs text-slate-500">
                            An inactive group cannot be used for ERP access.
                            Groups with assigned users cannot be deactivated.
                        </p>
                    </div>

                    <div id="protectedGroupNotice"
                         class="hidden rounded-lg border border-amber-200
                            bg-amber-50 p-3 text-xs text-amber-800">
                        The Super Administrator group is protected.
                        Its name and active status cannot be changed.
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-slate-200
                        bg-slate-50 px-5 py-4">
                    <button type="button" id="cancelGroupModal"
                            class="rounded-lg border border-slate-300
                               bg-white px-5 py-2.5 text-sm
                               font-medium text-slate-700">
                        Cancel
                    </button>

                    <button type="submit" id="saveGroupButton"
                            class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5
                               text-sm font-semibold text-white
                               hover:bg-[var(--theme-secondary)] disabled:opacity-60">
                        Save Group
                    </button>
                </div>
            </form>
        </div>
    </div>


    {{-- =========================================================
         VIEW GROUP MODAL
    ========================================================= --}}

    <div id="groupViewModal"
         class="fixed inset-0 z-[110] hidden items-center justify-center
            bg-slate-950/60 p-3 sm:p-5"
         role="dialog"
         aria-modal="true"
         aria-labelledby="groupViewTitle"
         aria-hidden="true">

        <div class="w-full max-w-lg overflow-hidden
                rounded-2xl bg-white shadow-2xl">

            <div class="flex items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <h2 id="groupViewTitle" class="text-lg font-semibold">
                    Group Details
                </h2>

                <button type="button" id="closeGroupView"
                        aria-label="Close group details"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <div class="max-h-[70vh] space-y-4 overflow-y-auto p-5 sm:p-6">
                <div class="group-detail">
                    <label>Group Name</label>
                    <span id="viewGroupName"></span>
                </div>

                <div class="group-detail">
                    <label>Description</label>
                    <span id="viewGroupDescription"></span>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="group-detail">
                        <label>Status</label>
                        <span id="viewGroupStatus"></span>
                    </div>
                    <div class="group-detail">
                        <label>Assigned Users</label>
                        <span id="viewGroupUsers"></span>
                    </div>
                </div>

                <div class="group-detail">
                    <label>Created</label>
                    <span id="viewGroupCreated"></span>
                </div>
            </div>

            <div class="flex justify-end border-t border-slate-100
                    bg-slate-50 p-4">
                <button type="button" id="closeGroupViewFooter"
                        class="rounded-lg bg-[var(--theme-primary)] px-5 py-2.5
                           text-sm font-semibold text-white">
                    Close
                </button>
            </div>
        </div>
    </div>


    {{-- =========================================================
         CSS
    ========================================================= --}}

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">

    <style>
        .group-label {
            display: block;
            margin-bottom: 7px;
            font-size: 13px;
            font-weight: 600;
            color:var(--theme-primary-ink);
        }

        .group-input {
            display: block;
            width: 100%;
            min-height: 43px;
            padding: 10px 12px;
            border: 1px solid var(--theme-border);
            border-radius: 9px;
            background: white;
            color:var(--theme-primary-ink);
            font-size: 13px;
            outline: none;
        }

        .group-input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        .group-input:disabled {
            background: #f1f5f9;
            cursor: not-allowed;
        }

        .group-error {
            margin-top: 5px;
            font-size: 12px;
            color:var(--theme-accent-ink);
        }

        .group-detail {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid var(--theme-border);
            border-radius: 10px;
        }

        .group-detail label {
            font-size: 11px;
            font-weight: 700;
            color:var(--theme-primary-ink);
        }

        .group-detail span {
            font-size: 13px;
            font-weight: 500;
            color:var(--theme-primary-ink);
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        #groupsTable {
            width: 100% !important;
        }

        #groupsTable thead th {
            padding: 13px 12px;
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        #groupsTable tbody td {
            padding: 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
        }

        #groupsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #groupsTable_wrapper .dataTables_length,
        #groupsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #groupsTable_wrapper .dataTables_filter input,
        #groupsTable_wrapper .dataTables_length select {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 13px;
            background: white;
        }

        #groupsTable_wrapper .dataTables_info,
        #groupsTable_wrapper .dataTables_paginate {
            padding-top: 15px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #groupsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            border-color: var(--theme-primary) !important;
            color: white !important;
            border-radius: 8px;
        }

        #groupModal .select2-container {
            width: 100% !important;
        }

        #groupModal .select2-selection--single {
            min-height: 43px;
            border: 1px solid var(--theme-border);
            border-radius: 9px;
        }

        #groupModal .select2-selection__rendered {
            line-height: 41px !important;
            font-size: 13px;
        }

        #groupModal .select2-selection__arrow {
            height: 41px !important;
        }

        @media (max-width: 767px) {
            #groupsTable_wrapper .dataTables_filter,
            #groupsTable_wrapper .dataTables_length {
                float: none;
                width: 100%;
                text-align: left;
            }

            #groupsTable_wrapper .dataTables_filter input {
                display: block;
                width: 100%;
                margin: 8px 0 0;
            }

            #groupsTable_wrapper .dataTables_info,
            #groupsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    </style>


    {{-- =========================================================
         JAVASCRIPT
    ========================================================= --}}

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const indexUrl = @json(route('groups.index'));
            const storeUrl = @json(route('groups.store'));

            const updateUrlTemplate =
                @json(route('groups.update', ['group' => '__ID__']));

            const statusUrlTemplate =
                @json(route('groups.status', ['group' => '__ID__']));

            const modal = document.getElementById('groupModal');
            const viewModal = document.getElementById('groupViewModal');
            const form = document.getElementById('groupForm');

            const saveButton = document.getElementById('saveGroupButton');
            const modalTitle = document.getElementById('groupModalTitle');

            const groupId = document.getElementById('groupId');
            const groupName = document.getElementById('groupName');
            const groupDescription = document.getElementById('groupDescription');
            const groupStatus = document.getElementById('groupStatus');

            const protectedNotice =
                document.getElementById('protectedGroupNotice');

            const feedback = document.getElementById('groupFeedback');

            const csrfToken =
                form.querySelector('input[name="_token"]').value;

            let saving = false;
            let previousFocus = null;
            let previousViewFocus = null;

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function routeUrl(template, id) {
                return template.replace('__ID__', encodeURIComponent(id));
            }

            function safeError(xhr, fallback) {
                if (xhr.status === 422) {
                    return 'Please correct the highlighted fields.';
                }

                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                if (xhr.status === 409) {
                    const approvedMessages = [
                        'This group name already exists.',
                        'The Super Administrator group cannot be renamed or deactivated.',
                        'The Super Administrator group cannot be deactivated.',
                        'This group has assigned users. Reassign those users before deactivating the group.',
                        'This group has related hospital records that prevent the operation.',
                    ];

                    if (approvedMessages.includes(xhr.responseJSON?.message)) {
                        return xhr.responseJSON.message;
                    }
                }

                return fallback;
            }

            function showMessage(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: message,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.textContent = message;
                feedback.className = success
                    ? 'rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800'
                    : 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800';
            }

            function clearErrors() {
                document.querySelectorAll('#groupForm [data-error]')
                    .forEach(element => element.textContent = '');
            }

            function showValidation(errors) {
                Object.entries(errors).forEach(([field, messages]) => {
                    const target = document.querySelector(
                        `#groupForm [data-error="${field}"]`
                    );

                    if (target && Array.isArray(messages)) {
                        target.textContent = String(messages[0] || '');
                    }
                });
            }

            /*
            |--------------------------------------------------------------------------
            | MODALS
            |--------------------------------------------------------------------------
            */

            function setModalOpen(open) {
                if (open) {
                    previousFocus = document.activeElement;

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    modal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';
                    groupName.focus();
                } else {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    modal.setAttribute('aria-hidden', 'true');

                    document.body.style.overflow = '';
                    previousFocus?.focus();
                }
            }

            function setViewOpen(open) {
                if (open) {
                    previousViewFocus = document.activeElement;

                    viewModal.classList.remove('hidden');
                    viewModal.classList.add('flex');
                    viewModal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';
                    document.getElementById('closeGroupView').focus();
                } else {
                    viewModal.classList.add('hidden');
                    viewModal.classList.remove('flex');
                    viewModal.setAttribute('aria-hidden', 'true');

                    document.body.style.overflow = '';
                    previousViewFocus?.focus();
                }
            }

            function resetGroupForm() {
                form.reset();
                clearErrors();

                groupId.value = '';
                groupName.disabled = false;
                groupStatus.disabled = false;

                protectedNotice.classList.add('hidden');

                $('#groupStatus').val('1').trigger('change');
            }

            function openAdd() {
                if (!canCreate) return;

                resetGroupForm();

                modalTitle.textContent = 'Add Group';
                saveButton.textContent = 'Save Group';

                setModalOpen(true);
            }

            function openEdit(row) {
                if (!canEdit || !row) return;

                resetGroupForm();

                groupId.value = row.id;
                groupName.value = row.name || '';
                groupDescription.value = row.description || '';

                $('#groupStatus')
                    .val(row.is_active ? '1' : '0')
                    .trigger('change');

                if (row.is_protected) {
                    groupName.disabled = true;
                    groupStatus.disabled = true;
                    protectedNotice.classList.remove('hidden');
                }

                modalTitle.textContent = 'Edit Group';
                saveButton.textContent = 'Update Group';

                setModalOpen(true);
            }

            function detailText(id, value) {
                document.getElementById(id).textContent =
                    value === null || value === undefined || value === ''
                        ? '—'
                        : String(value);
            }

            function openView(row) {
                if (!row) return;

                detailText('viewGroupName', row.name);
                detailText('viewGroupDescription', row.description);
                detailText('viewGroupStatus', row.is_active ? 'Active' : 'Inactive');
                detailText('viewGroupUsers', row.users_count);
                detailText('viewGroupCreated', row.created_at);

                setViewOpen(true);
            }

            /*
            |--------------------------------------------------------------------------
            | SELECT2
            |--------------------------------------------------------------------------
            */

            $('#groupStatus').select2({
                dropdownParent: $('#groupModal'),
                width: '100%',
                minimumResultsForSearch: Infinity,
            });

            /*
            |--------------------------------------------------------------------------
            | DATATABLE
            |--------------------------------------------------------------------------
            */

            const table = $('#groupsTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                ordering: true,
                paging: true,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                order: [[1, 'asc']],
                scrollX: true,
                scrollCollapse: true,
                autoWidth: false,

                ajax: {
                    url: indexUrl,
                    type: 'GET',
                    error: function (xhr) {
                        showMessage(
                            safeError(xhr, 'Unable to load groups.'),
                            false
                        );

                        $('#groupsTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '60px',
                    },
                    {
                        data: 'name',
                        render: function (value, type, row) {
                            if (type !== 'display') return value || '';

                            const protectedLabel = row.is_protected
                                ? `<span class="ml-2 rounded-full bg-amber-50
                                        px-2 py-1 text-[10px]
                                        font-semibold text-amber-800">
                                Protected
                           </span>`
                                : '';

                            return `
                        <div class="flex items-center gap-2">
                            <span class="font-semibold text-[color:var(--theme-primary-ink)]">
                                ${escapeHtml(value)}
                            </span>
                            ${protectedLabel}
                        </div>
                    `;
                        },
                    },
                    {
                        data: 'description',
                        render: function (value, type) {
                            if (type !== 'display') return value || '';

                            const text = String(value || '');
                            const shortText = text.length > 110
                                ? text.substring(0, 110) + '…'
                                : text;

                            return `<span title="${escapeHtml(text)}">
                        ${escapeHtml(shortText) || '—'}
                    </span>`;
                        },
                    },
                    {
                        data: 'is_active',
                        render: function (value) {
                            const active = value === true ||
                                value === 1 ||
                                value === '1';

                            return active
                                ? `<span class="rounded-full bg-emerald-50
                                      px-3 py-1 text-xs font-semibold
                                      text-emerald-700">Active</span>`
                                : `<span class="rounded-full bg-red-50
                                      px-3 py-1 text-xs font-semibold
                                      text-red-700">Inactive</span>`;
                        },
                    },
                    {
                        data: 'users_count',
                        orderable: false,
                        searchable: false,
                        render: function (value) {
                            return escapeHtml(value ?? 0);
                        },
                    },
                    {
                        data: 'created_at',
                        orderable: false,
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        width: '250px',
                        render: function (data, type, row) {
                            if (type !== 'display') return '';

                            const view = `
                        <button type="button" data-action="view"
                                class="rounded-lg border border-sky-200
                                       bg-sky-50 px-3 py-2 text-xs
                                       font-semibold text-sky-700">
                            View
                        </button>
                    `;

                            if (!canEdit) return view;

                            const edit = `
                        <button type="button" data-action="edit"
                                class="rounded-lg border border-slate-200
                                       px-3 py-2 text-xs font-semibold
                                       text-[color:var(--theme-primary-ink)]">
                            Edit
                        </button>
                    `;

                            const status = row.is_protected
                                ? ''
                                : `
                            <button type="button" data-action="status"
                                    class="rounded-lg border border-slate-200
                                           px-3 py-2 text-xs font-semibold
                                           text-slate-700">
                                Change Status
                            </button>
                        `;

                            return `
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            ${view}${edit}${status}
                        </div>
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No groups found.',
                    zeroRecords: 'No matching groups found.',
                    processing: 'Loading groups...',
                },
            });

            let resizePending = false;

            function adjustColumns() {
                if (resizePending) return;

                resizePending = true;

                requestAnimationFrame(() => {
                    resizePending = false;
                    table.columns.adjust();
                });
            }

            window.addEventListener('resize', adjustColumns);

            const tableWrapper = document.querySelector('#groupsTable_wrapper');

            if (tableWrapper && window.ResizeObserver) {
                new ResizeObserver(adjustColumns)
                    .observe(tableWrapper.parentElement);
            }

            /*
            |--------------------------------------------------------------------------
            | BUTTON EVENTS
            |--------------------------------------------------------------------------
            */

            document.getElementById('addGroupButton')
                ?.addEventListener('click', openAdd);

            document.getElementById('closeGroupModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('cancelGroupModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('closeGroupView')
                .addEventListener('click', () => setViewOpen(false));

            document.getElementById('closeGroupViewFooter')
                .addEventListener('click', () => setViewOpen(false));

            modal.addEventListener('click', event => {
                if (event.target === modal && !saving) {
                    setModalOpen(false);
                }
            });

            viewModal.addEventListener('click', event => {
                if (event.target === viewModal) {
                    setViewOpen(false);
                }
            });

            document.addEventListener('keydown', event => {
                if (event.key !== 'Escape') return;

                if (!viewModal.classList.contains('hidden')) {
                    setViewOpen(false);
                } else if (!modal.classList.contains('hidden') && !saving) {
                    setModalOpen(false);
                }
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE GROUP
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving) return;

                const id = groupId.value;
                const isEdit = id !== '';

                const data = new FormData(form);

                // Disabled fields are not submitted automatically.
                // Include their existing values for protected groups.
                data.set('name', groupName.value.trim());
                data.set('is_active', groupStatus.value);

                if (isEdit) {
                    data.set('_method', 'PUT');
                }

                clearErrors();

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: isEdit
                        ? routeUrl(updateUrlTemplate, id)
                        : storeUrl,
                    type: 'POST',
                    data: data,
                    processData: false,
                    contentType: false,

                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },

                    success: function (response) {
                        setModalOpen(false);
                        table.ajax.reload(null, false);

                        showMessage(
                            response.message || 'Group saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            showValidation(xhr.responseJSON.errors);
                        }

                        showMessage(
                            safeError(xhr, 'Unable to save the group.'),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = isEdit
                            ? 'Update Group'
                            : 'Save Group';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | DATATABLE ROW ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#groupsTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const row = table.row($(this).closest('tr')).data();

                    if (!row) return;

                    const action = $(this).data('action');

                    if (action === 'view') {
                        openView(row);
                        return;
                    }

                    if (action === 'edit') {
                        openEdit(row);
                        return;
                    }

                    if (action !== 'status' || !canEdit || row.is_protected) {
                        return;
                    }

                    if (!window.Swal) {
                        showMessage(
                            'Confirmation service is unavailable.',
                            false
                        );
                        return;
                    }

                    const newStatus = !row.is_active;

                    const selection = await Swal.fire({
                        title: newStatus ? 'Activate Group?' : 'Deactivate Group?',
                        text: newStatus
                            ? 'Users assigned to this group may access the ERP when their individual accounts are active and permitted.'
                            : 'Groups with assigned users cannot be deactivated. Reassign users first.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: newStatus
                            ? 'Yes, Activate'
                            : 'Yes, Deactivate',
                        confirmButtonColor: newStatus ? 'var(--theme-secondary)' : 'var(--theme-accent)',
                    });

                    if (!selection.isConfirmed) return;

                    $.ajax({
                        url: routeUrl(statusUrlTemplate, row.id),
                        type: 'PATCH',

                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },

                        data: {
                            is_active: newStatus ? 1 : 0,
                        },

                        success: function (response) {
                            table.ajax.reload(null, false);

                            showMessage(
                                response.message || 'Group status updated.'
                            );
                        },

                        error: function (xhr) {
                            showMessage(
                                safeError(
                                    xhr,
                                    'Unable to change group status.'
                                ),
                                false
                            );
                        },
                    });
                }
            );
        });
    </script>

@endsection
