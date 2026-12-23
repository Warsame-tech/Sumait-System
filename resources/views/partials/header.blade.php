{{--
|--------------------------------------------------------------------------
| DR. SUMAIT HOSPITAL ERP - SHARED HEADER
|--------------------------------------------------------------------------
| Parent Layout : layouts.app
| Framework     : Laravel Blade + Tailwind CSS + Alpine.js
| Theme         : Navy var(--theme-primary) / Green var(--theme-secondary)
|
| Features:
| - Responsive sidebar toggle
| - Dynamic dashboards selector
| - Dashboard switching without confirmation
| - User profile dropdown
| - SweetAlert2 logout confirmation
|--------------------------------------------------------------------------
--}}

@php
    $currentUser = auth()->user();

    $userDashboards = $availableDashboards ?? collect();

    $selectedDashboard = $activeDashboard ?? null;

    $dashboardCount = $userDashboards->count();

    $canSwitchDashboard =
        $dashboardCount > 1 &&
        \Illuminate\Support\Facades\Route::has('dashboards.switch');
@endphp


<header
    class="erp-themed-header sticky top-0 z-30 flex h-16 items-center
           justify-between border-b border-slate-200
           bg-white px-4 shadow-sm md:px-6"
>

    {{-- ======================================================
         LEFT SECTION
    ======================================================= --}}

    <div class="flex min-w-0 items-center gap-3 md:gap-4">

        {{-- Sidebar Toggle --}}
        <button
            type="button"
            @click="toggleSidebar()"
            class="flex h-10 w-10 shrink-0 items-center
                   justify-center rounded-lg text-slate-600
                   transition hover:bg-slate-100
                   hover:text-[color:var(--theme-primary-ink)]
                   focus:outline-none focus:ring-2
                   focus:ring-[var(--theme-secondary)]"
            aria-label="Toggle sidebar"
            title="Toggle sidebar"
        >
            <i data-lucide="panel-left"
               class="h-5 w-5"></i>
        </button>


    </div>


    {{-- ======================================================
         RIGHT SECTION
    ======================================================= --}}

    <div class="flex shrink-0 items-center gap-2 md:gap-4">

        {{-- ==================================================
             DYNAMIC DASHBOARD SELECTOR
        =================================================== --}}

        @if($selectedDashboard)

            <div
                x-data="{ dashboardOpen: false }"
                @click.outside="dashboardOpen = false"
                @keydown.escape.window="dashboardOpen = false"
                class="relative"
            >

                @if($canSwitchDashboard)

                    {{-- Multiple Dashboards --}}
                    <button
                        type="button"
                        @click="dashboardOpen = !dashboardOpen"
                        :aria-expanded="dashboardOpen.toString()"
                        aria-haspopup="true"
                        aria-controls="erp-dashboard-selector"
                        title="Switch Dashboard"
                        class="flex h-10 max-w-52 items-center
                               gap-2 rounded-xl border
                               border-slate-200 bg-slate-50
                               px-3 text-sm transition
                               hover:border-[var(--theme-secondary)]
                               hover:bg-emerald-50
                               sm:max-w-64"
                    >

                        <i data-lucide="{{ $selectedDashboard->icon ?: 'layout-dashboards' }}"
                           class="h-4 w-4 shrink-0 text-[color:var(--theme-secondary-ink)]">
                        </i>

                        <span class="hidden min-w-0 truncate
                                     font-semibold text-[color:var(--theme-primary-ink)]
                                     sm:block">
                            {{ $selectedDashboard->name }}
                        </span>

                        <svg
                            class="h-4 w-4 shrink-0 text-slate-500
                                   transition-transform"
                            :class="dashboardOpen ? 'rotate-180' : ''"
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                            aria-hidden="true"
                        >
                            <path d="m6 9 6 6 6-6"/>
                        </svg>

                    </button>


                    {{-- Dashboard Dropdown --}}
                    <div
                        id="erp-dashboard-selector"
                        x-show="dashboardOpen"
                        x-transition.origin.top.right
                        x-cloak
                        class="absolute right-0 z-50 mt-2
                               w-72 max-w-[calc(100vw-2rem)]
                               overflow-hidden rounded-xl
                               border border-slate-200
                               bg-white shadow-xl sm:w-80"
                    >

                        {{-- Dropdown Heading --}}
                        <div class="border-b border-slate-100
                                    px-4 py-3">

                            <h3 class="text-sm font-bold text-[color:var(--theme-primary-ink)]">
                                Select Dashboard
                            </h3>

                            <p class="mt-1 text-xs text-slate-500">
                                Switch your hospital workspace
                            </p>

                        </div>


                        {{-- Assigned Dashboards --}}
                        <div class="max-h-80 overflow-y-auto p-2">

                            @foreach($userDashboards as $dashboard)

                                @php
                                    $isSelected =
                                        $selectedDashboard->id === $dashboard->id;

                                    $dashboardRouteExists =
                                        \Illuminate\Support\Facades\Route::has(
                                            $dashboard->route_name
                                        );
                                @endphp

                                @if($dashboardRouteExists)

                                    <form
                                        method="POST"
                                        action="{{ route('dashboards.switch') }}"
                                        class="w-full"
                                    >
                                        @csrf

                                        <input
                                            type="hidden"
                                            name="dashboard_id"
                                            value="{{ $dashboard->id }}"
                                        >

                                        <button
                                            type="submit"
                                            @click="dashboardOpen = false"
                                            @if($isSelected)
                                                disabled
                                            aria-current="true"
                                            @endif
                                            class="flex w-full items-center
                                                   gap-3 rounded-lg px-3 py-3
                                                   text-left transition
                                                   {{ $isSelected
                                                       ? 'bg-emerald-50'
                                                       : 'hover:bg-slate-50' }}"
                                        >

                                            {{-- Dashboard Icon --}}
                                            <div
                                                class="flex h-10 w-10
                                                       shrink-0 items-center
                                                       justify-center
                                                       rounded-lg
                                                       {{ $isSelected
                                                           ? 'bg-[var(--theme-secondary)] text-white'
                                                           : 'bg-slate-100 text-[color:var(--theme-primary-ink)]' }}"
                                            >
                                                <i
                                                    data-lucide="{{ $dashboard->icon ?: 'layout-dashboards' }}"
                                                    class="h-5 w-5"
                                                ></i>
                                            </div>

                                            {{-- Dashboard Details --}}
                                            <div class="min-w-0 flex-1">

                                                <p class="truncate text-sm
                                                          font-semibold
                                                          text-slate-800">
                                                    {{ $dashboard->name }}
                                                </p>

                                                <p class="mt-1 line-clamp-2
                                                          text-xs text-slate-500">

                                                    {{ $dashboard->description
                                                        ?: 'Hospital ERP workspace' }}

                                                </p>

                                            </div>

                                            {{-- Active Indicator --}}
                                            @if($isSelected)

                                                <i
                                                    data-lucide="check-circle-2"
                                                    class="h-5 w-5
                                                           shrink-0
                                                           text-[color:var(--theme-secondary-ink)]"
                                                ></i>

                                            @else

                                                <i
                                                    data-lucide="arrow-right"
                                                    class="h-4 w-4
                                                           shrink-0
                                                           text-slate-400"
                                                ></i>

                                            @endif

                                        </button>

                                    </form>

                                @endif

                            @endforeach

                        </div>

                        {{-- Footer --}}
                        <div class="border-t border-slate-100
                                    bg-slate-50 px-4 py-3">

                            <p class="flex items-center gap-2
                                      text-xs text-slate-500">

                                <i data-lucide="shield-check"
                                   class="h-4 w-4 text-[color:var(--theme-secondary-ink)]"></i>

                                Only assigned dashboards are available.

                            </p>

                        </div>

                    </div>

                @else

                    {{-- Single Dashboard: No Selector --}}
                    <div
                        class="flex h-10 max-w-52 items-center
                               gap-2 rounded-xl border
                               border-slate-200 bg-slate-50
                               px-3 sm:max-w-64"
                        title="{{ $selectedDashboard->name }}"
                    >

                        <i
                            data-lucide="{{ $selectedDashboard->icon ?: 'layout-dashboards' }}"
                            class="h-4 w-4 shrink-0 text-[color:var(--theme-secondary-ink)]"
                        ></i>

                        <span class="hidden truncate text-sm
                                     font-semibold text-[color:var(--theme-primary-ink)]
                                     sm:block">
                            {{ $selectedDashboard->name }}
                        </span>

                    </div>

                @endif

            </div>

        @else

            {{-- No Dashboard Assigned --}}
            <div
                class="hidden items-center gap-2 rounded-lg
                       bg-amber-50 px-3 py-2
                       text-xs text-amber-800 sm:flex"
                title="Contact the system administrator"
            >
                <i data-lucide="alert-circle"
                   class="h-4 w-4"></i>

                No Dashboard Assigned
            </div>

        @endif


        {{-- ==================================================
             CURRENT DATE
        =================================================== --}}

        <div class="flex items-center gap-2
                    text-xs text-slate-500 md:text-sm">

            <i data-lucide="calendar-days"
               class="h-4 w-4"></i>

            <time data-hospital-clock data-server-time="{{ now()->getTimestampMs() }}" datetime="{{ now()->toIso8601String() }}" title="Africa/Mogadishu · East Africa Time (UTC+3)" class="whitespace-nowrap tabular-nums">
                {{ now(config('app.timezone'))->format('d M Y · H:i:s') }} EAT
            </time>

        </div>


        {{-- Divider --}}
        <div class="hidden h-8 w-px bg-slate-200 md:block"></div>


        {{-- ==================================================
             USER PROFILE DROPDOWN
        =================================================== --}}

        <div
            x-data="{ profileOpen: false }"
            @click.outside="profileOpen = false"
            @keydown.escape.window="profileOpen = false"
            class="relative"
        >

            {{-- Profile Toggle --}}
            <button
                type="button"
                @click="profileOpen = !profileOpen"
                :aria-expanded="profileOpen.toString()"
                aria-haspopup="true"
                aria-controls="erp-profile-menu"
                class="flex items-center gap-3
                       rounded-xl px-2 py-1.5
                       transition hover:bg-slate-100"
            >

                {{-- Avatar --}}
                <div class="flex h-10 w-10 shrink-0
                            items-center justify-center
                            rounded-full bg-[var(--theme-primary)] text-white">

                    <i data-lucide="user-round"
                       class="h-5 w-5"></i>

                </div>

                {{-- User Details --}}
                <div class="hidden max-w-44 text-left lg:block">

                    <p class="truncate text-sm font-semibold
                              text-slate-800">
                        {{ $currentUser?->name ?? 'User' }}
                    </p>

                    <p class="truncate text-xs text-slate-500">
                        {{ $currentUser?->group?->name ?? 'No Group' }}
                    </p>

                </div>

                {{-- Dropdown Arrow --}}
                <svg
                    class="hidden h-4 w-4 text-slate-400
                           transition-transform lg:block"
                    :class="profileOpen ? 'rotate-180' : ''"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="2"
                    aria-hidden="true"
                >
                    <path d="m6 9 6 6 6-6"/>
                </svg>

            </button>


            {{-- ==================================================
                 PROFILE DROPDOWN CONTENT
            =================================================== --}}

            <div
                id="erp-profile-menu"
                x-show="profileOpen"
                x-transition.origin.top.right
                x-cloak
                class="absolute right-0 z-50 mt-2 w-64
                       overflow-hidden rounded-xl
                       border border-slate-200 bg-white
                       shadow-xl shadow-slate-200/50"
            >

                {{-- Account Information --}}
                <div class="border-b border-slate-100 px-4 py-4">

                    <p class="truncate text-sm font-semibold
                              text-slate-800">
                        {{ $currentUser?->name ?? 'User' }}
                    </p>

                    <p class="mt-1 truncate text-xs text-slate-500">
                        {{ $currentUser?->username ?? '' }}
                    </p>

                    <div class="mt-2">

                        <span
                            class="inline-flex items-center
                                   rounded-full bg-emerald-50
                                   px-2.5 py-1 text-xs
                                   font-medium text-[color:var(--theme-secondary-ink)]"
                        >

                            <i data-lucide="shield-check"
                               class="mr-1.5 h-3.5 w-3.5"></i>

                            {{ $currentUser?->group?->name ?? 'No Group' }}

                        </span>

                    </div>

                </div>


                {{-- My Profile --}}
                @if(\Illuminate\Support\Facades\Route::has('profile.edit'))

                    <a
                        href="{{ route('profile.edit') }}"
                        @click="profileOpen = false"
                        class="flex items-center gap-3 px-4 py-3
                               text-sm text-slate-700
                               transition hover:bg-slate-50"
                    >
                        <i data-lucide="user-cog"
                           class="h-4 w-4"></i>

                        My Profile
                    </a>

                @endif


                {{-- Change Password --}}
                @if(\Illuminate\Support\Facades\Route::has('password.change'))

                    <a
                        href="{{ route('password.change') }}"
                        @click="profileOpen = false"
                        class="flex items-center gap-3 px-4 py-3
                               text-sm text-slate-700
                               transition hover:bg-slate-50"
                    >
                        <i data-lucide="key-round"
                           class="h-4 w-4"></i>

                        Change Password
                    </a>

                @endif


                {{-- ==================================================
                     LOGOUT - SWEETALERT2 CONFIRMATION
                =================================================== --}}

                @if(\Illuminate\Support\Facades\Route::has('logout'))

                    <div class="border-t border-slate-100 p-2">

                        <form
                            id="erpLogoutForm"
                            method="POST"
                            action="{{ route('logout') }}"
                        >
                            @csrf

                            <button
                                type="button"
                                id="erpLogoutButton"
                                class="flex w-full items-center
                                       gap-3 rounded-lg px-3 py-2.5
                                       text-left text-sm font-medium
                                       text-red-600 transition
                                       hover:bg-red-50"
                            >
                                <i data-lucide="log-out"
                                   class="h-4 w-4"></i>

                                Sign Out
                            </button>

                        </form>

                    </div>

                @endif

            </div>

        </div>

    </div>

</header>


{{-- ==========================================================
     LOGOUT CONFIRMATION SCRIPT
=========================================================== --}}

@once
    <script>
        (function () {
            'use strict';

            function initializeLogoutConfirmation() {

                const logoutButton =
                    document.getElementById('erpLogoutButton');

                const logoutForm =
                    document.getElementById('erpLogoutForm');

                if (!logoutButton || !logoutForm) {
                    return;
                }

                if (logoutButton.dataset.initialized === 'true') {
                    return;
                }

                logoutButton.dataset.initialized = 'true';

                logoutButton.addEventListener('click', async function () {

                    // Never bypass the confirmation.
                    if (typeof window.Swal === 'undefined') {
                        return;
                    }

                    try {

                        const result = await window.Swal.fire({

                            title: 'Sign Out?',

                            text: 'Are you sure you want to sign out of the Hospital ERP?',

                            icon: 'question',

                            showCancelButton: true,

                            confirmButtonText: 'Yes, Sign Out',

                            cancelButtonText: 'Cancel',

                            confirmButtonColor: 'var(--theme-primary)',

                            cancelButtonColor: 'var(--theme-primary)',

                            reverseButtons: true,

                            allowOutsideClick: false,

                            allowEscapeKey: true,

                            customClass: {
                                popup: 'rounded-2xl',
                                confirmButton: 'rounded-lg',
                                cancelButton: 'rounded-lg'
                            }

                        });

                        if (result.isConfirmed) {

                            logoutButton.disabled = true;

                            logoutForm.submit();

                        }

                    } catch (error) {

                        // No technical error details displayed.
                        if (window.Swal) {

                            await window.Swal.fire({
                                icon: 'error',
                                title: 'Unable to Continue',
                                text: 'Please try again.',
                                confirmButtonColor: 'var(--theme-primary)'
                            });

                        }

                    }

                });
            }

            if (document.readyState === 'loading') {

                document.addEventListener(
                    'DOMContentLoaded',
                    initializeLogoutConfirmation
                );

            } else {

                initializeLogoutConfirmation();

            }

        })();
    </script>
@endonce
