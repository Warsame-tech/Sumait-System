@extends('layouts.app')

@section('title', 'Clinical Dashboard')

@section('content')

    @php
        /*
        |--------------------------------------------------------------------------
        | DR. SUMAIT HOSPITAL ERP - CLINICAL DASHBOARD
        |--------------------------------------------------------------------------
        |
        | Route      : dashboards.clinical
        | Controller : DashboardController@show
        | Layout     : layouts.app
        |
        | Clinical data will be supplied by the controller
        | when the clinical modules are implemented.
        |
        */

        $currentUser = $user ?? auth()->user();

        $clinicalModules = [
            [
                'title' => 'Patient Consultations',
                'description' => 'Manage doctor consultations and clinical encounters.',
                'icon' => 'stethoscope',
                'route' => 'patients.index',
            ],
            [
                'title' => 'Appointments',
                'description' => 'Review scheduled patient appointments.',
                'icon' => 'calendar-clock',
                'route' => 'appointments.index',
            ],
            [
                'title' => 'Prescriptions',
                'description' => 'Manage authorized medication prescriptions.',
                'icon' => 'pill',
                'route' => 'prescriptions.index',
            ],
            [
                'title' => 'Laboratory Orders',
                'description' => 'Access laboratory investigations and requests.',
                'icon' => 'flask-conical',
                'route' => 'laboratory.orders.index',
            ],
            [
                'title' => 'Imaging Orders',
                'description' => 'Review diagnostic imaging requests.',
                'icon' => 'scan',
                'route' => 'radiology.orders.index',
            ],
            [
                'title' => 'Patient Admissions',
                'description' => 'Access admission and inpatient workflows.',
                'icon' => 'bed-double',
                'route' => 'admissions.index',
            ],
        ];

        /*
         * Do not expose module links until their registered
         * routes exist and explicit access checks are implemented.
         */
    @endphp

    <div class="mx-auto w-full max-w-7xl space-y-6 pb-8">

        {{-- WELCOME BANNER --}}
        <section class="relative overflow-hidden rounded-2xl
                    bg-[var(--theme-primary)] px-6 py-7 text-white
                    shadow-sm md:px-8">

            <div class="absolute -right-16 -top-20
                    h-52 w-52 rounded-full bg-white/5"></div>

            <div class="absolute -bottom-16 right-24
                    h-40 w-40 rounded-full bg-[var(--theme-secondary)]/30"></div>

            <div class="relative flex flex-col gap-5
                    md:flex-row md:items-center
                    md:justify-between">

                <div class="flex items-start gap-4">

                    <div class="flex h-14 w-14 shrink-0 items-center
                            justify-center rounded-xl bg-white/10">

                        <i data-lucide="stethoscope"
                           class="h-7 w-7"></i>
                    </div>

                    <div>
                        <p class="text-sm text-white">
                            Welcome back,
                            {{ $currentUser?->name ?? 'User' }}
                        </p>

                        <h2 class="mt-1 text-2xl font-bold">
                            Clinical Dashboard
                        </h2>

                        <p class="mt-2 max-w-2xl text-sm
                              leading-6 text-white">
                            Clinical workspace for patient care,
                            consultations, prescriptions and
                            diagnostic requests.
                        </p>
                    </div>
                </div>

                <div class="self-start rounded-lg border
                        border-white/15 bg-white/10
                        px-4 py-2 text-sm">

                    <div class="flex items-center gap-2">
                        <i data-lucide="calendar-days"
                           class="h-4 w-4"></i>

                        {{ now()->format('d M Y') }}
                    </div>
                </div>

            </div>
        </section>


        {{-- WORKSPACE STATUS --}}
        <div class="flex items-start gap-3 rounded-xl
                border border-[var(--theme-primary)] bg-[var(--theme-primary)]/10
                px-5 py-4">

            <i data-lucide="info"
               class="mt-0.5 h-5 w-5 shrink-0 text-[color:var(--theme-primary-ink)]"></i>

            <div>
                <h3 class="text-sm font-semibold text-[color:var(--theme-primary-ink)]">
                    Clinical Workspace
                </h3>

                <p class="mt-1 text-sm leading-6 text-[color:var(--theme-primary-ink)]">
                    Your Clinical Dashboard is available.
                    Operational modules and live clinical statistics
                    will be enabled as their backend features
                    and permissions are implemented.
                </p>
            </div>
        </div>


        {{-- SECTION TITLE --}}
        <div>
            <h3 class="text-lg font-bold text-[color:var(--theme-primary-ink)]">
                Clinical Operations
            </h3>

            <p class="mt-1 text-sm text-slate-500">
                Clinical modules planned for this workspace
            </p>
        </div>


        {{-- CLINICAL MODULE CARDS --}}
        <section class="grid grid-cols-1 gap-4
                    sm:grid-cols-2 xl:grid-cols-3">

            @foreach($clinicalModules as $module)

                <div class="rounded-2xl border
                        border-slate-200 bg-white
                        p-5 shadow-sm">

                    <div class="flex items-start
                            justify-between gap-3">

                        <div class="flex h-12 w-12
                                items-center justify-center
                                rounded-xl bg-[var(--theme-secondary)]/10
                                text-[color:var(--theme-secondary-ink)]">

                            <i data-lucide="{{ $module['icon'] }}"
                               class="h-6 w-6"></i>
                        </div>

                        <span class="rounded-full bg-slate-100
                                 px-2.5 py-1 text-xs
                                 font-medium text-slate-600">
                        Planned
                    </span>
                    </div>

                    <h4 class="mt-4 text-base font-semibold
                           text-[color:var(--theme-primary-ink)]">
                        {{ $module['title'] }}
                    </h4>

                    <p class="mt-2 min-h-12 text-sm
                          leading-6 text-slate-500">
                        {{ $module['description'] }}
                    </p>

                    <div class="mt-5 border-t
                            border-slate-100 pt-4">

                        <div class="flex items-center gap-2
                                text-xs text-slate-400">

                            <i data-lucide="lock-keyhole"
                               class="h-4 w-4"></i>

                            Awaiting module configuration
                        </div>
                    </div>

                </div>

            @endforeach

        </section>


        {{-- FUTURE LIVE DATA --}}
        <section class="rounded-2xl border
                    border-slate-200 bg-white
                    p-6 shadow-sm">

            <div class="flex items-start gap-4">

                <div class="flex h-12 w-12 shrink-0
                        items-center justify-center
                        rounded-xl bg-slate-100
                        text-[color:var(--theme-primary-ink)]">

                    <i data-lucide="chart-no-axes-combined"
                       class="h-6 w-6"></i>
                </div>

                <div>
                    <h3 class="font-semibold text-[color:var(--theme-primary-ink)]">
                        Clinical Performance Overview
                    </h3>

                    <p class="mt-2 text-sm leading-6
                          text-slate-500">
                        Consultation statistics, appointment
                        summaries, pending orders and other
                        clinical indicators will appear here
                        after the corresponding modules are
                        implemented and authorized data access
                        is configured.
                    </p>
                </div>
            </div>
        </section>

    </div>

@endsection
