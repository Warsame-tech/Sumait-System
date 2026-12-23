@extends('layouts.app')

@section('title', 'Group Permissions Management')

@section('content')
    @php
        $groups = collect($groups ?? []);
        $canEdit = (bool) ($canEdit ?? false);
        $lookupError = (bool) ($lookupError ?? false);

        $columns = [
            'can_view' => 'View',
            'can_create' => 'Create',
            'can_edit' => 'Edit',
            'can_delete' => 'Delete',
            'can_approve' => 'Approve',
            'can_verify' => 'Verify',
            'can_post' => 'Post',
            'can_reverse' => 'Reverse',
        ];
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1 class="flex items-center gap-3 text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    <i data-lucide="shield-check" class="h-7 w-7 text-[color:var(--theme-secondary-ink)]"></i>
                    Group Permissions Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Assign menu and operation permissions to hospital user groups.
                </p>
            </div>
        </div>

        {{-- GROUP SELECTION --}}
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="grid grid-cols-1 items-end gap-5 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    <label for="permissionGroup" class="mb-2 block text-sm font-semibold text-[color:var(--theme-primary-ink)]">
                        Select User Group <span class="text-red-600">*</span>
                    </label>

                    <select id="permissionGroup"
                            class="w-full rounded-xl border border-slate-300 px-4 py-3 text-sm">
                        <option value="">Select a group to load permissions</option>
                        @foreach($groups as $group)
                            <option value="{{ $group->id }}">
                                {{ $group->name }}
                                {{ $group->is_active ? '' : '(Inactive)' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-2 text-xs text-slate-500">
                        Select a group to view all active menus, submenus and current access rights.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                    <button id="expandAll" type="button" disabled
                            class="rounded-lg border border-slate-300 px-4 py-2.5 text-xs font-semibold text-[color:var(--theme-primary-ink)] disabled:opacity-50">
                        Expand All
                    </button>
                    <button id="collapseAll" type="button" disabled
                            class="rounded-lg border border-slate-300 px-4 py-2.5 text-xs font-semibold text-[color:var(--theme-primary-ink)] disabled:opacity-50">
                        Collapse All
                    </button>
                </div>
            </div>
        </section>

        @if($lookupError)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Unable to load groups. Please contact the system administrator.
            </div>
        @endif

        {{-- STATUS --}}
        <div id="permissionStatus" class="hidden rounded-xl border p-4 text-sm"></div>

        {{-- EMPTY STATE --}}
        <div id="permissionEmpty"
             class="rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center">
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100">
                <i data-lucide="shield" class="h-7 w-7 text-slate-500"></i>
            </div>
            <h2 class="mt-4 text-lg font-bold text-[color:var(--theme-primary-ink)]">
                Select a User Group
            </h2>
            <p class="mt-2 text-sm text-slate-500">
                Menus, submenus and permissions will appear here after selection.
            </p>
        </div>

        {{-- PERMISSIONS MATRIX --}}
        <section id="permissionWorkspace" class="hidden space-y-4">

            <div class="flex flex-wrap items-center justify-between gap-4
                    rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div>
                    <h2 id="selectedGroupTitle" class="text-lg font-bold text-[color:var(--theme-primary-ink)]"></h2>
                    <p id="selectedGroupSummary" class="mt-1 text-xs text-slate-500"></p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                <span id="protectedGroupBadge"
                      class="hidden rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-800">
                    Protected Group
                </span>

                    <span id="unsavedBadge"
                          class="hidden rounded-full bg-orange-100 px-3 py-1 text-xs font-semibold text-orange-800">
                    Unsaved Changes
                </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-slate-500">
                    Check View, Create, Edit, Delete, Approve, Verify, Post or Reverse
                    for each submenu.
                </p>
                <div id="permissionBulkControls" class="flex flex-wrap gap-2">
                    <button id="selectAllView" type="button" disabled
                            class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs font-semibold text-[color:var(--theme-secondary-ink)] disabled:opacity-50">
                        Grant All View
                    </button>
                    <button id="clearAllPermissions" type="button" disabled
                            class="rounded-lg border border-red-200 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 disabled:opacity-50">
                        Clear All
                    </button>
                </div>
            </div>

            {{-- MENU CARDS GENERATED FROM DATABASE --}}
            <div id="menuPermissionContainer" class="space-y-4"></div>

            {{-- SAVE AREA --}}
            <div class="sticky bottom-3 z-20 flex flex-wrap items-center justify-between
                    gap-3 rounded-2xl border border-slate-200 bg-white/95 p-4 shadow-xl backdrop-blur">
                <p class="text-xs text-slate-500">
                    Changes apply to the selected group only.
                </p>

                <button id="saveGroupPermissions" type="button" disabled
                        class="inline-flex items-center justify-center gap-2
                           rounded-xl bg-[var(--theme-secondary)] px-6 py-3 text-sm
                           font-semibold text-white hover:bg-[var(--theme-secondary)]
                           disabled:cursor-not-allowed disabled:opacity-50">
                    <i data-lucide="save" class="h-4 w-4"></i>
                    Save Permissions
                </button>
            </div>
        </section>
    </div>

    {{-- STYLES --}}
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">

    <style>
        #permissionGroup + .select2-container {
            width: 100% !important;
        }

        #permissionGroup + .select2-container .select2-selection--single {
            height: 46px;
            border: 1px solid var(--theme-border);
            border-radius: 11px;
        }

        #permissionGroup + .select2-container .select2-selection__rendered {
            line-height: 44px !important;
            font-size: 13px;
            padding-left: 13px;
        }

        #permissionGroup + .select2-container .select2-selection__arrow {
            height: 44px !important;
        }

        .permission-menu-card {
            border: 1px solid #dbe3ea;
            border-radius: 16px;
            overflow: hidden;
            background: white;
            box-shadow: 0 1px 3px rgba(15,23,42,.04);
        }

        .permission-menu-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            width: 100%;
            padding: 16px 18px;
            background: #eef4f6;
            color:var(--theme-primary-ink);
            text-align: left;
            font-size: 14px;
            font-weight: 700;
        }

        .permission-menu-header:hover {
            background: #e4eef1;
        }

        .permission-menu-body {
            overflow-x: auto;
            max-width: 100%;
        }

        .permission-table {
            width: 100%;
            min-width: 1030px;
            border-collapse: collapse;
        }

        .permission-table th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 11px;
            font-weight: 700;
            padding: 13px 10px;
            border-bottom: 1px solid var(--theme-border);
            text-align: center;
            white-space: nowrap;
        }

        .permission-table th:first-child {
            text-align: left;
            padding-left: 20px;
            min-width: 220px;
        }

        .permission-table td {
            padding: 13px 10px;
            border-bottom: 1px solid #f1f5f9;
            text-align: center;
            font-size: 12px;
        }

        .permission-table td:first-child {
            text-align: left;
            padding-left: 20px;
        }

        .permission-table tbody tr:hover {
            background: #f8fafc;
        }

        .permission-checkbox {
            width: 17px;
            height: 17px;
            accent-color: var(--theme-secondary);
            cursor: pointer;
        }

        .permission-checkbox:disabled {
            cursor: not-allowed;
            opacity: .55;
        }

        .permission-submenu-name {
            font-weight: 650;
            color:var(--theme-primary-ink);
        }

        .permission-route-name {
            color: #94a3b8;
            font-size: 10px;
            margin-top: 4px;
            overflow-wrap: anywhere;
        }

        .permission-menu-count {
            background: white;
            border: 1px solid #dbe3ea;
            color:var(--theme-primary-ink);
            border-radius: 999px;
            font-size: 11px;
            padding: 4px 10px;
            white-space: nowrap;
        }

        .permission-menu-footer {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 18px;
            background: #fbfdfe;
            border-top: 1px solid var(--theme-border);
        }

        .permission-small-button {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 8px 12px;
            background: white;
            color:var(--theme-primary-ink);
            font-size: 11px;
            font-weight: 650;
        }

        .permission-small-button:disabled {
            opacity: .45;
            cursor: not-allowed;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const showUrlTemplate =
                @json(route('group-permissions.show', ['group' => '__ID__']));

            const updateUrlTemplate =
                @json(route('group-permissions.update', ['group' => '__ID__']));

            const csrfToken = @json(csrf_token());
            const canEdit = @json($canEdit);

            const permissionFields = @json(array_keys($columns));

            const workspace = document.getElementById('permissionWorkspace');
            const emptyState = document.getElementById('permissionEmpty');
            const container = document.getElementById('menuPermissionContainer');
            const groupSelect = $('#permissionGroup');
            const statusBox = document.getElementById('permissionStatus');
            const saveButton = document.getElementById('saveGroupPermissions');
            const unsavedBadge = document.getElementById('unsavedBadge');

            let selectedGroupId = '';
            let groupInfo = null;
            let menus = [];
            let editable = false;
            let dirty = false;
            let saving = false;
            let loadSequence = 0;

            const labels = {
                can_view: 'View',
                can_create: 'Create',
                can_edit: 'Edit',
                can_delete: 'Delete',
                can_approve: 'Approve',
                can_verify: 'Verify',
                can_post: 'Post',
                can_reverse: 'Reverse',
            };

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function urlFor(template, id) {
                return template.replace('__ID__', encodeURIComponent(id));
            }

            function message(text, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: String(text),
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                statusBox.textContent = String(text);
                statusBox.className = success
                    ? 'rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-800'
                    : 'rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800';
            }

            function requestError(xhr, fallback) {
                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                if (xhr.status === 409) {
                    return 'The menu structure changed. Reload the selected group before saving.';
                }

                if (xhr.status === 422) {
                    return 'Some permission selections are invalid. Please review them.';
                }

                return fallback;
            }

            function setDirty(value) {
                dirty = value;
                unsavedBadge.classList.toggle('hidden', !dirty);
                saveButton.disabled = !editable || !dirty || saving;
            }

            function setLoading(value) {
                groupSelect.prop('disabled', value);

                document.getElementById('expandAll').disabled = value || !menus.length;
                document.getElementById('collapseAll').disabled = value || !menus.length;

                if (value) {
                    statusBox.className =
                        'rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-800';
                    statusBox.textContent = 'Loading group permissions...';
                } else {
                    statusBox.classList.add('hidden');
                }
            }

            function updateActions() {
                document.getElementById('selectAllView').disabled = !editable;
                document.getElementById('clearAllPermissions').disabled = !editable;
                saveButton.disabled = !editable || !dirty || saving;
            }

            function icons() {
                if (window.lucide?.createIcons) {
                    window.lucide.createIcons();
                }
            }

            function normalizeFlags(flags) {
                const normalized = {};

                permissionFields.forEach(field => {
                    normalized[field] = flags?.[field] === true ||
                        flags?.[field] === 1 ||
                        flags?.[field] === '1';
                });

                return normalized;
            }

            function allRows() {
                return menus.flatMap(menu => menu.submenus || []);
            }

            function findRow(submenuId) {
                return allRows().find(
                    row => String(row.id) === String(submenuId)
                );
            }

            function flagChanged(submenuId, field, checked) {
                const row = findRow(submenuId);
                if (!row || !editable) return;

                row.permissions[field] = checked;

                if (field !== 'can_view' && checked) {
                    row.permissions.can_view = true;
                }

                if (field === 'can_view' && !checked) {
                    permissionFields.forEach(name => {
                        row.permissions[name] = false;
                    });
                }

                refreshRow(submenuId);
                setDirty(true);
            }

            function refreshRow(submenuId) {
                const row = findRow(submenuId);
                if (!row) return;

                const tr = Array.from(
                    container.querySelectorAll('tr[data-submenu-id]')
                ).find(el => el.dataset.submenuId === String(submenuId));

                if (!tr) return;

                permissionFields.forEach(field => {
                    const checkbox = tr.querySelector(
                        `input[data-field="${field}"]`
                    );

                    if (checkbox) {
                        checkbox.checked = !!row.permissions[field];
                    }
                });
            }

            function setMenuPermissions(menuId, enabled) {
                if (!editable) return;

                const menu = menus.find(
                    item => String(item.id) === String(menuId)
                );

                if (!menu) return;

                menu.submenus.forEach(submenu => {
                    permissionFields.forEach(field => {
                        submenu.permissions[field] = enabled;
                    });

                    refreshRow(submenu.id);
                });

                setDirty(true);
            }

            function setAllPermissions(viewOnly = false) {
                if (!editable) return;

                allRows().forEach(row => {
                    permissionFields.forEach(field => {
                        row.permissions[field] = viewOnly
                            ? field === 'can_view'
                            : false;
                    });

                    refreshRow(row.id);
                });

                setDirty(true);
            }

            function renderMenus() {
                container.replaceChildren();

                if (!menus.length) {
                    container.innerHTML = `
                <div class="rounded-xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
                    No active parent menus were found.
                </div>
            `;
                    return;
                }

                menus.forEach(menu => {
                    const rows = (menu.submenus || []).map(submenu => {
                        const checkboxCells = permissionFields.map(field => {
                            const checked = submenu.permissions[field]
                                ? 'checked'
                                : '';

                            const disabled = editable ? '' : 'disabled';

                            return `
                        <td>
                            <input
                                type="checkbox"
                                class="permission-checkbox"
                                data-submenu-id="${submenu.id}"
                                data-field="${field}"
                                aria-label="${escapeHtml(labels[field])} permission for ${escapeHtml(submenu.name)}"
                                ${checked}
                                ${disabled}
                            >
                        </td>
                    `;
                        }).join('');

                        return `
                    <tr data-submenu-id="${submenu.id}">
                        <td>
                            <div class="permission-submenu-name">
                                ${escapeHtml(submenu.name)}
                            </div>
                            <div class="permission-route-name">
                                ${escapeHtml(submenu.route_name || '')}
                            </div>
                        </td>
                        ${checkboxCells}
                    </tr>
                `;
                    }).join('');

                    const card = document.createElement('div');
                    card.className = 'permission-menu-card';
                    card.dataset.menuId = String(menu.id);

                    card.innerHTML = `
                <button type="button"
                        class="permission-menu-header"
                        data-action="toggle-menu"
                        data-menu-id="${menu.id}"
                        aria-expanded="true">
                    <span class="flex items-center gap-3">
                        <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-white">
                            <i data-lucide="folder-tree" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                        </span>
                        <span>${escapeHtml(menu.name)}</span>
                    </span>

                    <span class="flex items-center gap-3">
                        <span class="permission-menu-count">
                            ${(menu.submenus || []).length} submenus
                        </span>
                        <i data-lucide="chevron-up" class="h-4 w-4"></i>
                    </span>
                </button>

                <div class="permission-menu-content">
                    <div class="permission-menu-body">
                        <table class="permission-table">
                            <thead>
                                <tr>
                                    <th>Submenu</th>
                                    ${permissionFields.map(
                        field => `<th>${labels[field]}</th>`
                    ).join('')}
                                </tr>
                            </thead>
                            <tbody>
                                ${rows || `
                                    <tr>
                                        <td colspan="9" class="text-slate-500">
                                            No active submenus.
                                        </td>
                                    </tr>
                                `}
                            </tbody>
                        </table>
                    </div>

                    <div class="permission-menu-footer">
                        <span class="text-xs text-slate-500">
                            ${escapeHtml(menu.name)} permissions
                        </span>

                        <div class="flex gap-2">
                            <button type="button"
                                    class="permission-small-button"
                                    data-action="grant-menu"
                                    data-menu-id="${menu.id}"
                                    ${editable ? '' : 'disabled'}>
                                Grant All
                            </button>
                            <button type="button"
                                    class="permission-small-button"
                                    data-action="clear-menu"
                                    data-menu-id="${menu.id}"
                                    ${editable ? '' : 'disabled'}>
                                Clear
                            </button>
                        </div>
                    </div>
                </div>
            `;

                    container.appendChild(card);
                });

                icons();
            }

            function resetWorkspace() {
                groupInfo = null;
                menus = [];
                editable = false;

                workspace.classList.add('hidden');
                emptyState.classList.remove('hidden');

                container.replaceChildren();
                setDirty(false);
                updateActions();
            }

            function displayGroup(data) {
                groupInfo = data.group;
                menus = data.menus || [];

                editable = canEdit && !!data.editable;

                menus.forEach(menu => {
                    (menu.submenus || []).forEach(submenu => {
                        submenu.permissions = normalizeFlags(submenu.permissions);
                    });
                });

                document.getElementById('selectedGroupTitle').textContent =
                    groupInfo.name + ' Permissions';

                document.getElementById('selectedGroupSummary').textContent =
                    menus.length + ' parent menus · ' +
                    allRows().length + ' submenus';

                document.getElementById('protectedGroupBadge')
                    .classList.toggle('hidden', !groupInfo.is_protected);

                emptyState.classList.add('hidden');
                workspace.classList.remove('hidden');

                renderMenus();
                setDirty(false);
                updateActions();

                document.getElementById('expandAll').disabled = false;
                document.getElementById('collapseAll').disabled = false;
            }

            function loadGroup(groupId) {
                const sequence = ++loadSequence;

                selectedGroupId = String(groupId || '');
                resetWorkspace();

                if (!selectedGroupId) return;

                setLoading(true);

                $.ajax({
                    url: urlFor(showUrlTemplate, selectedGroupId),
                    type: 'GET',
                    headers: {
                        'Accept': 'application/json',
                    },
                    success: function (data) {
                        if (sequence !== loadSequence) return;
                        displayGroup(data);
                    },
                    error: function (xhr) {
                        if (sequence !== loadSequence) return;
                        message(
                            requestError(
                                xhr,
                                'Unable to load group permissions.'
                            ),
                            false
                        );
                    },
                    complete: function () {
                        if (sequence === loadSequence) {
                            setLoading(false);
                        }
                    },
                });
            }

            /*
            |--------------------------------------------------------------------------
            | GROUP SELECTION
            |--------------------------------------------------------------------------
            */

            groupSelect.select2({
                width: '100%',
                placeholder: 'Select a user group',
                allowClear: true,
            });

            groupSelect.on('change', async function () {
                const nextId = String(groupSelect.val() || '');

                if (dirty && window.Swal) {
                    const result = await Swal.fire({
                        title: 'Discard Unsaved Changes?',
                        text: 'Your changes to this group have not been saved.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Discard Changes',
                        confirmButtonColor: 'var(--theme-accent)',
                    });

                    if (!result.isConfirmed) {
                        groupSelect.val(selectedGroupId).trigger(
                            'change.select2'
                        );
                        return;
                    }
                }

                loadGroup(nextId);
            });

            /*
            |--------------------------------------------------------------------------
            | CHECKBOX AND MENU ACTIONS
            |--------------------------------------------------------------------------
            */

            container.addEventListener('change', function (event) {
                const input = event.target.closest(
                    'input.permission-checkbox'
                );

                if (!input) return;

                flagChanged(
                    input.dataset.submenuId,
                    input.dataset.field,
                    input.checked
                );
            });

            container.addEventListener('click', function (event) {
                const button = event.target.closest('button[data-action]');
                if (!button) return;

                const action = button.dataset.action;
                const menuId = button.dataset.menuId;
                const card = button.closest('.permission-menu-card');

                if (action === 'toggle-menu') {
                    const content = card.querySelector('.permission-menu-content');
                    const collapse = !content.classList.contains('hidden');

                    content.classList.toggle('hidden', collapse);
                    button.setAttribute('aria-expanded', String(!collapse));
                }

                if (action === 'grant-menu') {
                    setMenuPermissions(menuId, true);
                }

                if (action === 'clear-menu') {
                    setMenuPermissions(menuId, false);
                }
            });

            document.getElementById('expandAll').addEventListener(
                'click',
                function () {
                    container.querySelectorAll('.permission-menu-content')
                        .forEach(el => el.classList.remove('hidden'));
                }
            );

            document.getElementById('collapseAll').addEventListener(
                'click',
                function () {
                    container.querySelectorAll('.permission-menu-content')
                        .forEach(el => el.classList.add('hidden'));
                }
            );

            document.getElementById('selectAllView').addEventListener(
                'click',
                function () {
                    if (!editable) return;

                    allRows().forEach(row => {
                        row.permissions.can_view = true;
                        refreshRow(row.id);
                    });

                    setDirty(true);
                }
            );

            document.getElementById('clearAllPermissions').addEventListener(
                'click',
                function () {
                    setAllPermissions(false);
                }
            );

            /*
            |--------------------------------------------------------------------------
            | SAVE PERMISSIONS
            |--------------------------------------------------------------------------
            */

            saveButton.addEventListener('click', async function () {
                if (!editable || !dirty || saving || !selectedGroupId) {
                    return;
                }

                if (!window.Swal) {
                    message('Confirmation service is unavailable.', false);
                    return;
                }

                const confirmation = await Swal.fire({
                    title: 'Save Group Permissions?',
                    text: 'Permission changes will affect users belonging to this group.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Save Permissions',
                    confirmButtonColor: 'var(--theme-secondary)',
                });

                if (!confirmation.isConfirmed) return;

                const payload = {
                    permissions: allRows().map(row => ({
                        submenu_id: Number(row.id),
                        ...row.permissions,
                    })),
                };

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: urlFor(updateUrlTemplate, selectedGroupId),
                    type: 'POST',
                    contentType: 'application/json',
                    data: JSON.stringify({
                        ...payload,
                        _method: 'PUT',
                    }),
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },

                    success: function (response) {
                        setDirty(false);
                        message(
                            response.message ||
                            'Group permissions saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        message(
                            requestError(
                                xhr,
                                'Unable to save group permissions.'
                            ),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.textContent = 'Save Permissions';
                        updateActions();
                    },
                });
            });
        });
    </script>

@endsection
