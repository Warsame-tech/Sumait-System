@extends('layouts.app')

@section('title', 'Chart of Accounts')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Chart of Accounts
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage hospital financial ledger accounts.
                </p>
            </div>

            @if($canCreate)
                <button type="button" id="addAccountButton"
                        class="inline-flex items-center gap-2 rounded-xl
                           bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold
                           text-white hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="plus" class="h-4 w-4"></i>
                    Add Account
                </button>
            @endif
        </div>

        {{-- FILTERS --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div class="coa-field">
                    <label for="filterAccountType">Account Type</label>
                    <select id="filterAccountType" class="coa-input">
                        <option value="">All Types</option>
                        @foreach($types as $type)
                            <option value="{{ $type->id }}">
                                {{ $type->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="coa-field">
                    <label for="filterAccountStatus">Account Status</label>
                    <select id="filterAccountStatus" class="coa-input">
                        <option value="">All Statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button id="resetAccountFilters" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm font-semibold">
                        Reset Filters
                    </button>
                </div>
            </div>
        </section>

        {{-- ACCOUNTS TABLE --}}
        <section class="overflow-hidden rounded-2xl border
                    border-slate-200 bg-white shadow-sm">

            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-[color:var(--theme-primary-ink)]">
                    General Ledger Accounts
                </h2>
            </div>

            <div class="min-w-0 p-4">
                <table id="accountsTable"
                       class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Account Code</th>
                        <th>Account Name</th>
                        <th>Type</th>
                        <th>Parent</th>
                        <th>Normal Balance</th>
                        <th>Posting</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- ACCOUNT MODAL --}}
    <div id="accountModal"
         class="fixed inset-0 z-[100] hidden items-center justify-center
            bg-slate-950/60 p-3"
         role="dialog"
         aria-modal="true"
         aria-labelledby="accountModalTitle"
         aria-hidden="true">

        <div class="flex max-h-[94vh] w-full max-w-3xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="accountModalTitle" class="text-lg font-bold">
                        Add Ledger Account
                    </h2>
                    <p id="accountModalSubtitle"
                       class="mt-1 text-xs text-slate-200">
                        Complete the account details.
                    </p>
                </div>

                <button id="closeAccountModal"
                        type="button"
                        aria-label="Close"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="accountForm" class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf
                <input id="accountId" type="hidden">

                <div class="min-h-0 flex-1 overflow-y-auto p-5">

                    <div id="accountLockNotice"
                         class="mb-4 hidden rounded-xl border border-blue-200
                            bg-blue-50 p-4 text-sm text-blue-800">
                        <strong>Account structure protected.</strong>
                        This account has child accounts or financial references.
                        You may change its name and description only.
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">

                        <div class="coa-field">
                            <label for="accountCode">Account Code *</label>
                            <input id="accountCode"
                                   name="account_code"
                                   maxlength="30"
                                   class="coa-input"
                                   required>
                        </div>

                        <div class="coa-field">
                            <label for="accountName">Account Name *</label>
                            <input id="accountName"
                                   name="account_name"
                                   maxlength="180"
                                   class="coa-input"
                                   required>
                        </div>

                        <div class="coa-field">
                            <label for="accountType">Account Type *</label>
                            <select id="accountType"
                                    name="account_type_id"
                                    class="coa-input coa-select"
                                    required>
                                <option value="">Select Type</option>
                                @foreach($types as $type)
                                    <option value="{{ $type->id }}"
                                            data-normal="{{ $type->normal_balance }}"
                                            data-category="{{ $type->category }}">
                                        {{ $type->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="coa-field">
                            <label for="accountParent">Parent Account</label>
                            <select id="accountParent"
                                    name="parent_id"
                                    class="coa-input coa-select">
                                <option value="">No Parent / Root Account</option>
                                @foreach($parents as $parent)
                                    <option value="{{ $parent->id }}"
                                            data-type="{{ $parent->account_type_id }}">
                                        {{ $parent->account_code }} —
                                        {{ $parent->account_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="coa-field">
                            <label for="accountNormal">Normal Balance *</label>
                            <select id="accountNormal"
                                    name="normal_balance"
                                    class="coa-input">
                                <option value="debit">Debit</option>
                                <option value="credit">Credit</option>
                            </select>
                            <p class="mt-1 text-xs text-slate-500">
                                Automatically calculated from type and contra status.
                            </p>
                        </div>

                        <div class="coa-field">
                            <label for="accountStatus">Status</label>
                            <select id="accountStatus"
                                    name="is_active"
                                    class="coa-input">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>

                        <div class="space-y-3 sm:col-span-2">
                            <label class="coa-check">
                                <input id="accountContra"
                                       name="is_contra"
                                       type="checkbox" value="1">
                                Contra Account
                            </label>

                            <label class="coa-check">
                                <input id="accountPostable"
                                       name="is_postable"
                                       type="checkbox" value="1" checked>
                                Allow Financial Posting
                            </label>

                            <label class="coa-check">
                                <input id="accountControl"
                                       name="is_control_account"
                                       type="checkbox" value="1">
                                Subledger Control Account
                            </label>

                            <label class="coa-check">
                                <input id="accountManual"
                                       name="allow_manual_posting"
                                       type="checkbox" value="1" checked>
                                Allow Manual Journal Posting
                            </label>
                        </div>

                        <div class="coa-field sm:col-span-2">
                            <label for="accountDescription">Description</label>
                            <textarea id="accountDescription"
                                      name="description"
                                      rows="4"
                                      maxlength="5000"
                                      class="coa-input"></textarea>
                        </div>
                    </div>

                    <div id="accountErrors"
                         role="alert"
                         class="mt-4 hidden rounded-lg bg-red-50 p-3
                            text-sm text-red-700"></div>
                </div>

                <div class="flex shrink-0 justify-end gap-3
                        border-t border-slate-100 bg-slate-50 px-5 py-4">
                    <button id="cancelAccountModal"
                            type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Cancel
                    </button>

                    <button id="saveAccountButton"
                            type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5
                               text-sm font-semibold text-white
                               disabled:opacity-50">
                        Save Account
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
        .coa-field label {
            display:block;
            margin-bottom:6px;
            font-size:12px;
            font-weight:600;
            color:var(--theme-primary-ink);
        }
        .coa-input {
            width:100%;
            min-height:41px;
            border:1px solid var(--theme-border);
            border-radius:8px;
            background:white;
            padding:9px 11px;
            color:var(--theme-primary-ink);
            font-size:13px;
        }
        .coa-input:focus {
            outline:none;
            border-color:var(--theme-secondary);
            box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }
        /* Browsers treat every <select> as :read-only, so target real read-only fields only. */
        .coa-input:disabled,
        .coa-input[readonly] {
            background:#f1f5f9;
            color:var(--theme-primary-ink);
            cursor:not-allowed;
        }
        .coa-check {
            display:flex;
            align-items:center;
            gap:9px;
            font-size:13px;
            font-weight:500;
        }
        .coa-check input {
            width:16px;
            height:16px;
            accent-color:var(--theme-secondary);
        }
        #accountModal .select2-container {
            width:100%!important;
        }
        #accountModal .select2-selection--single {
            height:41px!important;
            border:1px solid var(--theme-border)!important;
            border-radius:8px!important;
        }
        #accountModal .select2-selection__rendered {
            line-height:39px!important;
        }
        #accountModal .select2-selection__arrow {
            height:39px!important;
        }
        #accountModal .select2-container--disabled
        .select2-selection--single {
            background:#f1f5f9!important;
        }
        #accountsTable {
            width:100%!important;
        }
        #accountsTable thead th {
            background:#f8fafc;
            color:var(--theme-primary-ink);
            padding:12px 10px;
            font-size:12px;
            white-space:nowrap;
        }
        #accountsTable tbody td {
            padding:11px 10px;
            font-size:12px;
            vertical-align:middle;
        }
        .coa-action {
            display:inline-flex;
            align-items:center;
            padding:6px 10px;
            margin-right:4px;
            border:1px solid var(--theme-border);
            border-radius:7px;
            font-size:11px;
            font-weight:600;
            background:white;
            cursor:pointer;
        }
        .coa-action:hover {
            background:#f1f5f9;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const get = id => document.getElementById(id);

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const urls = {
                index: @json(route('accounting.accounts.index')),
                store: @json(route('accounting.accounts.store')),
                update: @json(route('accounting.accounts.update', ['account' => '__ID__'])),
                status: @json(route('accounting.accounts.status', ['account' => '__ID__'])),
            };

            const csrf = @json(csrf_token());

            const modal = get('accountModal');
            const form = get('accountForm');
            const saveButton = get('saveAccountButton');

            let mode = 'create';
            let currentAccount = null;
            let saving = false;

            const bool = value =>
                value === true ||
                value === 1 ||
                value === '1' ||
                value === 'true';

            const urlFor = (template, id) =>
                template.replace('__ID__', encodeURIComponent(id));

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            const protectedFields = [
                'accountCode',
                'accountType',
                'accountParent',
                'accountNormal',
                'accountStatus',
                'accountContra',
                'accountPostable',
                'accountControl',
                'accountManual',
            ];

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

            async function confirmChange(title, text) {
                if (!window.Swal) {
                    await notify('Confirmation service is unavailable.', false);
                    return false;
                }

                const result = await Swal.fire({
                    title,
                    text,
                    icon:'question',
                    showCancelButton:true,
                    confirmButtonText:'Yes, Continue',
                    confirmButtonColor:'var(--theme-primary)',
                });

                return result.isConfirmed;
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

            function setSelect(id, value) {
                $('#' + id)
                    .val(value === null || value === undefined
                        ? '' : String(value))
                    .trigger('change.select2');
            }

            function clearErrors() {
                get('accountErrors').textContent = '';
                get('accountErrors').classList.add('hidden');
            }

            function displayErrors(xhr) {
                const errors = xhr.responseJSON?.errors || {};
                const messages = Object.values(errors).flat();

                if (messages.length) {
                    get('accountErrors').textContent =
                        [...new Set(messages.map(String))].join(' ');
                    get('accountErrors').classList.remove('hidden');
                }
            }

            function structuralLocked() {
                return mode === 'edit' &&
                    bool(currentAccount?.structure_locked);
            }

            function normalBalance() {
                if (mode === 'view' || structuralLocked()) return;

                const selected = get('accountType').selectedOptions[0];
                const original = selected?.dataset.normal || 'debit';

                get('accountNormal').value =
                    get('accountContra').checked
                        ? (original === 'debit' ? 'credit' : 'debit')
                        : original;
            }

            function enforcePostingControls() {
                if (mode === 'view' || structuralLocked()) return;

                if (!get('accountPostable').checked) {
                    get('accountManual').checked = false;
                    get('accountControl').checked = false;
                }

                if (get('accountControl').checked) {
                    get('accountPostable').checked = true;
                    get('accountManual').checked = false;
                }
            }

            function filterParents() {
                if (mode === 'view' || structuralLocked()) return;

                const type = get('accountType').value;
                const ownId = get('accountId').value;
                const parentSelect = get('accountParent');
                const currentValue = parentSelect.value;

                let valid = currentValue === '';

                Array.from(parentSelect.options).forEach(option => {
                    if (!option.value) return;

                    const permitted =
                        option.dataset.type === type &&
                        option.value !== ownId;

                    option.disabled = !permitted;
                    option.hidden = !permitted;

                    if (option.value === currentValue && permitted) {
                        valid = true;
                    }
                });

                if (!valid) {
                    setSelect('accountParent', '');
                }
            }

            get('accountType').addEventListener('change', function () {
                normalBalance();
                filterParents();
            });

            get('accountContra').addEventListener(
                'change', normalBalance
            );

            get('accountPostable').addEventListener(
                'change', enforcePostingControls
            );

            get('accountControl').addEventListener(
                'change', enforcePostingControls
            );

            $('#accountType, #accountParent').select2({
                dropdownParent:$('#accountModal'),
                width:'100%',
                allowClear:true,
            });

            function resetForm() {
                mode = 'create';
                currentAccount = null;
                saving = false;

                form.reset();
                get('accountId').value = '';
                clearErrors();

                get('accountPostable').checked = true;
                get('accountManual').checked = true;
                get('accountContra').checked = false;
                get('accountControl').checked = false;
                get('accountStatus').value = '1';

                document.querySelectorAll(
                    '#accountForm input, #accountForm select, #accountForm textarea'
                ).forEach(element => {
                    element.disabled = false;
                    element.readOnly = false;
                });

                Array.from(get('accountParent').options).forEach(option => {
                    option.disabled = false;
                    option.hidden = false;
                });

                setSelect('accountType', '');
                setSelect('accountParent', '');

                get('accountLockNotice').classList.add('hidden');

                saveButton.classList.remove('hidden');
                saveButton.disabled = false;
                saveButton.textContent = 'Save Account';
            }

            function fillForm(row) {
                get('accountId').value = row.id;
                get('accountCode').value = row.account_code;
                get('accountName').value = row.account_name;

                setSelect('accountType', row.account_type_id);

                if (
                    row.parent_id &&
                    !Array.from(get('accountParent').options)
                        .some(option =>
                            option.value === String(row.parent_id))
                ) {
                    get('accountParent').add(
                        new Option(
                            row.parent_name || String(row.parent_id),
                            row.parent_id,
                            false,
                            false
                        )
                    );
                }

                setSelect('accountParent', row.parent_id);

                get('accountNormal').value = row.normal_balance;
                get('accountStatus').value =
                    bool(row.is_active) ? '1' : '0';

                get('accountContra').checked = bool(row.is_contra);
                get('accountPostable').checked = bool(row.is_postable);
                get('accountControl').checked =
                    bool(row.is_control_account);
                get('accountManual').checked =
                    bool(row.allow_manual_posting);

                get('accountDescription').value =
                    row.description || '';
            }

            function lockFields() {
                protectedFields.forEach(id => {
                    const element = get(id);
                    element.disabled = true;
                    element.readOnly = true;
                });

                $('#accountType, #accountParent')
                    .prop('disabled', true)
                    .trigger('change.select2');

                get('accountLockNotice').classList.remove('hidden');
            }

            function addAccount() {
                if (!canCreate) return;

                resetForm();
                mode = 'create';

                get('accountModalTitle').textContent =
                    'Add Ledger Account';
                get('accountModalSubtitle').textContent =
                    'Create a new hospital ledger account.';

                openModal();
            }

            function editAccount(row) {
                if (!canEdit) return;

                resetForm();

                mode = 'edit';
                currentAccount = row;

                fillForm(row);

                get('accountModalTitle').textContent =
                    'Edit Ledger Account';

                if (structuralLocked()) {
                    get('accountModalSubtitle').textContent =
                        'Financially protected account — limited editing.';
                    lockFields();
                } else {
                    get('accountModalSubtitle').textContent =
                        'Full editing is available for this unused account.';
                }

                saveButton.textContent = 'Update Account';
                openModal();
            }

            function viewAccount(row) {
                resetForm();

                mode = 'view';
                currentAccount = row;

                fillForm(row);

                get('accountModalTitle').textContent =
                    'Ledger Account Details';

                get('accountModalSubtitle').textContent =
                    row.account_code + ' — ' + row.account_name;

                document.querySelectorAll(
                    '#accountForm input, #accountForm select, #accountForm textarea'
                ).forEach(element => {
                    element.disabled = true;
                    element.readOnly = true;
                });

                $('#accountType, #accountParent')
                    .prop('disabled', true)
                    .trigger('change.select2');

                saveButton.classList.add('hidden');
                openModal();
            }

            const table = $('#accountsTable').DataTable({
                processing:true,
                serverSide:true,
                searching:true,
                ordering:true,
                paging:true,
                pageLength:25,
                lengthMenu:[10,25,50,100],
                scrollX:true,
                scrollCollapse:true,
                autoWidth:false,
                order:[[0,'asc']],

                ajax:{
                    url:urls.index,
                    method:'GET',
                    headers:{Accept:'application/json'},
                    data:function (data) {
                        data.account_type_id =
                            get('filterAccountType').value;
                        data.active =
                            get('filterAccountStatus').value;
                    },
                    error:function () {
                        notify('Unable to load Chart of Accounts.', false);
                    },
                },

                columns:[
                    {
                        data:'account_code',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'account_name',
                        render:function (value, type, row) {
                            if (type !== 'display') return value ?? '';

                            const system = bool(row.is_system)
                                ? '<span class="ml-2 rounded bg-slate-100 px-2 py-1 text-[10px] text-slate-600">System</span>'
                                : '';

                            return '<span class="font-semibold text-[color:var(--theme-primary-ink)]">' +
                                escapeHtml(value) + '</span>' + system;
                        },
                    },
                    {
                        data:'account_type',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'parent_name',
                        defaultContent:'—',
                        render:value => escapeHtml(value || '—'),
                    },
                    {
                        data:'normal_balance',
                        render:value =>
                            escapeHtml(String(value || '').toUpperCase()),
                    },
                    {
                        data:'is_postable',
                        render:value => bool(value)
                            ? '<span class="font-semibold text-emerald-700">Postable</span>'
                            : '<span class="text-slate-500">Heading</span>',
                    },
                    {
                        data:'is_active',
                        render:value => bool(value)
                            ? '<span class="font-semibold text-emerald-700">Active</span>'
                            : '<span class="font-semibold text-red-700">Inactive</span>',
                    },
                    {
                        data:null,
                        orderable:false,
                        searchable:false,
                        render:function (value, type, row) {
                            if (type !== 'display') return '';

                            let actions = `
                        <button type="button"
                                data-action="view"
                                class="coa-action text-[color:var(--theme-primary-ink)]">
                            View
                        </button>
                    `;

                            if (canEdit) {
                                actions += `
                            <button type="button"
                                    data-action="edit"
                                    class="coa-action text-[color:var(--theme-secondary-ink)]">
                                Edit
                            </button>
                            <button type="button"
                                    data-action="status"
                                    class="coa-action text-amber-700">
                                ${bool(row.is_active)
                                    ? 'Deactivate'
                                    : 'Activate'}
                            </button>
                        `;
                            }

                            return '<div class="flex whitespace-nowrap">' +
                                actions + '</div>';
                        },
                    },
                ],
            });

            get('filterAccountType').addEventListener(
                'change', () => table.ajax.reload()
            );

            get('filterAccountStatus').addEventListener(
                'change', () => table.ajax.reload()
            );

            get('resetAccountFilters').addEventListener('click', () => {
                get('filterAccountType').value = '';
                get('filterAccountStatus').value = '';
                table.search('');
                table.ajax.reload();
            });

            get('addAccountButton')
                ?.addEventListener('click', addAccount);

            get('closeAccountModal')
                .addEventListener('click', closeModal);

            get('cancelAccountModal')
                .addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;

                const isEdit = mode === 'edit';
                const accountId = get('accountId').value;

                if (
                    (!isEdit && !canCreate) ||
                    (isEdit && !canEdit)
                ) return;

                clearErrors();

                let payload;

                if (structuralLocked()) {
                    payload = new FormData();

                    payload.append(
                        'account_name',
                        get('accountName').value.trim()
                    );

                    payload.append(
                        'description',
                        get('accountDescription').value
                    );
                } else {
                    enforcePostingControls();
                    normalBalance();

                    payload = new FormData(form);

                    [
                        'is_contra',
                        'is_postable',
                        'is_control_account',
                        'allow_manual_posting',
                    ].forEach(name => {
                        payload.set(
                            name,
                            form.elements[name].checked ? '1' : '0'
                        );
                    });
                }

                if (isEdit) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url:isEdit
                        ? urlFor(urls.update, accountId)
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

                        table.ajax.reload(null, false);

                        await notify(
                            response.message || 'Account saved.'
                        );
                    },

                    error:function (xhr) {
                        displayErrors(xhr);

                        notify(
                            xhr.status === 403
                                ? 'You do not have permission to edit this account.'
                                : xhr.responseJSON?.message ||
                                'Unable to save the account.',
                            false
                        );
                    },

                    complete:function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = isEdit
                            ? 'Update Account'
                            : 'Save Account';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | TABLE ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#accountsTable tbody').on(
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
                        viewAccount(row);
                        return;
                    }

                    if (action === 'edit') {
                        editAccount(row);
                        return;
                    }

                    if (action !== 'status' || !canEdit) return;

                    if (!window.Swal) {
                        notify('Confirmation service is unavailable.', false);
                        return;
                    }

                    const result = await Swal.fire({
                        title:bool(row.is_active)
                            ? 'Deactivate Account?'
                            : 'Activate Account?',
                        text:row.account_code + ' — ' + row.account_name,
                        icon:'question',
                        showCancelButton:true,
                        confirmButtonText:'Yes, Continue',
                        cancelButtonText:'Cancel',
                        confirmButtonColor:'var(--theme-primary)',
                    });

                    if (!result.isConfirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url:urlFor(urls.status, row.id),
                        method:'PATCH',
                        headers:{
                            'X-CSRF-TOKEN':csrf,
                            Accept:'application/json',
                        },

                        success:function (response) {
                            table.ajax.reload(null, false);
                            notify(
                                response.message ||
                                'Account status updated.'
                            );
                        },

                        error:function (xhr) {
                            notify(
                                xhr.responseJSON?.message ||
                                'Unable to update account status.',
                                false
                            );
                        },

                        complete:function () {
                            button.prop('disabled', false);
                        },
                    });
                }
            );

            if (window.lucide?.createIcons) {
                window.lucide.createIcons();
            }
        });
    </script>

@endsection
