@extends('layouts.app')

@section('title', $activeDashboard?->name ?? 'Dashboard')

@section('content')

    @php
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP - DYNAMIC DASHBOARD VIEW
        |--------------------------------------------------------------------------
        */

        $dashboard = $activeDashboard ?? null;

        $dashboardCode = $dashboard?->code;

        $dashboardName = $dashboard?->name ?? 'Dashboard';

        $dashboardIcon = $dashboard?->icon ?: 'layout-dashboards';

        $hasDashboardError = $dashboardError ?? false;

        $hasNoDashboard = $noDashboardAssigned ?? false;

        $canViewAdministration =
            ($showAdministration ?? false)
            && $dashboardCode === 'administration';

        $stats = $statistics ?? [];

        $employees = $recentEmployees ?? collect();

        $currentUser = $user ?? auth()->user();

        $dashboardDescriptions = [
            'administration' =>
                'Monitor hospital administration, employees, departments and system users.',

            'clinical' =>
                'Access clinical workflows, consultations and patient care activities.',

            'nursing' =>
                'Monitor nursing activities and patient care workflows.',

            'pharmacy' =>
                'Access pharmacy operations, prescriptions and medicine management.',

            'laboratory' =>
                'Monitor laboratory requests, sample processing and verification.',

            'radiology' =>
                'Manage diagnostic imaging requests and radiology workflows.',

            'accounting' =>
                'Monitor hospital financial operations and accounting activities.',
        ];

        $dashboardDescription =
            $dashboardDescriptions[$dashboardCode ?? '']
            ?? $dashboard?->description
            ?? 'Your personalized Hospital ERP workspace';

        $administrationCards = [
            [
                'title' => 'Total Employees',
                'value' => $stats['total_employees'] ?? 0,
                'icon' => 'users-round',
                'color' => 'blue',
            ],
            [
                'title' => 'Active Employees',
                'value' => $stats['active_employees'] ?? 0,
                'icon' => 'user-check',
                'color' => 'green',
            ],
            [
                'title' => 'Departments',
                'value' => $stats['total_departments'] ?? 0,
                'icon' => 'building-2',
                'color' => 'purple',
            ],
            [
                'title' => 'Active Departments',
                'value' => $stats['active_departments'] ?? 0,
                'icon' => 'check-circle-2',
                'color' => 'green',
            ],
            [
                'title' => 'Branches',
                'value' => $stats['total_branches'] ?? 0,
                'icon' => 'hospital',
                'color' => 'blue',
            ],
            [
                'title' => 'System Users',
                'value' => $stats['total_users'] ?? 0,
                'icon' => 'user-cog',
                'color' => 'purple',
            ],
            [
                'title' => 'Active Users',
                'value' => $stats['active_users'] ?? 0,
                'icon' => 'shield-check',
                'color' => 'green',
            ],
            [
                'title' => 'User Groups',
                'value' => $stats['total_groups'] ?? 0,
                'icon' => 'users',
                'color' => 'blue',
            ],
        ];

        $cardColors = [
            'blue' => [
                'background' => 'bg-[var(--theme-primary)]/10',
                'text' => 'text-[color:var(--theme-primary-ink)]',
            ],
            'green' => [
                'background' => 'bg-[var(--theme-secondary)]/10',
                'text' => 'text-[color:var(--theme-secondary-ink)]',
            ],
            'purple' => [
                'background' => 'bg-[var(--theme-accent)]/10',
                'text' => 'text-[color:var(--theme-accent-ink)]',
            ],
        ];
    @endphp


    <div class="mx-auto w-full max-w-7xl space-y-6 pb-8">

        {{-- ======================================================
             FLASH NOTIFICATIONS
        ======================================================= --}}

        @if(session('success'))

            <div
                role="status"
                class="flex items-start gap-3 rounded-xl
                   border border-[var(--theme-secondary)] bg-[var(--theme-secondary)]/10
                   px-4 py-3 text-sm text-[color:var(--theme-secondary-ink)]"
            >
                <i data-lucide="check-circle-2"
                   class="mt-0.5 h-5 w-5 shrink-0"></i>

                <span>
                {{ session('success') }}
            </span>
            </div>

        @endif

        @if(session('error'))

            <div
                role="alert"
                class="flex items-start gap-3 rounded-xl
                   border border-[var(--theme-accent)] bg-[var(--theme-accent)]/10
                   px-4 py-3 text-sm text-[color:var(--theme-accent-ink)]"
            >
                <i data-lucide="alert-circle"
                   class="mt-0.5 h-5 w-5 shrink-0"></i>

                <span>
                {{ session('error') }}
            </span>
            </div>

        @endif


        {{-- ======================================================
             DASHBOARD ERROR
        ======================================================= --}}

        @if($hasDashboardError)

            <div
                role="alert"
                class="rounded-2xl border border-[var(--theme-accent)]
                   bg-[var(--theme-accent)]/10 p-5"
            >

                <div class="flex items-start gap-3">

                    <div
                        class="flex h-11 w-11 shrink-0
                           items-center justify-center
                           rounded-xl bg-[var(--theme-accent)]/10 text-[color:var(--theme-accent-ink)]"
                    >
                        <i data-lucide="alert-triangle"
                           class="h-6 w-6"></i>
                    </div>

                    <div>

                        <h2 class="font-semibold text-[color:var(--theme-accent-ink)]">
                            Dashboard Temporarily Unavailable
                        </h2>

                        <p class="mt-1 text-sm text-[color:var(--theme-accent-ink)]">
                            We could not load your dashboard information.
                            Please refresh the page or contact the system
                            administrator if the problem continues.
                        </p>

                        <button
                            type="button"
                            onclick="window.location.reload()"
                            class="mt-4 inline-flex items-center
                               gap-2 rounded-lg bg-[var(--theme-primary)]
                               px-4 py-2 text-sm font-semibold
                               text-white transition
                               hover:bg-[var(--theme-primary)]"
                        >
                            <i data-lucide="refresh-cw"
                               class="h-4 w-4"></i>

                            Try Again
                        </button>

                    </div>

                </div>

            </div>


            {{-- ======================================================
                 NO ASSIGNED DASHBOARD
            ======================================================= --}}

        @elseif($hasNoDashboard || !$dashboard)

            <div
                class="flex min-h-96 flex-col items-center
                   justify-center rounded-2xl
                   border border-slate-200 bg-white
                   px-6 py-12 text-center shadow-sm"
            >

                <div
                    class="mb-5 flex h-20 w-20 items-center
                       justify-center rounded-2xl
                       bg-[var(--theme-accent)]/10 text-[color:var(--theme-accent-ink)]"
                >
                    <i data-lucide="layout-dashboard"
                       class="h-10 w-10"></i>
                </div>

                <h2 class="text-xl font-bold text-[color:var(--theme-primary-ink)]">
                    No Dashboard Assigned
                </h2>

                <p class="mt-3 max-w-lg text-sm
                      leading-6 text-slate-500">
                    Your account is active, but no active dashboard
                    has been assigned to you.
                    Please contact the system administrator
                    to configure your dashboard access.
                </p>

                <div
                    class="mt-6 flex items-center gap-2
                       rounded-lg bg-slate-50
                       px-4 py-3 text-sm text-slate-600"
                >
                    <i data-lucide="shield-alert"
                       class="h-5 w-5 text-[color:var(--theme-accent-ink)]"></i>

                    Dashboard access must be assigned by an administrator.
                </div>

            </div>


            {{-- ======================================================
                 ACTIVE DASHBOARD
            ======================================================= --}}

        @else

            {{-- Welcome Banner --}}
            <div
                class="relative overflow-hidden rounded-2xl
                   bg-[var(--theme-primary)] px-6 py-7 text-white
                   shadow-sm md:px-8"
            >

                <div
                    class="pointer-events-none absolute
                       -right-12 -top-16 h-48 w-48
                       rounded-full bg-white/5"
                ></div>

                <div
                    class="pointer-events-none absolute
                       -bottom-20 right-28 h-44 w-44
                       rounded-full bg-[var(--theme-secondary)]/30"
                ></div>

                <div
                    class="relative z-10 flex flex-col
                       justify-between gap-5
                       md:flex-row md:items-center"
                >

                    <div class="flex min-w-0 items-start gap-4">

                        <div
                            class="flex h-14 w-14 shrink-0
                               items-center justify-center
                               rounded-xl bg-white/10"
                        >
                            <i
                                data-lucide="{{ $dashboardIcon }}"
                                class="h-7 w-7 text-white"
                            ></i>
                        </div>

                        <div class="min-w-0">

                            <p class="text-sm font-medium
                                  text-white">
                                Welcome back,
                                {{ $currentUser?->name ?? 'User' }}
                            </p>

                            <h2
                                class="mt-1 text-xl font-bold
                                   tracking-tight md:text-2xl"
                            >
                                {{ $dashboardName }}
                            </h2>

                            <p
                                class="mt-2 max-w-2xl
                                   text-sm leading-6 text-white"
                            >
                                {{ $dashboardDescription }}
                            </p>

                        </div>

                    </div>

                    <div
                        class="flex shrink-0 items-center
                           gap-2 self-start rounded-lg
                           border border-white/15
                           bg-white/10 px-4 py-2
                           text-sm text-white"
                    >
                        <i data-lucide="calendar-days"
                           class="h-4 w-4"></i>

                        {{ now()->format('l, d F Y') }}
                    </div>

                </div>

            </div>


            {{-- ==================================================
                 ADMINISTRATION DASHBOARD
            =================================================== --}}

            @if($dashboardCode === 'administration' && $canViewAdministration)

                {{-- Section Heading --}}
                <div
                    class="flex flex-wrap items-center
                       justify-between gap-3"
                >

                    <div>

                        <h3
                            class="text-lg font-bold text-[color:var(--theme-primary-ink)]"
                        >
                            Hospital Administration Overview
                        </h3>

                        <p class="mt-1 text-sm text-slate-500">
                            Current hospital administrative statistics
                        </p>

                    </div>

                    <span
                        class="inline-flex items-center gap-2
                           rounded-full bg-[var(--theme-secondary)]/10
                           px-3 py-1.5 text-xs
                           font-semibold text-[color:var(--theme-secondary-ink)]"
                    >
                    <i data-lucide="activity"
                       class="h-4 w-4"></i>

                    Administration
                </span>

                </div>


                {{-- Dashboard Statistics --}}
                <div
                    class="grid grid-cols-1 gap-4
                       sm:grid-cols-2
                       lg:grid-cols-4"
                >

                    @foreach($administrationCards as $card)

                        @php
                            $colors = $cardColors[$card['color']];
                        @endphp

                        <div
                            class="rounded-2xl border
                               border-slate-200 bg-white
                               p-5 shadow-sm transition
                               hover:border-slate-300
                               hover:shadow-md"
                        >

                            <div
                                class="flex items-start justify-between"
                            >

                                <div class="min-w-0">

                                    <p
                                        class="text-sm font-medium
                                           text-slate-500"
                                    >
                                        {{ $card['title'] }}
                                    </p>

                                    <p
                                        class="mt-3 text-3xl
                                           font-bold tracking-tight
                                           text-[color:var(--theme-primary-ink)]"
                                    >
                                        {{ number_format($card['value']) }}
                                    </p>

                                </div>

                                <div
                                    class="flex h-12 w-12 shrink-0
                                       items-center justify-center
                                       rounded-xl
                                       {{ $colors['background'] }}
                                       {{ $colors['text'] }}"
                                >
                                    <i
                                        data-lucide="{{ $card['icon'] }}"
                                        class="h-6 w-6"
                                    ></i>
                                </div>

                            </div>

                        </div>

                    @endforeach

                </div>


                {{-- Recent Employees --}}
                <div
                    class="overflow-hidden rounded-2xl
                       border border-slate-200
                       bg-white shadow-sm"
                >

                    <div
                        class="flex flex-wrap items-center
                           justify-between gap-3
                           border-b border-slate-100
                           px-5 py-4"
                    >

                        <div>

                            <h3
                                class="flex items-center gap-2
                                   text-base font-bold
                                   text-[color:var(--theme-primary-ink)]"
                            >
                                <i
                                    data-lucide="users-round"
                                    class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"
                                ></i>

                                Recent Employees
                            </h3>

                            <p class="mt-1 text-xs text-slate-500">
                                Latest employee registrations
                            </p>

                        </div>

                    </div>


                    <div class="overflow-x-auto">

                        <table
                            class="min-w-full divide-y
                               divide-slate-100"
                        >

                            <thead class="bg-slate-50">

                            <tr>

                                <th
                                    class="px-5 py-3 text-left
                                           text-xs font-semibold
                                           uppercase tracking-wide
                                           text-slate-500"
                                >
                                    Employee
                                </th>

                                <th
                                    class="px-5 py-3 text-left
                                           text-xs font-semibold
                                           uppercase tracking-wide
                                           text-slate-500"
                                >
                                    Employee No.
                                </th>

                                <th
                                    class="px-5 py-3 text-left
                                           text-xs font-semibold
                                           uppercase tracking-wide
                                           text-slate-500"
                                >
                                    Department
                                </th>

                                <th
                                    class="px-5 py-3 text-left
                                           text-xs font-semibold
                                           uppercase tracking-wide
                                           text-slate-500"
                                >
                                    Branch
                                </th>

                                <th
                                    class="px-5 py-3 text-left
                                           text-xs font-semibold
                                           uppercase tracking-wide
                                           text-slate-500"
                                >
                                    Status
                                </th>

                            </tr>

                            </thead>


                            <tbody class="divide-y divide-slate-100">

                            @forelse($employees as $employee)

                                <tr class="transition hover:bg-slate-50">

                                    <td
                                        class="whitespace-nowrap
                                               px-5 py-4"
                                    >

                                        <div
                                            class="flex items-center
                                                   gap-3"
                                        >

                                            <div
                                                class="flex h-9 w-9
                                                       shrink-0 items-center
                                                       justify-center
                                                       rounded-full
                                                       bg-slate-100
                                                       text-[color:var(--theme-primary-ink)]"
                                            >
                                                <i
                                                    data-lucide="user-round"
                                                    class="h-4 w-4"
                                                ></i>
                                            </div>

                                            <span
                                                class="text-sm font-semibold
                                                       text-slate-800"
                                            >
                                                {{ $employee->full_name }}
                                            </span>

                                        </div>

                                    </td>

                                    <td
                                        class="whitespace-nowrap
                                               px-5 py-4 text-sm
                                               text-slate-600"
                                    >
                                        {{ $employee->employee_no }}
                                    </td>

                                    <td
                                        class="px-5 py-4
                                               text-sm text-slate-600"
                                    >
                                        {{ $employee->department?->name ?? '—' }}
                                    </td>

                                    <td
                                        class="px-5 py-4
                                               text-sm text-slate-600"
                                    >
                                        {{ $employee->branch?->name ?? '—' }}
                                    </td>

                                    <td class="px-5 py-4">

                                        @if($employee->employment_status === 'active')

                                            <span
                                                class="inline-flex items-center
                                                       rounded-full
                                                       bg-[var(--theme-secondary)]/10
                                                       px-2.5 py-1
                                                       text-xs font-semibold
                                                       text-[color:var(--theme-secondary-ink)]"
                                            >
                                                Active
                                            </span>

                                        @else

                                            <span
                                                class="inline-flex items-center
                                                       rounded-full
                                                       bg-slate-100
                                                       px-2.5 py-1
                                                       text-xs font-semibold
                                                       text-slate-600"
                                            >
                                                {{ ucfirst(
                                                    str_replace(
                                                        '_',
                                                        ' ',
                                                        $employee->employment_status ?? 'Unknown'
                                                    )
                                                ) }}
                                            </span>

                                        @endif

                                    </td>

                                </tr>

                            @empty

                                <tr>

                                    <td
                                        colspan="5"
                                        class="px-5 py-14 text-center"
                                    >

                                        <div
                                            class="mx-auto mb-3 flex
                                                   h-12 w-12 items-center
                                                   justify-center
                                                   rounded-xl
                                                   bg-slate-100
                                                   text-slate-400"
                                        >
                                            <i
                                                data-lucide="users"
                                                class="h-6 w-6"
                                            ></i>
                                        </div>

                                        <p
                                            class="font-medium
                                                   text-slate-700"
                                        >
                                            No Employees Found
                                        </p>

                                        <p
                                            class="mt-1 text-sm
                                                   text-slate-500"
                                        >
                                            Recently registered employees
                                            will appear here.
                                        </p>

                                    </td>

                                </tr>

                            @endforelse

                            </tbody>

                        </table>

                    </div>

                </div>


                {{-- ==================================================
                     ADMINISTRATION - RESTRICTED SUMMARY
                =================================================== --}}

            @elseif($dashboardCode === 'administration')

                <div
                    class="rounded-2xl border border-[var(--theme-accent)]
                       bg-[var(--theme-accent)]/10 p-6"
                >

                    <div class="flex items-start gap-3">

                        <i
                            data-lucide="shield-alert"
                            class="h-6 w-6 shrink-0
                               text-[color:var(--theme-accent-ink)]"
                        ></i>

                        <div>

                            <h3
                                class="font-semibold text-[color:var(--theme-accent-ink)]"
                            >
                                Restricted Administration Overview
                            </h3>

                            <p
                                class="mt-2 text-sm leading-6
                                   text-[color:var(--theme-accent-ink)]"
                            >
                                Your account is assigned to this dashboard,
                                but administrative statistics are not
                                available for your current permission level.
                                Contact the system administrator if
                                additional access is required.
                            </p>

                        </div>

                    </div>

                </div>


                {{-- ==================================================
                     OTHER DASHBOARD TYPES
                =================================================== --}}

            @else

                <div
                    class="overflow-hidden rounded-2xl
                       border border-slate-200
                       bg-white p-6 shadow-sm md:p-10"
                >

                    <div
                        class="flex flex-col items-center
                           justify-center py-8
                           text-center"
                    >

                        <div
                            class="mb-5 flex h-20 w-20
                               items-center justify-center
                               rounded-2xl bg-[var(--theme-secondary)]/10
                               text-[color:var(--theme-secondary-ink)]"
                        >
                            <i
                                data-lucide="{{ $dashboardIcon }}"
                                class="h-10 w-10"
                            ></i>
                        </div>

                        <h3
                            class="text-xl font-bold
                               text-[color:var(--theme-primary-ink)]"
                        >
                            {{ $dashboardName }}
                        </h3>

                        <p
                            class="mt-3 max-w-xl text-sm
                               leading-6 text-slate-500"
                        >
                            Your dashboard is assigned and accessible.
                            Dedicated widgets, performance indicators,
                            charts and operational summaries for this
                            workspace will be added as its modules
                            are developed.
                        </p>

                        <div
                            class="mt-6 inline-flex items-center
                               gap-2 rounded-full
                               bg-slate-100 px-4 py-2
                               text-xs font-semibold
                               text-slate-600"
                        >
                            <i data-lucide="clock-3"
                               class="h-4 w-4"></i>

                            Workspace Configuration in Progress
                        </div>

                        <p
                            class="mt-5 max-w-md text-xs
                               leading-5 text-slate-400"
                        >
                            Available functions can still be accessed
                            through your assigned sidebar menus,
                            subject to your permissions.
                        </p>

                    </div>

                </div>

            @endif

        @endif

    </div>

@endsection
