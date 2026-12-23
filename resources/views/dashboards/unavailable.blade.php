@extends('layouts.app')

@section('title', 'Dashboard Unavailable')

@section('content')

    @php
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP
        | DASHBOARD UNAVAILABLE
        |--------------------------------------------------------------------------
        |
        | Shared layout: layouts.app
        | Controller: DashboardController
        |
        */

        $currentUser = $user ?? auth()->user();

        $selectedDashboard = $activeDashboard ?? null;

        $dashboardName = $selectedDashboard?->name
            ?? 'Requested Dashboard';

        $errorMessage = $message
            ?? 'This dashboards is temporarily unavailable. '
            . 'Please try again later or contact the system administrator.';

        $canReturnToDashboard =
            \Illuminate\Support\Facades\Route::has('dashboards');
    @endphp


    <div class="mx-auto w-full max-w-7xl space-y-6 pb-8">

        {{-- ======================================================
             PAGE HEADING
        ======================================================= --}}

        <div class="flex flex-wrap items-center justify-between gap-3">

            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Dashboard Unavailable
                </h1>

                <p class="mt-1 text-sm text-slate-500">
                    Dr. Sumait Hospital Management System
                </p>
            </div>

            <div
                class="inline-flex items-center gap-2
                   rounded-full border border-[var(--theme-accent)]
                   bg-[var(--theme-accent)]/10 px-3 py-1.5
                   text-xs font-semibold text-[color:var(--theme-accent-ink)]"
            >
                <i data-lucide="alert-triangle"
                   class="h-4 w-4"></i>

                Temporarily Unavailable
            </div>

        </div>


        {{-- ======================================================
             UNAVAILABLE DASHBOARD MESSAGE
        ======================================================= --}}

        <section
            class="overflow-hidden rounded-2xl
               border border-slate-200 bg-white
               shadow-sm"
            aria-labelledby="dashboard-unavailable-title"
        >

            {{-- Top Accent --}}
            <div class="h-1.5 bg-[var(--theme-primary)]"></div>

            <div class="px-6 py-12 md:px-10 md:py-16">

                <div class="mx-auto flex max-w-xl
                        flex-col items-center text-center">

                    {{-- Icon --}}
                    <div
                        class="mb-6 flex h-24 w-24
                           items-center justify-center
                           rounded-3xl bg-[var(--theme-accent)]/10
                           text-[color:var(--theme-accent-ink)]"
                    >
                        <i data-lucide="layout-dashboard"
                           class="h-12 w-12"></i>
                    </div>


                    {{-- Heading --}}
                    <h2
                        id="dashboard-unavailable-title"
                        class="text-2xl font-bold
                           tracking-tight text-[color:var(--theme-primary-ink)]"
                    >
                        {{ $dashboardName }} Is Unavailable
                    </h2>


                    {{-- Description --}}
                    <p class="mt-4 max-w-lg text-sm
                          leading-7 text-slate-600 md:text-base">
                        {{ $errorMessage }}
                    </p>


                    {{-- Status Information --}}
                    <div
                        class="mt-7 flex w-full items-start gap-3
                           rounded-xl border border-[var(--theme-accent)]
                           bg-[var(--theme-accent)]/10 px-4 py-4 text-left"
                    >

                        <i data-lucide="info"
                           class="mt-0.5 h-5 w-5
                              shrink-0 text-[color:var(--theme-accent-ink)]"></i>

                        <div>

                            <h3 class="text-sm font-semibold text-[color:var(--theme-accent-ink)]">
                                What does this mean?
                            </h3>

                            <p class="mt-1 text-sm leading-6 text-[color:var(--theme-accent-ink)]">
                                The requested dashboard cannot currently
                                be displayed. Your account has not been
                                changed, and you can continue using
                                other authorized ERP functions.
                            </p>

                        </div>

                    </div>


                    {{-- Action Buttons --}}
                    <div
                        class="mt-8 flex w-full flex-col
                           items-center justify-center
                           gap-3 sm:flex-row"
                    >

                        {{-- Retry Current Page --}}
                        <button
                            type="button"
                            onclick="window.location.reload()"
                            class="inline-flex w-full items-center
                               justify-center gap-2 rounded-xl
                               bg-[var(--theme-primary)] px-6 py-3
                               text-sm font-semibold text-white
                               transition hover:bg-[var(--theme-primary)]
                               focus:outline-none focus:ring-2
                               focus:ring-[var(--theme-secondary)]
                               focus:ring-offset-2
                               sm:w-auto"
                        >
                            <i data-lucide="refresh-cw"
                               class="h-4 w-4"></i>

                            Try Again
                        </button>


                        {{-- Return to Active Dashboard --}}
                        @if($canReturnToDashboard)

                            <a
                                href="{{ route('dashboards') }}"
                                class="inline-flex w-full items-center
                                   justify-center gap-2 rounded-xl
                                   border border-slate-200
                                   bg-white px-6 py-3
                                   text-sm font-semibold
                                   text-[color:var(--theme-primary-ink)] transition
                                   hover:bg-slate-50
                                   focus:outline-none focus:ring-2
                                   focus:ring-[var(--theme-secondary)]
                                   focus:ring-offset-2
                                   sm:w-auto"
                            >
                                <i data-lucide="arrow-left"
                                   class="h-4 w-4"></i>

                                My Dashboard
                            </a>

                        @endif

                    </div>


                    {{-- Administrator Guidance --}}
                    <p class="mt-8 text-xs leading-6 text-slate-400">
                        If the issue continues, contact your Hospital ERP
                        system administrator and mention the dashboard
                        you were trying to access.
                    </p>

                </div>

            </div>

        </section>


        {{-- ======================================================
             FOOTER INFORMATION
        ======================================================= --}}

        <div class="flex items-center justify-center gap-2
                text-xs text-slate-400">

            <i data-lucide="shield-check"
               class="h-4 w-4 text-[color:var(--theme-secondary-ink)]"></i>

            Secure Hospital ERP Workspace

        </div>

    </div>

@endsection
