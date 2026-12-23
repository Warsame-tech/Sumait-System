@extends('layouts.app')

@section('title', 'Users Management')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $lookupError = (bool) ($lookupError ?? false);

        $groups = collect($groups ?? []);
        $employees = collect($employees ?? []);
        $dashboards = collect($dashboards ?? []);
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Users Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage user accounts, group membership and dashboard access.
                </p>
            </div>

            @if($canCreate && !$lookupError)
                <button id="addUserButton" type="button"
                        class="inline-flex items-center gap-2 rounded-xl
                           bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold
                           text-white hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="user-plus" class="h-4 w-4"></i>
                    Add User
                </button>
            @endif
        </div>

        @if($lookupError)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                User reference data could not be loaded.
                Please contact the system administrator.
            </div>
        @endif

        @if(!$lookupError && $dashboards->isEmpty())
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                No dashboards are available. Configure at least one dashboard
                before registering new users.
            </div>
        @endif

        <div id="userFeedback" class="hidden" role="status" aria-live="polite"></div>

        {{-- USER DIRECTORY --}}
        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-5">
                <h2 class="flex items-center gap-2 font-bold text-[color:var(--theme-primary-ink)]">
                    <i data-lucide="users-round" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                    User Directory
                </h2>
            </div>

            <div class="w-full min-w-0 p-3 md:p-5">
                <table id="usersTable" class="display stripe hover w-full"
                       style="width:100%" aria-label="Hospital ERP users">
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Group</th>
                        <th>Employee</th>
                        <th>Dashboards</th>
                        <th>Status</th>
                        <th>Last Login</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>


    {{-- =============================================================
         ADD / EDIT USER MODAL
    ============================================================= --}}
    <div id="userModal"
         class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-2 sm:p-5"
         role="dialog" aria-modal="true"
         aria-labelledby="userModalTitle" aria-hidden="true">

        <div class="flex max-h-[95vh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div class="flex items-center gap-3">
                    <div class="rounded-lg bg-white/10 p-3">
                        <i data-lucide="user-round" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 id="userModalTitle" class="text-lg font-semibold">Add User</h2>
                        <p class="mt-1 text-xs text-slate-200">
                            User registration, group and dashboard assignment
                        </p>
                    </div>
                </div>
                <button id="closeUserModal" type="button"
                        class="rounded-lg p-2 hover:bg-white/10"
                        aria-label="Close user form">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="userForm" class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf
                <input type="hidden" id="userId">

                <div class="min-h-0 flex-1 space-y-7 overflow-y-auto p-5 sm:p-6">

                    {{-- 1. GROUP --}}
                    <section>
                        <h3 class="user-section-title">1. User Group Assignment</h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label class="user-label" for="userGroup">
                                    User Group <span class="text-red-600">*</span>
                                </label>
                                <select id="userGroup" name="group_id"
                                        class="user-select" required>
                                    <option value="">Select User Group</option>
                                    @foreach($groups as $group)
                                        <option value="{{ $group->id }}">
                                            {{ $group->name }}
                                        </option>
                                    @endforeach
                                </select>
                                <p data-error="group_id" class="user-error"></p>
                                <p class="mt-2 text-xs text-slate-500">
                                    Determines menu and operation permissions.
                                </p>
                            </div>

                            <div>
                                <label class="user-label" for="userEmployee">
                                    Linked Employee (Optional)
                                </label>
                                <select id="userEmployee" name="employee_id"
                                        class="user-select">
                                    <option value="">No Employee Link</option>
                                    @foreach($employees as $employee)
                                        <option value="{{ $employee['id'] }}">
                                            {{ $employee['name'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <p data-error="employee_id" class="user-error"></p>
                            </div>
                        </div>
                    </section>

                    {{-- 2. USER DETAILS --}}
                    <section>
                        <h3 class="user-section-title">2. User Information</h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label class="user-label" for="userUsername">
                                    Username <span class="text-red-600">*</span>
                                </label>
                                <input id="userUsername" name="username" type="text"
                                       maxlength="100" autocomplete="off"
                                       class="user-input" placeholder="example.user"
                                       required>
                                <p data-error="username" class="user-error"></p>
                            </div>

                            <div class="md:col-span-2">
                                <label class="user-label" for="userEmail">
                                    Email Address
                                </label>
                                <input id="userEmail" name="email" type="email"
                                       maxlength="150" autocomplete="off"
                                       class="user-input"
                                       placeholder="user@example.com">
                                <p data-error="email" class="user-error"></p>
                            </div>
                        </div>
                    </section>

                    {{-- 3. PASSWORD --}}
                    <section id="userPasswordSection">
                        <h3 class="user-section-title">3. Login Password</h3>

                        <p class="mb-4 text-xs text-slate-500">
                            Set a password of at least 12 characters.
                            Existing passwords remain unchanged when editing.
                        </p>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label class="user-label" for="userPassword">
                                    Password <span class="text-red-600">*</span>
                                </label>
                                <input id="userPassword" name="password"
                                       type="password" minlength="12" maxlength="128"
                                       autocomplete="new-password"
                                       class="user-input"
                                       placeholder="Enter password">
                                <p data-error="password" class="user-error"></p>
                            </div>

                            <div>
                                <label class="user-label"
                                       for="userPasswordConfirmation">
                                    Confirm Password <span class="text-red-600">*</span>
                                </label>
                                <input id="userPasswordConfirmation"
                                       name="password_confirmation" type="password"
                                       minlength="12" maxlength="128"
                                       autocomplete="new-password"
                                       class="user-input"
                                       placeholder="Confirm password">
                            </div>
                        </div>
                    </section>

                    {{-- 4. DASHBOARDS --}}
                    <section>
                        <h3 class="user-section-title">4. Dashboard Assignment</h3>

                        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 sm:p-5">

                            <div class="mb-4 flex items-center gap-3">
                                <div class="rounded-lg bg-[#E7F3ED] p-3">
                                    <i data-lucide="layout-dashboard"
                                       class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                                </div>
                                <div>
                                    <h4 class="text-sm font-bold text-[color:var(--theme-primary-ink)]">
                                        Assign User Dashboards
                                    </h4>
                                    <p class="text-xs text-slate-500">
                                        Select one or more dashboards and one default.
                                    </p>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                                <div>
                                    <label class="user-label" for="userDashboards">
                                        Available Dashboards
                                        <span class="text-red-600">*</span>
                                    </label>
                                    <select id="userDashboards"
                                            name="dashboard_ids[]"
                                            class="user-select"
                                            multiple required>
                                        @foreach($dashboards as $dashboard)
                                            <option value="{{ $dashboard['id'] }}">
                                                {{ $dashboard['name'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <p data-error="dashboard_ids"
                                       class="user-error"></p>
                                    <p class="mt-2 text-xs text-slate-500">
                                        Search and select multiple dashboards.
                                    </p>
                                </div>

                                <div>
                                    <label class="user-label"
                                           for="userDefaultDashboard">
                                        Default Dashboard
                                        <span class="text-red-600">*</span>
                                    </label>
                                    <select id="userDefaultDashboard"
                                            name="default_dashboard_id"
                                            class="user-select" required>
                                        <option value="">
                                            Select Default Dashboard
                                        </option>
                                    </select>
                                    <p data-error="default_dashboard_id"
                                       class="user-error"></p>
                                    <p class="mt-2 text-xs text-slate-500">
                                        Only an assigned dashboard can be the default.
                                    </p>
                                </div>
                            </div>

                            <div class="mt-4 flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white p-3">
                            <span class="text-xs font-semibold text-slate-600">
                                Selected Dashboards
                            </span>
                                <span id="selectedDashboardCount"
                                      class="rounded-full bg-[var(--theme-primary)] px-3 py-1 text-xs font-semibold text-white">
                                0 selected
                            </span>
                            </div>

                            <div id="selectedDashboardPreview"
                                 class="mt-3 hidden flex-wrap gap-2"></div>
                        </div>
                    </section>

                    {{-- 5. ACCOUNT STATUS --}}
                    <section>
                        <h3 class="user-section-title">5. Account Access</h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                            <div>
                                <label class="user-label" for="userStatus">
                                    Account Status
                                    <span class="text-red-600">*</span>
                                </label>
                                <select id="userStatus" name="is_active"
                                        class="user-select" required>
                                    <option value="1" selected>Active</option>
                                    <option value="0">Inactive</option>
                                </select>
                                <p data-error="is_active" class="user-error"></p>
                            </div>

                            <div>
                                <label class="user-label" for="userMustChange">
                                    Require Password Change
                                    <span class="text-red-600">*</span>
                                </label>
                                <select id="userMustChange"
                                        name="must_change_password"
                                        class="user-select" required>
                                    <option value="1" selected>
                                        Yes — At Next Login
                                    </option>
                                    <option value="0">No</option>
                                </select>
                                <p data-error="must_change_password"
                                   class="user-error"></p>
                            </div>
                        </div>

                        <p class="mt-3 text-xs text-slate-500">
                            An active user requires an active group and,
                            if linked, an active employee.
                        </p>
                    </section>
                </div>

                <div class="flex shrink-0 justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                    <button id="cancelUserModal" type="button"
                            class="rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100">
                        Cancel
                    </button>
                    <button id="saveUserButton" type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[var(--theme-secondary)] disabled:opacity-60">
                        Save User
                    </button>
                </div>
            </form>
        </div>
    </div>


    {{-- =============================================================
         VIEW USER MODAL
    ============================================================= --}}
    <div id="userViewModal"
         class="fixed inset-0 z-[110] hidden items-center justify-center bg-slate-950/60 p-3 sm:p-5"
         role="dialog" aria-modal="true"
         aria-labelledby="userViewTitle" aria-hidden="true">

        <div class="flex max-h-[92vh] w-full max-w-xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white">
                <h2 id="userViewTitle" class="text-lg font-semibold">
                    User Profile
                </h2>
                <button id="closeUserView" type="button"
                        aria-label="Close user profile"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-5">
                <div class="rounded-xl bg-slate-50 p-4">
                    <h3 id="viewUserName"
                        class="text-xl font-bold text-[color:var(--theme-primary-ink)]"></h3>
                    <p id="viewUserUsername"
                       class="mt-1 text-sm text-slate-500"></p>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach([
                        'User Group' => 'viewUserGroup',
                        'Linked Employee' => 'viewUserEmployee',
                        'Email' => 'viewUserEmail',
                        'Assigned Dashboards' => 'viewUserDashboards',
                        'Default Dashboard' => 'viewUserDefaultDashboard',
                        'Account Status' => 'viewUserStatus',
                        'Password Change Required' => 'viewUserMustChange',
                        'Last Login' => 'viewUserLastLogin',
                    ] as $label => $id)
                        <div class="user-detail">
                            <label>{{ $label }}</label>
                            <span id="{{ $id }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex shrink-0 justify-end border-t border-slate-100 bg-slate-50 p-4">
                <button id="closeUserViewFooter" type="button"
                        class="rounded-lg bg-[var(--theme-primary)] px-5 py-2.5 text-sm font-semibold text-white">
                    Close
                </button>
            </div>
        </div>
    </div>


    {{-- =============================================================
         ADMIN PASSWORD RESET MODAL
    ============================================================= --}}
    <div id="userPasswordModal"
         class="fixed inset-0 z-[120] hidden items-center justify-center bg-slate-950/60 p-3 sm:p-5"
         role="dialog" aria-modal="true"
         aria-labelledby="userResetTitle" aria-hidden="true">

        <div class="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="userResetTitle" class="text-lg font-semibold">
                        Reset User Password
                    </h2>
                    <p id="userResetAccount"
                       class="mt-1 text-xs text-slate-200"></p>
                </div>
                <button id="closeUserPassword" type="button"
                        aria-label="Close password reset"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="userResetForm" class="space-y-4 p-5" novalidate>
                @csrf
                <input id="resetUserId" type="hidden">

                <div>
                    <label for="resetPassword" class="user-label">
                        New Password *
                    </label>
                    <input id="resetPassword" name="password"
                           type="password" minlength="12" maxlength="128"
                           autocomplete="new-password"
                           class="user-input" required>
                    <p data-reset-error="password" class="user-error"></p>
                </div>

                <div>
                    <label for="resetPasswordConfirmation"
                           class="user-label">
                        Confirm New Password *
                    </label>
                    <input id="resetPasswordConfirmation"
                           name="password_confirmation"
                           type="password" minlength="12" maxlength="128"
                           autocomplete="new-password"
                           class="user-input" required>
                </div>

                <p class="text-xs text-slate-500">
                    Password must contain at least 12 characters.
                    The user will be required to change it at the next login.
                </p>

                <div class="flex justify-end gap-3">
                    <button id="cancelUserPassword" type="button"
                            class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm">
                        Cancel
                    </button>
                    <button id="confirmUserPassword" type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                        Reset Password
                    </button>
                </div>
            </form>
        </div>
    </div>


    {{-- =============================================================
         CSS
    ============================================================= --}}
    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">

    <style>
        .user-section-title {
            margin-bottom: 16px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--theme-border);
            color:var(--theme-primary-ink);
            font-size: 14px;
            font-weight: 700;
        }

        .user-label {
            display: block;
            margin-bottom: 6px;
            color:var(--theme-primary-ink);
            font-size: 13px;
            font-weight: 600;
        }

        .user-input,
        .user-select {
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

        .user-input:focus,
        .user-select:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        .user-error {
            margin-top: 5px;
            color:var(--theme-accent-ink);
            font-size: 12px;
            white-space: pre-wrap;
        }

        .user-detail {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid var(--theme-border);
            border-radius: 10px;
        }

        .user-detail label {
            color:var(--theme-primary-ink);
            font-size: 11px;
            font-weight: 700;
        }

        .user-detail span {
            color:var(--theme-primary-ink);
            font-size: 13px;
            font-weight: 500;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        #usersTable {
            width: 100% !important;
        }

        #usersTable thead th {
            padding: 13px 12px;
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        #usersTable tbody td {
            padding: 12px;
            color:var(--theme-primary-ink);
            font-size: 13px;
            vertical-align: middle;
            white-space: nowrap;
        }

        #usersTable_wrapper,
        #usersTable_wrapper .dataTables_scroll {
            width: 100%;
            max-width: 100%;
            min-width: 0;
        }

        #usersTable_wrapper .dataTables_filter,
        #usersTable_wrapper .dataTables_length {
            margin-bottom: 16px;
        }

        #usersTable_wrapper .dataTables_filter input,
        #usersTable_wrapper .dataTables_length select {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 8px 10px;
            background: white;
            font-size: 13px;
        }

        #usersTable_wrapper .dataTables_info,
        #usersTable_wrapper .dataTables_paginate {
            padding-top: 15px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #usersTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            border-color: var(--theme-primary) !important;
            color: #fff !important;
            border-radius: 8px;
        }

        #userModal .select2-container {
            width: 100% !important;
        }

        #userModal .select2-selection--single {
            height: 43px;
            border: 1px solid var(--theme-border);
            border-radius: 9px;
        }

        #userModal .select2-selection__rendered {
            line-height: 41px !important;
            font-size: 13px;
        }

        #userModal .select2-selection__arrow {
            height: 41px !important;
        }

        #userModal .select2-selection--multiple {
            min-height: 45px;
            border: 1px solid var(--theme-border);
            border-radius: 9px;
            padding: 4px;
        }

        #userModal .select2-selection--multiple
        .select2-selection__choice {
            background: color-mix(in srgb, var(--theme-secondary) 10%, white);
            border-color: #b7d9cb;
            color:var(--theme-secondary-ink);
            font-size: 12px;
        }

        #selectedDashboardPreview:not(.hidden) {
            display: flex;
        }

        @media (max-width: 767px) {
            #usersTable_wrapper .dataTables_filter,
            #usersTable_wrapper .dataTables_length {
                float: none;
                width: 100%;
                text-align: left;
            }

            #usersTable_wrapper .dataTables_filter input {
                display: block;
                width: 100%;
                margin: 8px 0 0;
            }

            #usersTable_wrapper .dataTables_info,
            #usersTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    </style>


    {{-- =============================================================
         JAVASCRIPT
    ============================================================= --}}
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const lookupError = @json($lookupError);

            const indexUrl = @json(route('users.index'));
            const storeUrl = @json(route('users.store'));
            const updateTemplate =
                @json(route('users.update', ['user' => '__ID__']));
            const statusTemplate =
                @json(route('users.status', ['user' => '__ID__']));
            const passwordTemplate =
                @json(route('users.password', ['user' => '__ID__']));

            const dashboardOptions = @json($dashboards->values());

            const form = document.getElementById('userForm');
            const resetForm = document.getElementById('userResetForm');

            const modal = document.getElementById('userModal');
            const viewModal = document.getElementById('userViewModal');
            const passwordModal = document.getElementById('userPasswordModal');

            const saveButton = document.getElementById('saveUserButton');
            const resetButton = document.getElementById('confirmUserPassword');

            const dashboardSelect = $('#userDashboards');
            const defaultSelect = $('#userDefaultDashboard');
            const feedback = document.getElementById('userFeedback');

            const csrfToken =
                form.querySelector('input[name="_token"]').value;

            const previousFocus = new WeakMap();

            let saving = false;
            let resetting = false;

            /*
            |--------------------------------------------------------------------------
            | UTILITIES
            |--------------------------------------------------------------------------
            */

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function urlFor(template, id) {
                return template.replace('__ID__', encodeURIComponent(id));
            }

            function asBoolean(value) {
                return value === true ||
                    value === 1 ||
                    value === '1' ||
                    value === 'true';
            }

            function booleanSelectValue(value) {
                return asBoolean(value) ? '1' : '0';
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
                    ? 'rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800'
                    : 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800';
            }

            function safeError(xhr, fallback) {
                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please refresh and sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                if (xhr.status === 422) {
                    return 'Please correct the highlighted fields.';
                }

                if (xhr.status === 409) {
                    const messages = [
                        'You cannot deactivate your own account or change your own group or employee assignment here.',
                        'You cannot deactivate your own account.',
                        'The last active Super Administrator account must be preserved.',
                        'Assign at least one dashboard before activating this user.',
                        'A user with this username, email or employee already exists.',
                        'The selected user information conflicts with related hospital records.',
                    ];

                    if (messages.includes(xhr.responseJSON?.message)) {
                        return xhr.responseJSON.message;
                    }
                }

                return fallback;
            }

            function clearErrors(scope = form) {
                scope.querySelectorAll('[data-error], [data-reset-error]')
                    .forEach(element => {
                        element.textContent = '';
                    });
            }

            function showErrors(errors, reset = false) {
                const scope = reset ? resetForm : form;
                const attribute = reset
                    ? 'data-reset-error'
                    : 'data-error';

                Object.entries(errors || {}).forEach(([field, messages]) => {
                    let target = scope.querySelector(
                        `[${attribute}="${field}"]`
                    );

                    if (!target && !reset &&
                        field.startsWith('dashboard_ids.')) {
                        target = scope.querySelector(
                            '[data-error="dashboard_ids"]'
                        );
                    }

                    if (target && Array.isArray(messages)) {
                        target.textContent = String(messages[0] || '');
                    }
                });

                const firstError = scope.querySelector(
                    '.user-error:not(:empty)'
                );

                if (firstError) {
                    firstError.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                }
            }

            function setDialogOpen(element, open) {
                if (open) {
                    previousFocus.set(element, document.activeElement);
                    element.classList.remove('hidden');
                    element.classList.add('flex');
                    element.setAttribute('aria-hidden', 'false');
                    document.body.style.overflow = 'hidden';
                } else {
                    element.classList.add('hidden');
                    element.classList.remove('flex');
                    element.setAttribute('aria-hidden', 'true');
                    document.body.style.overflow = '';

                    const focus = previousFocus.get(element);
                    if (focus && focus.isConnected) focus.focus();
                }
            }

            /*
            |--------------------------------------------------------------------------
            | SELECT2
            |--------------------------------------------------------------------------
            */

            $('#userGroup').select2({
                dropdownParent: $('#userModal'),
                width: '100%',
                placeholder: 'Select User Group',
            });

            $('#userEmployee').select2({
                dropdownParent: $('#userModal'),
                width: '100%',
                placeholder: 'No Employee Link',
                allowClear: true,
            });

            $('#userStatus, #userMustChange').select2({
                dropdownParent: $('#userModal'),
                width: '100%',
                minimumResultsForSearch: Infinity,
            });

            dashboardSelect.select2({
                dropdownParent: $('#userModal'),
                width: '100%',
                placeholder: 'Select one or multiple dashboards',
                closeOnSelect: false,
            });

            defaultSelect.select2({
                dropdownParent: $('#userModal'),
                width: '100%',
                placeholder: 'Select Default Dashboard',
            });

            /*
            |--------------------------------------------------------------------------
            | DASHBOARD SELECTION
            |--------------------------------------------------------------------------
            */

            function selectedDashboardIds() {
                return (dashboardSelect.val() || [])
                    .map(id => String(id));
            }

            function findDashboard(id) {
                return dashboardOptions.find(
                    item => String(item.id) === String(id)
                );
            }

            function updateDashboardSelection(preferredDefault = null) {
                const ids = selectedDashboardIds();

                const oldDefault = preferredDefault !== null
                    ? String(preferredDefault)
                    : String(defaultSelect.val() || '');

                defaultSelect.empty();
                defaultSelect.append(
                    new Option('Select Default Dashboard', '', false, false)
                );

                ids.forEach(id => {
                    const dashboard = findDashboard(id);
                    if (!dashboard) return;

                    defaultSelect.append(
                        new Option(
                            dashboard.name,
                            String(dashboard.id),
                            false,
                            false
                        )
                    );
                });

                let newDefault = '';

                if (ids.includes(oldDefault)) {
                    newDefault = oldDefault;
                } else if (ids.length === 1) {
                    newDefault = ids[0];
                }

                defaultSelect.val(newDefault).trigger('change');

                document.getElementById('selectedDashboardCount')
                    .textContent = ids.length + ' selected';

                const preview =
                    document.getElementById('selectedDashboardPreview');

                preview.replaceChildren();

                ids.forEach(id => {
                    const dashboard = findDashboard(id);
                    if (!dashboard) return;

                    const badge = document.createElement('span');

                    badge.className =
                        'rounded-full border border-emerald-200 bg-white ' +
                        'px-3 py-1 text-xs font-medium text-[color:var(--theme-secondary-ink)]';

                    badge.textContent = dashboard.name;
                    preview.appendChild(badge);
                });

                preview.classList.toggle('hidden', ids.length === 0);
            }

            dashboardSelect.on('change', function () {
                updateDashboardSelection();
            });

            /*
            |--------------------------------------------------------------------------
            | SET SELECT VALUE SAFELY
            |--------------------------------------------------------------------------
            */

            function setSelectValue(selector, value) {
                const select = $(selector);
                select.val(String(value ?? '')).trigger('change');
            }

            function setExistingRelation(selector, id, label) {
                const select = $(selector);

                if (id === null || id === undefined || id === '') {
                    select.val('').trigger('change');
                    return;
                }

                const value = String(id);

                if (
                    select.find('option').filter(function () {
                        return this.value === value;
                    }).length === 0
                ) {
                    select.append(new Option(
                        String(label || 'Previously assigned'),
                        value,
                        false,
                        false
                    ));
                }

                select.val(value).trigger('change');
            }

            /*
            |--------------------------------------------------------------------------
            | CLEAR FORM
            |--------------------------------------------------------------------------
            */

            function clearUserForm() {
                form.reset();
                clearErrors();

                document.getElementById('userId').value = '';

                setSelectValue('#userGroup', '');
                setSelectValue('#userEmployee', '');

                // Defaults for a NEW account.
                setSelectValue('#userStatus', '1');
                setSelectValue('#userMustChange', '1');

                dashboardSelect.val([]).trigger('change');

                document.getElementById('userPassword').value = '';
                document.getElementById('userPasswordConfirmation').value = '';
            }

            /*
            |--------------------------------------------------------------------------
            | ADD USER
            |--------------------------------------------------------------------------
            */

            function openAdd() {
                if (!canCreate || lookupError) return;

                if (dashboardOptions.length === 0) {
                    showMessage(
                        'No dashboards are available. Configure a dashboard first.',
                        false
                    );
                    return;
                }

                clearUserForm();

                document.getElementById('userModalTitle').textContent =
                    'Add User';

                document.getElementById('userPasswordSection')
                    .classList.remove('hidden');

                saveButton.textContent = 'Save User';

                setDialogOpen(modal, true);
                document.getElementById('userUsername').focus();
            }

            /*
            |--------------------------------------------------------------------------
            | EDIT USER
            |--------------------------------------------------------------------------
            | FIXED:
            | is_active and must_change_password are Booleans in JSON.
            | HTML select values are "1" and "0".
            |--------------------------------------------------------------------------
            */

            function openEdit(row) {
                if (!canEdit || lookupError || !row) return;

                clearUserForm();

                document.getElementById('userId').value = row.id;

                // User information.
                document.getElementById('userUsername').value =
                    row.username ?? '';

                document.getElementById('userEmail').value =
                    row.email ?? '';

                // Group and optional Employee.
                setExistingRelation(
                    '#userGroup',
                    row.group_id,
                    row.group_name
                );

                setExistingRelation(
                    '#userEmployee',
                    row.employee_id,
                    row.employee_name
                        ? (row.employee_no || '') + ' — ' + row.employee_name
                        : 'No Employee Link'
                );

                /*
                 * Correctly populate BOTH required status fields.
                 * true  => "1"
                 * false => "0"
                 */
                setSelectValue(
                    '#userStatus',
                    booleanSelectValue(row.is_active)
                );

                setSelectValue(
                    '#userMustChange',
                    booleanSelectValue(row.must_change_password)
                );

                // Restore dashboard assignments.
                const assignedIds = (row.dashboard_ids || [])
                    .map(id => String(id));

                dashboardSelect.val(assignedIds).trigger('change');

                // Restore the selected default dashboard.
                updateDashboardSelection(
                    row.default_dashboard_id ?? null
                );

                // Password remains unchanged on profile update.
                document.getElementById('userPasswordSection')
                    .classList.add('hidden');

                document.getElementById('userModalTitle').textContent =
                    'Edit User';

                saveButton.textContent = 'Update User';

                setDialogOpen(modal, true);
                document.getElementById('userUsername').focus();
            }

            /*
            |--------------------------------------------------------------------------
            | VIEW USER
            |--------------------------------------------------------------------------
            */

            function detail(id, value) {
                document.getElementById(id).textContent =
                    value === null ||
                    value === undefined ||
                    value === ''
                        ? '—'
                        : String(value);
            }

            function openView(row) {
                if (!row) return;

                detail('viewUserName', row.employee_name || row.username);
                detail('viewUserUsername', '@' + (row.username || ''));
                detail('viewUserGroup', row.group_name);

                detail(
                    'viewUserEmployee',
                    row.employee_name
                        ? (row.employee_no || '') + ' — ' + row.employee_name
                        : '—'
                );

                detail('viewUserEmail', row.email);
                detail(
                    'viewUserDashboards',
                    row.dashboard_names || 'None assigned'
                );
                detail(
                    'viewUserDefaultDashboard',
                    row.default_dashboard_name || 'Not assigned'
                );
                detail(
                    'viewUserStatus',
                    asBoolean(row.is_active) ? 'Active' : 'Inactive'
                );
                detail(
                    'viewUserMustChange',
                    asBoolean(row.must_change_password) ? 'Yes' : 'No'
                );
                detail('viewUserLastLogin', row.last_login_at);

                setDialogOpen(viewModal, true);
                document.getElementById('closeUserView').focus();
            }

            /*
            |--------------------------------------------------------------------------
            | RESET PASSWORD MODAL
            |--------------------------------------------------------------------------
            */

            function openPasswordReset(row) {
                if (!canEdit || !row) return;

                resetForm.reset();
                clearErrors(resetForm);

                document.getElementById('resetUserId').value = row.id;

                document.getElementById('userResetAccount').textContent =
                    (row.employee_name || row.username) + ' (' + row.username + ')';

                setDialogOpen(passwordModal, true);
                document.getElementById('resetPassword').focus();
            }

            /*
            |--------------------------------------------------------------------------
            | DATATABLES
            |--------------------------------------------------------------------------
            */

            const table = $('#usersTable').DataTable({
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
                            safeError(xhr, 'Unable to load users.'),
                            false
                        );
                        $('#usersTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '50px',
                    },
                    {
                        data: 'username',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'email',
                        render: value => escapeHtml(value || '—'),
                    },
                    {
                        data: 'group_name',
                        render: function (value, type, row) {
                            if (type !== 'display') return value || '';

                            return `
                        <div class="whitespace-nowrap">
                            <span class="font-semibold">
                                ${escapeHtml(value || '—')}
                            </span>
                            ${row.is_super_admin
                                ? '<span class="ml-1 rounded-full bg-amber-50 px-2 py-1 text-[10px] text-amber-700">Admin</span>'
                                : ''}
                        </div>
                    `;
                        },
                    },
                    {
                        data: 'employee_name',
                        orderable: false,
                        render: function (value, type, row) {
                            if (type !== 'display') return value || '';

                            return value
                                ? `
                            <div>
                                <div>${escapeHtml(value)}</div>
                                <div class="text-xs text-slate-500">
                                    ${escapeHtml(row.employee_no || '')}
                                </div>
                            </div>
                        `
                                : '—';
                        },
                    },
                    {
                        data: 'dashboard_count',
                        orderable: false,
                        searchable: false,
                        render: function (value, type, row) {
                            if (type !== 'display') return value || 0;

                            const count = Number(value || 0);

                            if (count === 0) {
                                return '<span class="text-xs text-amber-700">Not Assigned</span>';
                            }

                            return `
                        <div class="min-w-[160px]">
                            <span class="inline-flex rounded-full bg-[color-mix(in_srgb,_var(--theme-secondary)_10%,_white)] px-3 py-1 text-xs font-semibold text-[color:var(--theme-secondary-ink)]">
                                ${count} Dashboard${count === 1 ? '' : 's'}
                            </span>
                            <div class="mt-1 text-xs text-slate-500">
                                Default: ${escapeHtml(row.default_dashboard_name || 'None')}
                            </div>
                        </div>
                    `;
                        },
                    },
                    {
                        data: 'is_active',
                        render: function (value, type, row) {
                            if (type !== 'display') return value;

                            if (!asBoolean(value)) {
                                return '<span class="rounded-full bg-red-50 px-3 py-1 text-xs font-semibold text-red-700">Inactive</span>';
                            }

                            if (!row.group_is_active) {
                                return '<span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800">Group Inactive</span>';
                            }

                            return '<span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Active</span>';
                        },
                    },
                    {
                        data: 'last_login_at',
                        render: value => escapeHtml(value || 'Never'),
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        width: '330px',
                        render: function (data, type, row) {
                            if (type !== 'display') return '';

                            const view = `
                        <button type="button" data-action="view"
                                class="rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-700">
                            View
                        </button>
                    `;

                            if (!canEdit || lookupError) return view;

                            const edit = `
                        <button type="button" data-action="edit"
                                class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-[color:var(--theme-primary-ink)]">
                            Edit
                        </button>
                    `;

                            const password = `
                        <button type="button" data-action="password"
                                class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                            Reset Password
                        </button>
                    `;

                            const status = row.is_self
                                ? ''
                                : `
                            <button type="button" data-action="status"
                                    class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700">
                                ${asBoolean(row.is_active) ? 'Deactivate' : 'Activate'}
                            </button>
                        `;

                            return `
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            ${view}${edit}${password}${status}
                        </div>
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No users found.',
                    zeroRecords: 'No matching users found.',
                    processing: 'Loading users...',
                },
            });

            /*
            |--------------------------------------------------------------------------
            | RESPONSIVE TABLE
            |--------------------------------------------------------------------------
            */

            let adjusting = false;

            function adjustTable() {
                if (adjusting) return;

                adjusting = true;

                requestAnimationFrame(() => {
                    adjusting = false;
                    table.columns.adjust();
                });
            }

            window.addEventListener('resize', adjustTable);

            const tableWrapper =
                document.querySelector('#usersTable_wrapper');

            if (tableWrapper && window.ResizeObserver) {
                new ResizeObserver(adjustTable)
                    .observe(tableWrapper.parentElement);
            }

            /*
            |--------------------------------------------------------------------------
            | MODAL BUTTONS
            |--------------------------------------------------------------------------
            */

            document.getElementById('addUserButton')
                ?.addEventListener('click', openAdd);

            document.getElementById('closeUserModal')
                .addEventListener('click', () => {
                    if (!saving) setDialogOpen(modal, false);
                });

            document.getElementById('cancelUserModal')
                .addEventListener('click', () => {
                    if (!saving) setDialogOpen(modal, false);
                });

            document.getElementById('closeUserView')
                .addEventListener('click', () => {
                    setDialogOpen(viewModal, false);
                });

            document.getElementById('closeUserViewFooter')
                .addEventListener('click', () => {
                    setDialogOpen(viewModal, false);
                });

            document.getElementById('closeUserPassword')
                .addEventListener('click', () => {
                    if (!resetting) setDialogOpen(passwordModal, false);
                });

            document.getElementById('cancelUserPassword')
                .addEventListener('click', () => {
                    if (!resetting) setDialogOpen(passwordModal, false);
                });

            [modal, viewModal, passwordModal].forEach(dialog => {
                dialog.addEventListener('click', event => {
                    if (event.target !== dialog) return;
                    if (dialog === modal && saving) return;
                    if (dialog === passwordModal && resetting) return;

                    setDialogOpen(dialog, false);
                });
            });

            document.addEventListener('keydown', event => {
                if (event.key !== 'Escape') return;

                if (!passwordModal.classList.contains('hidden') && !resetting) {
                    setDialogOpen(passwordModal, false);
                } else if (!viewModal.classList.contains('hidden')) {
                    setDialogOpen(viewModal, false);
                } else if (!modal.classList.contains('hidden') && !saving) {
                    setDialogOpen(modal, false);
                }
            });

            /*
            |--------------------------------------------------------------------------
            | CREATE / UPDATE USER
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving) return;

                clearErrors();

                const id = document.getElementById('userId').value;
                const isEdit = id !== '';

                const dashboardIds = selectedDashboardIds();
                const defaultId = String(defaultSelect.val() || '');

                if (dashboardIds.length === 0) {
                    form.querySelector('[data-error="dashboard_ids"]')
                        .textContent = 'Select at least one dashboard.';
                    showMessage('Select at least one dashboard.', false);
                    return;
                }

                if (!defaultId || !dashboardIds.includes(defaultId)) {
                    form.querySelector('[data-error="default_dashboard_id"]')
                        .textContent =
                        'Select one of the assigned dashboards as default.';

                    showMessage(
                        'Please choose a valid default dashboard.',
                        false
                    );
                    return;
                }

                const data = new FormData(form);

                data.set(
                    'username',
                    String(data.get('username') || '')
                        .trim()
                        .toLowerCase()
                );

                // Always send account flags as "1" or "0".
                data.set(
                    'is_active',
                    String($('#userStatus').val() || '')
                );

                data.set(
                    'must_change_password',
                    String($('#userMustChange').val() || '')
                );

                data.delete('dashboard_ids[]');

                dashboardIds.forEach(dashboardId => {
                    data.append('dashboard_ids[]', dashboardId);
                });

                data.set('default_dashboard_id', defaultId);

                if (isEdit) {
                    data.delete('password');
                    data.delete('password_confirmation');
                    data.set('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: isEdit
                        ? urlFor(updateTemplate, id)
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
                        setDialogOpen(modal, false);
                        table.ajax.reload(null, false);

                        showMessage(
                            response.message ||
                            'User and dashboards saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            showErrors(xhr.responseJSON.errors);
                        }

                        showMessage(
                            safeError(xhr, 'Unable to save user information.'),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent =
                            isEdit ? 'Update User' : 'Save User';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | RESET PASSWORD
            |--------------------------------------------------------------------------
            */

            resetForm.addEventListener('submit', function (event) {
                event.preventDefault();

                if (resetting) return;

                clearErrors(resetForm);

                const id = document.getElementById('resetUserId').value;
                const data = new FormData(resetForm);

                data.set('_method', 'PATCH');

                resetting = true;
                resetButton.disabled = true;
                resetButton.textContent = 'Resetting...';

                $.ajax({
                    url: urlFor(passwordTemplate, id),
                    type: 'POST',
                    data: data,
                    processData: false,
                    contentType: false,

                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },

                    success: function (response) {
                        resetForm.reset();
                        setDialogOpen(passwordModal, false);
                        table.ajax.reload(null, false);

                        showMessage(
                            response.message ||
                            'Password reset successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            showErrors(xhr.responseJSON.errors, true);
                        }

                        showMessage(
                            safeError(xhr, 'Unable to reset the password.'),
                            false
                        );
                    },

                    complete: function () {
                        resetting = false;
                        resetButton.disabled = false;
                        resetButton.textContent = 'Reset Password';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | TABLE ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#usersTable tbody').on(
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

                    if (action === 'password') {
                        openPasswordReset(row);
                        return;
                    }

                    if (action !== 'status' || !canEdit || row.is_self) {
                        return;
                    }

                    if (!window.Swal) {
                        showMessage(
                            'Confirmation service is unavailable.',
                            false
                        );
                        return;
                    }

                    const newStatus = !asBoolean(row.is_active);

                    const confirmation = await Swal.fire({
                        title: newStatus
                            ? 'Activate User?'
                            : 'Deactivate User?',
                        text: newStatus
                            ? 'The user may access assigned dashboards when their group and employee are active.'
                            : 'The user will no longer be allowed to log in.',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: newStatus
                            ? 'Yes, Activate'
                            : 'Yes, Deactivate',
                        confirmButtonColor: newStatus
                            ? 'var(--theme-secondary)'
                            : 'var(--theme-accent)',
                    });

                    if (!confirmation.isConfirmed) return;

                    $.ajax({
                        url: urlFor(statusTemplate, row.id),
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
                                response.message ||
                                'User status updated successfully.'
                            );
                        },

                        error: function (xhr) {
                            showMessage(
                                safeError(xhr, 'Unable to change user status.'),
                                false
                            );
                        },
                    });
                }
            );
        });
    </script>

@endsection
