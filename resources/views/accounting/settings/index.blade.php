@extends('layouts.app')

@section('title', 'Accounting Settings')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
    @endphp

    <div class="w-full max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    Accounting Settings
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Configure hospital ledger account mappings
                    for receipts, payments and operational transactions.
                </p>
            </div>

            @if($canCreate)
                <button type="button" id="addMapping"
                        class="rounded-xl bg-[var(--theme-secondary)]
                       px-5 py-3 text-sm font-semibold text-white">
                    + Add Account Mapping
                </button>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200
                bg-white p-5 shadow-sm">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">

                <div>
                    <label class="as-label" for="filterGroup">
                        Accounting Area
                    </label>
                    <select id="filterGroup" class="as-input">
                        <option value="">All Areas</option>
                        @foreach($mappings as $group => $keys)
                            <option value="{{ $group }}">
                                {{ ucwords(str_replace('_', ' ', $group)) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="as-label" for="filterActive">
                        Status
                    </label>
                    <select id="filterActive" class="as-input">
                        <option value="">All Statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>

                <div><label class="as-label" for="filterServiceArea">Service Area</label><select id="filterServiceArea" class="as-input"><option value="">All Service Areas</option>@foreach($serviceAreas as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div class="flex items-end">
                    <button type="button" id="resetMappingFilters"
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
                    Account Mapping Directory
                </h2>
            </div>

            <div class="p-4">
                <table id="settingsTable" class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Accounting Area</th>
                        <th>Mapping</th>
                        <th>Ledger Account</th>
                        <th>Service Area</th>
                        <th>Default</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200
                bg-slate-50 p-4 text-sm text-slate-600">
            An accounting area can have multiple mapped accounts.
            Only one active mapping per service area and mapping type
            can be marked as default.
            Transaction-specific account selection must use
            an eligible active mapping.
        </div>
    </div>

    <div id="mappingModal"
         class="fixed inset-0 z-[100] hidden items-center
            justify-center bg-slate-950/60 p-3"
         role="dialog" aria-modal="true"
         aria-hidden="true" aria-labelledby="mappingModalTitle">

        <div class="flex max-h-[94vh] w-full max-w-xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex items-center justify-between
                    bg-[var(--theme-primary)] px-6 py-4 text-white">
                <div>
                    <h2 id="mappingModalTitle" class="text-lg font-bold">
                        Add Account Mapping
                    </h2>
                    <p class="mt-1 text-xs text-slate-200">
                        Link an existing Chart of Accounts record.
                    </p>
                </div>

                <button type="button" id="closeMappingModal"
                        aria-label="Close"
                        class="text-2xl">&times;</button>
            </div>

            <form id="mappingForm" class="overflow-y-auto p-6" novalidate>
                @csrf

                <div class="space-y-4">
                    <div>
                        <label class="as-label" for="settingGroup">
                            Accounting Area *
                        </label>
                        <select id="settingGroup"
                                name="setting_group"
                                class="as-input" required>
                            <option value="">Select Area</option>
                            @foreach($mappings as $group => $keys)
                                <option value="{{ $group }}">
                                    {{ ucwords(str_replace('_', ' ', $group)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="as-label" for="settingKey">
                            Mapping Type *
                        </label>
                        <select id="settingKey"
                                name="setting_key"
                                class="as-input" required>
                            <option value="">Select Mapping</option>
                        </select>
                    </div>

                    <div>
                        <label class="as-label" for="accountId">
                            Ledger Account *
                        </label>
                        <select id="accountId" name="account_id"
                                class="as-input" required>
                            <option value="">Select Ledger Account</option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}">
                                    {{ $account->account_code }}
                                    — {{ $account->account_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div><label class="as-label" for="serviceArea">Service Area *</label><select id="serviceArea" name="service_area" class="as-input" required>@foreach($serviceAreas as $value => $label)<option value="{{ $value }}" @selected($value === 'general')>{{ $label }}</option>@endforeach</select><p class="mt-2 text-xs text-slate-500">For receipts and payments, choose the service that may use this account. Map a shared account separately for each service. Existing mappings remain General until assigned.</p></div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="flex items-center gap-3 rounded-lg
                                  border border-slate-200 p-3 text-sm">
                            <input id="mappingActive"
                                   type="checkbox" checked
                                   class="h-4 w-4 accent-[var(--theme-secondary)]">
                            Active Mapping
                        </label>

                        <label class="flex items-center gap-3 rounded-lg
                                  border border-slate-200 p-3 text-sm">
                            <input id="mappingDefault"
                                   type="checkbox"
                                   class="h-4 w-4 accent-[var(--theme-secondary)]">
                            Default Account
                        </label>
                    </div>

                    <p class="text-xs text-slate-500">
                        Making a mapping the default automatically
                        removes the default flag from other mappings
                        of the same accounting area, service area and mapping type.
                    </p>

                    <div id="mappingErrors"
                         class="hidden rounded-lg bg-red-50
                            p-3 text-sm text-red-700"
                         role="alert"></div>
                </div>

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" id="cancelMappingModal"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Cancel
                    </button>

                    <button type="submit" id="saveMapping"
                            class="rounded-lg bg-[var(--theme-secondary)]
                               px-5 py-2.5 text-sm font-semibold text-white">
                        Save Mapping
                    </button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <style>
        .as-label {
            display:block;
            margin-bottom:6px;
            font-size:12px;
            font-weight:600;
            color:var(--theme-primary-ink);
        }
        .as-input {
            width:100%;
            min-height:42px;
            padding:9px 11px;
            border:1px solid var(--theme-border);
            border-radius:8px;
            background:#fff;
            color:var(--theme-primary-ink);
            font-size:13px;
        }
        .as-input:focus {
            outline:none;
            border-color:var(--theme-secondary);
            box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }
        .as-input:disabled {
            background:#f1f5f9;
        }
        .as-action {
            display:inline-block;
            padding:6px 10px;
            margin:2px;
            border:1px solid var(--theme-border);
            border-radius:7px;
            background:#fff;
            font-size:11px;
            font-weight:600;
        }
        #settingsTable thead th {
            background:#f8fafc;
            color:var(--theme-primary-ink);
            font-size:12px;
            padding:12px;
            white-space:nowrap;
        }
        #settingsTable tbody td {
            padding:11px;
            font-size:12px;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const el = id => document.getElementById(id);
            const csrf = @json(csrf_token());
            const mappings = @json($mappings);
            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const urls = {
                index: @json(route('accounting.settings.index')),
                store: @json(route('accounting.settings.store')),
                update: @json(route('accounting.settings.update', [
            'accountingSetting' => '__ID__'
        ])),
            };

            const urlFor = id => urls.update.replace(
                '__ID__',
                encodeURIComponent(id)
            );

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            const modal = el('mappingModal');
            const form = el('mappingForm');

            let current = null;
            let mode = 'create';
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

            function setKeys(group, selected = '') {
                const select = el('settingKey');
                select.innerHTML =
                    '<option value="">Select Mapping</option>';

                const available = mappings[group] || {};

                Object.entries(available).forEach(([key, label]) => {
                    select.add(new Option(label, key));
                });

                select.value = selected;
                syncServiceArea();
            }

            function syncServiceArea() {
                const group = el('settingGroup').value, key = el('settingKey').value;
                const serviceSpecific = ['receipts', 'payments'].includes(group);
                el('serviceArea').disabled = mode === 'view' || !serviceSpecific;
                if (!serviceSpecific) el('serviceArea').value = group === 'billing' && key === 'consultation_discount_account'
                    ? 'consultation' : key === 'discount_account' && ['pharmacy','laboratory','radiology','inpatient'].includes(group) ? group : 'general';
            }

            function clearErrors() {
                el('mappingErrors').textContent = '';
                el('mappingErrors').classList.add('hidden');
            }

            function resetForm() {
                form.reset();
                clearErrors();

                current = null;
                mode = 'create';

                ['settingGroup','settingKey','accountId','serviceArea',
                    'mappingActive','mappingDefault'].forEach(id => {
                    el(id).disabled = false;
                });

                el('settingGroup').value = '';
                el('serviceArea').value = 'general';
                setKeys('');
                el('accountId').value = '';
                el('mappingActive').checked = true;
                el('mappingDefault').checked = false;

                el('saveMapping').classList.remove('hidden');
                el('saveMapping').disabled = false;
            }

            function openCreate() {
                if (!canCreate) return;

                resetForm();
                el('mappingModalTitle').textContent = 'Add Account Mapping';
                el('saveMapping').textContent = 'Save Mapping';
                openModal();
            }

            function fillForm(row) {
                el('settingGroup').value = row.setting_group;
                setKeys(row.setting_group, row.setting_key);
                el('accountId').value = row.account_id ?? '';
                el('serviceArea').value = row.service_area || 'general';
                el('mappingActive').checked = Boolean(row.is_active);
                el('mappingDefault').checked = Boolean(row.is_default);
            }

            function openEdit(row) {
                if (!canEdit) return;

                resetForm();
                current = row;
                mode = 'edit';

                fillForm(row);
                el('mappingModalTitle').textContent = 'Edit Account Mapping';
                el('saveMapping').textContent = 'Update Mapping';
                openModal();
            }

            function openView(row) {
                resetForm();

                current = row;
                mode = 'view';
                fillForm(row);

                el('mappingModalTitle').textContent = 'Account Mapping Details';

                ['settingGroup','settingKey','accountId','serviceArea',
                    'mappingActive','mappingDefault'].forEach(id => {
                    el(id).disabled = true;
                });

                el('saveMapping').classList.add('hidden');
                openModal();
            }

            el('settingGroup').addEventListener('change', function () {
                setKeys(this.value);
            });
            el('settingKey').addEventListener('change', syncServiceArea);

            el('mappingActive').addEventListener('change', function () {
                if (!this.checked) {
                    el('mappingDefault').checked = false;
                }
            });

            el('mappingDefault').addEventListener('change', function () {
                if (this.checked) {
                    el('mappingActive').checked = true;
                }
            });

            const table = $('#settingsTable').DataTable({
                processing:true,
                serverSide:true,
                pageLength:10,
                lengthMenu:[10,25,50,100],
                autoWidth:false,
                scrollX:true,
                order:[[0,'asc']],

                ajax:{
                    url:urls.index,
                    method:'GET',
                    headers:{Accept:'application/json'},
                    data:data => {
                        data.setting_group = el('filterGroup').value;
                        data.service_area = el('filterServiceArea').value;
                        data.active = el('filterActive').value;
                    },
                    error:xhr => notify(
                        xhr.responseJSON?.message ||
                        'Unable to load account mappings.',
                        false
                    ),
                },

                columns:[
                    {
                        data:'setting_group',
                        render:value => escapeHtml(
                            String(value).replaceAll('_', ' ').toUpperCase()
                        ),
                    },
                    {
                        data:'setting_label',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'account_display',
                        render:value => escapeHtml(value),
                    },
                    {
                        data:'service_area_label',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'is_default',
                        render:value => value
                            ? '<span class="font-bold text-[color:var(--theme-secondary-ink)]">Default</span>'
                            : '—',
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
                        render:function (value, type) {
                            if (type !== 'display') return '';

                            let html =
                                '<button type="button" class="as-action" data-action="view">View</button>';

                            if (canEdit) {
                                html +=
                                    '<button type="button" class="as-action text-[color:var(--theme-secondary-ink)]" data-action="edit">Edit</button>';
                            }

                            return html;
                        },
                    },
                ],
            });

            function reload() {
                table.ajax.reload(null, false);
            }

            el('filterGroup').addEventListener('change', reload);
            el('filterActive').addEventListener('change', reload);
            el('filterServiceArea').addEventListener('change', reload);

            el('resetMappingFilters').addEventListener('click', () => {
                el('filterGroup').value = '';
                el('filterActive').value = '';
                el('filterServiceArea').value = '';
                table.search('');
                reload();
            });

            el('addMapping')?.addEventListener('click', openCreate);
            el('closeMappingModal').addEventListener('click', closeModal);
            el('cancelMappingModal').addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            $('#settingsTable tbody').on(
                'click',
                'button[data-action]',
                function () {
                    const button = $(this);
                    let row = table.row(button.closest('tr')).data();

                    if (!row) {
                        row = table.row(
                            button.closest('tr').prev()
                        ).data();
                    }

                    if (!row) return;

                    if (button.data('action') === 'view') {
                        openView(row);
                    } else if (button.data('action') === 'edit') {
                        openEdit(row);
                    }
                }
            );

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;
                if (mode === 'create' && !canCreate) return;
                if (mode === 'edit' && !canEdit) return;

                clearErrors();

                const payload = new FormData();
                payload.append('service_area', el('serviceArea').value);

                payload.append(
                    'setting_group',
                    el('settingGroup').value
                );
                payload.append(
                    'setting_key',
                    el('settingKey').value
                );
                payload.append(
                    'account_id',
                    el('accountId').value
                );
                payload.append(
                    'is_active',
                    el('mappingActive').checked ? '1' : '0'
                );
                payload.append(
                    'is_default',
                    el('mappingDefault').checked ? '1' : '0'
                );

                if (mode === 'edit') {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                el('saveMapping').disabled = true;

                $.ajax({
                    url:mode === 'edit'
                        ? urlFor(current.id)
                        : urls.store,
                    method:'POST',
                    data:payload,
                    processData:false,
                    contentType:false,
                    headers:{
                        'X-CSRF-TOKEN':csrf,
                        Accept:'application/json',
                    },
                    success:async response => {
                        saving = false;
                        closeModal();
                        reload();
                        await notify(response.message);
                    },
                    error:xhr => {
                        const errors = xhr.responseJSON?.errors || {};
                        const messages = Object.values(errors).flat();

                        if (messages.length) {
                            el('mappingErrors').textContent =
                                messages.join(' ');
                            el('mappingErrors').classList.remove('hidden');
                        }

                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to save account mapping.',
                            false
                        );
                    },
                    complete:() => {
                        saving = false;
                        el('saveMapping').disabled = false;
                    },
                });
            });
        });
    </script>
@endsection
