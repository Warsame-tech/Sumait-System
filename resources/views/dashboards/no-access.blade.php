@extends('layouts.app')

@section('title', 'Dashboard Access Required')

@section('content')

    @php
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP - NO DASHBOARD ACCESS
        |--------------------------------------------------------------------------
        |
        | Controller : DashboardController@index
        | Layout     : layouts.app
        |
        | This page is displayed when the logged-in user has
        | no assigned active dashboards.
        |
        */

        $currentUser = $user ?? auth()->user();

        $displayName = $currentUser?->name ?? 'User';

        $accessMessage = $message
            ?? 'Your account does not have an active dashboards assignment. '
            . 'Please contact your system administrator.';

        $hasLogoutRoute =
            \Illuminate\Support\Facades\Route::has('logout');
    @endphp

    <div class="mx-auto w-full max-w-7xl space-y-6 pb-8">

        {{-- ======================================================
             PAGE HEADING
        ======================================================= --}}

        <div class="flex flex-wrap items-center justify-between gap-3">

            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Dashboard Access
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Dr. Sumait Hospital Management System
                </p>
            </div>

            <span
                class="inline-flex items-center gap-2
                   rounded-full border border-[var(--theme-accent)]
                   bg-[var(--theme-accent)]/10 px-3 py-1.5
                   text-xs font-semibold text-[color:var(--theme-accent-ink)]"
            >
            <i data-lucide="shield-alert" class="h-4 w-4"></i>

            Assignment Required
        </span>

        </div>


        {{-- ======================================================
             NO DASHBOARD ACCESS MESSAGE
        ======================================================= --}}

        <section
            class="overflow-hidden rounded-2xl
               border border-slate-200 bg-white shadow-sm"
            aria-labelledby="no-dashboard-title"
        >

            {{-- Top Accent --}}
            <div class="h-1.5 bg-[var(--theme-primary)]"></div>

            <div class="px-6 py-12 md:px-10 md:py-16">

                <div class="mx-auto flex max-w-xl
                        flex-col items-center text-center">

                    {{-- Access Icon --}}
                    <div
                        class="mb-6 flex h-24 w-24
                           items-center justify-center
                           rounded-3xl bg-[var(--theme-accent)]/10
                           text-[color:var(--theme-accent-ink)]"
                    >
                        <i
                            data-lucide="shield-alert"
                            class="h-12 w-12"
                        ></i>
                    </div>


                    {{-- Main Heading --}}
                    <h2
                        id="no-dashboard-title"
                        class="text-2xl font-bold
                           tracking-tight text-[color:var(--theme-primary-ink)]"
                    >
                        No Dashboard Assigned
                    </h2>


                    {{-- User Greeting --}}
                    <p class="mt-3 text-base font-medium text-slate-700">
                        Hello, {{ $displayName }}
                    </p>


                    {{-- Explanation --}}
                    <p class="mt-4 max-w-lg text-sm
                          leading-7 text-slate-600 md:text-base">
                        {{ $accessMessage }}
                    </p>


                    {{-- Account Status --}}
                    <div
                        class="mt-8 w-full rounded-xl
                           border border-slate-200
                           bg-slate-50 p-5 text-left"
                    >

                        <div class="flex items-center gap-3">

                            <div
                                class="flex h-11 w-11 shrink-0
                                   items-center justify-center
                                   rounded-xl bg-[var(--theme-secondary)]/10
                                   text-[color:var(--theme-secondary-ink)]"
                            >
                                <i
                                    data-lucide="user-check"
                                    class="h-5 w-5"
                                ></i>
                            </div>

                            <div class="min-w-0">

                                <h3 class="text-sm font-semibold text-[color:var(--theme-primary-ink)]">
                                    Account Information
                                </h3>

                                <p class="mt-1 text-xs text-slate-500">
                                    Your Hospital ERP account details
                                </p>

                            </div>

                        </div>


                        <div class="mt-5 space-y-3">

                            <div class="flex items-center justify-between gap-4">

                            <span class="text-sm text-slate-500">
                                Username
                            </span>

                                <span class="truncate text-sm font-semibold
                                         text-slate-800">
                                {{ $currentUser?->username ?? '—' }}
                            </span>

                            </div>

                            <div class="border-t border-slate-200"></div>

                            <div class="flex items-center justify-between gap-4">

                            <span class="text-sm text-slate-500">
                                User Group
                            </span>

                                <span class="truncate text-sm font-semibold
                                         text-slate-800">
                                {{ $currentUser?->group?->name ?? 'Not Assigned' }}
                            </span>

                            </div>

                            <div class="border-t border-slate-200"></div>

                            <div class="flex items-center justify-between gap-4">

                            <span class="text-sm text-slate-500">
                                Dashboard Access
                            </span>

                                <span
                                    class="inline-flex items-center gap-1.5
                                       rounded-full bg-[var(--theme-accent)]/10
                                       px-2.5 py-1 text-xs
                                       font-semibold text-[color:var(--theme-accent-ink)]"
                                >
                                <i
                                    data-lucide="clock-3"
                                    class="h-3.5 w-3.5"
                                ></i>

                                Not Configured
                            </span>

                            </div>

                        </div>

                    </div>


                    {{-- Administrator Guidance --}}
                    <div
                        class="mt-5 flex w-full items-start gap-3
                           rounded-xl border border-[var(--theme-primary)]
                           bg-[var(--theme-primary)]/10 px-4 py-4 text-left"
                    >

                        <i
                            data-lucide="info"
                            class="mt-0.5 h-5 w-5 shrink-0
                               text-[color:var(--theme-primary-ink)]"
                        ></i>

                        <div>

                            <h3 class="text-sm font-semibold text-[color:var(--theme-primary-ink)]">
                                What should you do?
                            </h3>

                            <p class="mt-1 text-sm leading-6 text-[color:var(--theme-primary-ink)]">
                                Contact your Hospital ERP administrator
                                and request access to the dashboard
                                required for your work.

                                Once the administrator assigns an
                                active dashboard, you can access
                                your workspace without creating
                                another account.
                            </p>

                        </div>

                    </div>


                    {{-- Action Buttons --}}
                    <div
                        class="mt-8 flex w-full flex-col
                           items-center justify-center gap-3
                           sm:flex-row"
                    >

                        {{-- Check Assignment Again --}}
                        <a
                            href="{{ route('dashboards') }}"
                            class="inline-flex w-full items-center
                               justify-center gap-2 rounded-xl
                               bg-[var(--theme-primary)] px-6 py-3
                               text-sm font-semibold text-white
                               transition hover:bg-[var(--theme-primary)]
                               focus:outline-none focus:ring-2
                               focus:ring-[var(--theme-secondary)]
                               focus:ring-offset-2 sm:w-auto"
                        >
                            <i
                                data-lucide="refresh-cw"
                                class="h-4 w-4"
                            ></i>

                            Check Dashboard Access
                        </a>


                        {{-- Logout with Existing Header Confirmation --}}
                        @if($hasLogoutRoute)

                            <button
                                type="button"
                                onclick="document.getElementById('erpLogoutButton')?.click()"
                                class="inline-flex w-full items-center
                                   justify-center gap-2 rounded-xl
                                   border border-slate-200
                                   bg-white px-6 py-3
                                   text-sm font-semibold
                                   text-slate-700 transition
                                   hover:bg-slate-50
                                   focus:outline-none focus:ring-2
                                   focus:ring-[var(--theme-secondary)]
                                   focus:ring-offset-2 sm:w-auto"
                            >
                                <i
                                    data-lucide="log-out"
                                    class="h-4 w-4"
                                ></i>

                                Sign Out
                            </button>

                        @endif

                    </div>


                    {{-- Security Notice --}}
                    <p class="mt-8 flex items-center justify-center
                          gap-2 text-xs leading-5 text-slate-400">

                        <i
                            data-lucide="lock-keyhole"
                            class="h-4 w-4 shrink-0"
                        ></i>

                        Dashboard access is controlled by your
                        assigned permissions.

                    </p>

                </div>

            </div>

        </section>


        {{-- ======================================================
             PAGE FOOTER
        ======================================================= --}}

        <div class="flex items-center justify-center gap-2
                text-xs text-slate-400">

            <i
                data-lucide="shield-check"
                class="h-4 w-4 text-[color:var(--theme-secondary-ink)]"
            ></i>

            Dr. Sumait Hospital — Secure ERP Workspace

        </div>

    </div>

@endsection
