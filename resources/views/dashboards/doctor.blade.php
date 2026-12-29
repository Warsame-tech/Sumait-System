@extends('layouts.app')

@section('title', 'Doctor Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('css/clinical-workspace.css') . '?v=' . filemtime(public_path('css/clinical-workspace.css')) }}">@endpush

@section('content')

    @php
        $doctorName = $doctor->employee?->full_name ?? 'Doctor';
        $departmentName = $doctor->employee?->department?->name ?? 'Consultation';
        $specialization = $doctor->specialization ?? 'Medical Doctor';
        $professionalTitle = $doctor->employee?->designation?->name ?? 'Doctor';
        $photo = $doctor->employee?->photo;
        $photoUrl = $photo && preg_match('#^employees/[a-f0-9-]+\.(jpg|jpeg|png|webp)$#i', $photo) && is_file(public_path($photo)) ? asset($photo) : null;
        $date = $selectedDate ?? now()->toDateString();
        $stats = $doctorStatistics ?? [];
        $category = $selectedCategory ?? 'total';
        $categoryLabels = ['total'=>'Visit Total','pending'=>'Visit Pending','finalized'=>'Visit Finalized','in_progress'=>'Doctor Visit'];
        $canViewPatients = app(\App\Services\PermissionService::class)->can(auth()->user(), 'patients.index', 'can_view');

        $total = (int) ($stats['total'] ?? 0);
        $pending = (int) ($stats['pending'] ?? 0);
        $progress = (int) ($stats['in_progress'] ?? 0);
        $finalized = (int) ($stats['finalized'] ?? 0);

        $initials = collect(explode(' ', trim($doctorName)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
            ->implode('');
    @endphp

    <div class="doctor-dashboard w-full min-w-0 space-y-4 pb-8">

        {{-- PAGE TITLE --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Doctor Dashboard
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    {{ $doctorName }} — {{ $departmentName }}
                </p>
            </div>

            <div class="flex flex-wrap gap-2">
            @if(!empty($viewAsDoctors))
            {{-- Super Administrator: view the dashboard as any doctor. --}}
            <form method="get" class="inline-flex items-center gap-2 rounded-lg border border-[var(--theme-accent)] bg-white px-3 py-1.5 text-sm">
                <label for="viewDoctor" class="font-semibold text-[color:var(--theme-accent-ink)]">Admin view as</label>
                <select id="viewDoctor" name="view_doctor" onchange="this.form.submit()" class="rounded-md border border-slate-300 px-2 py-1 text-sm">
                    @foreach($viewAsDoctors as $d)<option value="{{ $d->id }}" @selected($d->id === $doctor->id)>{{ $d->employee?->full_name }}</option>@endforeach
                </select>
                @if(request('date'))<input type="hidden" name="date" value="{{ request('date') }}">@endif
            </form>
            @endif
            @if($canViewPatients)<a href="{{ route('patients.index') }}" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-[color:var(--theme-primary-ink)]">Patient Directory</a>@endif
            <button
                type="button"
                id="doctorRefresh"
                class="inline-flex items-center gap-2 rounded-lg
                   bg-[var(--theme-secondary)] px-4 py-2.5 text-sm
                   font-semibold text-white hover:bg-[var(--theme-secondary)]"
            >
                <i data-lucide="refresh-cw" class="h-4 w-4"></i>
                Refresh
            </button>
            </div>
        </div>

        {{-- Compact profile and queue filters; the application supplies navigation. --}}
        <div class="doctor-overview doctor-single-sidebar">

            {{-- LEFT: PROFILE, DATE AND VISIT CATEGORIES --}}
            <section class="doctor-profile-panel">

                <div class="doctor-summary-card overflow-hidden rounded-xl border
                        border-slate-200 bg-white shadow-sm">

                    {{-- PROFILE BANNER --}}
                    <div class="relative h-16 overflow-hidden
                            bg-gradient-to-r from-[var(--theme-primary)]/10
                            via-[var(--theme-primary)]/10 to-[var(--theme-secondary)]/10">
                        <div class="absolute -right-5 -top-8 h-24 w-24
                                rounded-full border-[12px]
                                border-white/40"></div>
                        <div class="absolute left-4 top-4 text-[color:var(--theme-primary-ink)]">
                            <i data-lucide="activity" class="h-6 w-6"></i>
                        </div>
                    </div>

                    {{-- DOCTOR PROFILE --}}
                    <div class="flex items-start gap-3 px-4 pb-4 pt-3">
                        <div class="flex h-14 w-14 shrink-0
                                items-center justify-center
                                rounded-xl bg-[var(--theme-primary)]
                                text-lg font-bold text-white">
                            @if($photoUrl)<img src="{{ $photoUrl }}" alt="{{ $doctorName }}" class="h-full w-full rounded-xl object-cover">@else{{ $initials ?: 'DR' }}@endif
                        </div>

                        <div class="min-w-0">
                            <p class="break-words text-sm font-bold
                                  text-[color:var(--theme-primary-ink)]">
                                {{ $doctorName }}
                            </p>
                            <p class="mt-1 text-xs font-semibold text-[color:var(--theme-primary-ink)]">{{ $professionalTitle }}</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $specialization }}
                            </p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $departmentName }}
                            </p>
                        </div>
                    </div>

                    {{-- DATE SELECTOR --}}
                    <div class="border-t border-slate-100 px-4 py-3">
                        <label for="doctorVisitDate"
                               class="mb-1.5 block text-xs font-semibold
                                  text-[color:var(--theme-primary-ink)]">
                            Consultation Date
                        </label>

                        <input
                            type="date"
                            id="doctorVisitDate"
                            value="{{ $date }}"
                            class="w-full rounded-lg border
                               border-slate-300 bg-white
                               px-3 py-2 text-sm text-slate-700
                               focus:border-[var(--theme-primary)]
                               focus:outline-none
                               focus:ring-2 focus:ring-[var(--theme-secondary)]"
                        >

                        <p class="mt-1 text-xs text-slate-400">
                            Select a date to view consultations.
                        </p>
                    </div>
                </div>
            </section>

            {{-- RIGHT: CHART AND VISIT LIST --}}
            <div class="doctor-main-panel">

                {{-- CHART --}}
                <section class="doctor-chart-panel overflow-hidden rounded-xl border
                            border-slate-200 bg-white shadow-sm">

                    <div class="border-b border-[var(--theme-primary)]
                            bg-[var(--theme-primary)]/10 px-4 py-2.5">
                        <h2 class="text-sm font-bold text-[color:var(--theme-primary-ink)]">
                            Consultation Status Chart
                        </h2>
                        <p class="text-xs text-slate-600" data-doctor-date>
                            {{ \Carbon\Carbon::parse($date)->format('d M Y') }}
                        </p>
                    </div>

                    <div class="flex min-h-[245px] flex-col
                            items-center justify-center gap-6
                            p-5 sm:flex-row">

                        <div class="relative h-44 w-44 shrink-0">
                            <div id="doctorStatusChart"
                                 class="h-full w-full rounded-full"
                                 role="img"
                                 aria-label="Consultation status distribution">
                            </div>

                            <div class="absolute inset-[30px]
                                    flex flex-col items-center
                                    justify-center rounded-full bg-white">
                            <span id="doctorChartTotal"
                                  class="text-3xl font-bold text-[color:var(--theme-primary-ink)]">
                                {{ $total }}
                            </span>
                                <span class="text-xs text-slate-500">
                                Visits
                            </span>
                            </div>
                        </div>

                        <div class="grid w-full max-w-xs gap-3">
                            <div class="doctor-chart-legend">
                                <span class="doctor-legend-dot bg-[var(--theme-accent)]"></span>
                                <span>Pending</span>
                                <strong data-count="pending">{{ $pending }}</strong>
                            </div>

                            <div class="doctor-chart-legend">
                                <span class="doctor-legend-dot bg-[var(--theme-secondary)]"></span>
                                <span>In Consultation</span>
                                <strong data-count="in_progress">{{ $progress }}</strong>
                            </div>

                            <div class="doctor-chart-legend">
                                <span class="doctor-legend-dot bg-[var(--theme-primary)]"></span>
                                <span>Visit Finalized</span>
                                <strong data-count="finalized">{{ $finalized }}</strong>
                            </div>
                        </div>
                    </div>
                    <p id="doctorChartEmpty" class="px-5 pb-4 text-center text-sm text-slate-500" @if($total > 0) hidden @endif>No consultations for the selected date.</p>
                </section>

                {{-- VISIT DIRECTORY --}}
                <section id="doctorPatientDirectory" class="overflow-hidden rounded-xl border
                            border-slate-200 bg-white shadow-sm">

                    <div class="flex flex-wrap items-center
                            justify-between gap-3
                            border-b border-[var(--theme-primary)]
                            bg-[var(--theme-primary)]/10 px-4 py-3">
                        <div>
                            <h2 id="doctorVisitListTitle"
                                class="text-sm font-bold text-[color:var(--theme-primary-ink)]">
                                {{ $categoryLabels[$category] ?? 'Visit Total' }}
                            </h2>
                            <p class="text-xs text-slate-600">
                                Patient visits for the selected date
                            </p>
                        </div>

                        <span data-doctor-date class="rounded-full bg-white
                                 px-3 py-1 text-xs
                                 font-semibold text-[color:var(--theme-primary-ink)]">
                        {{ \Carbon\Carbon::parse($date)->format('d M Y') }}
                    </span>
                    </div>

                    <div class="min-w-0 p-3 md:p-4">
                        <div class="w-full overflow-x-auto">
                            <div id="doctorMobileCards" aria-live="polite"></div>
                            <table id="doctorVisitsTable"
                                   class="display stripe hover w-full"
                                   style="width:100%">
                                <thead>
                                <tr>
                                    <th>No.</th>
                                    <th>UHID</th>
                                    <th>Patient Name</th>
                                    <th>Age / Sex</th>
                                    <th>Consultation No.</th>
                                    <th>Visit</th>
                                    <th>Time</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </section>

            </div>
        </div>

        {{-- ADMITTED PATIENTS: Service Request window (same as Nursing). The doctor's own requests go straight to the service queues. --}}
        @php($inpatients = $inpatients ?? collect())
        <section id="doctorInpatients" class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--theme-primary)] bg-[var(--theme-primary)]/10 px-4 py-3">
                <div>
                    <h2 class="text-sm font-bold text-[color:var(--theme-primary-ink)]">My Admitted Patients</h2>
                    <p class="text-xs text-slate-600">Inpatients where you are an assigned doctor. Use the buttons under each patient: order services, chart, transfer, discharge and documents.</p>
                </div>
                <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-[color:var(--theme-primary-ink)]">{{ $inpatients->count() }} admitted</span>
            </div>
            <div class="w-full overflow-x-auto p-3 md:p-4">
                @if($inpatients->isEmpty())
                    <p class="py-4 text-center text-sm text-slate-500">No admitted patients under your care.</p>
                @else
                <table class="doctor-inpatients-table w-full text-left text-sm">
                    <thead><tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                        <th class="px-2 py-2">No.</th><th class="px-2 py-2">Admission</th><th class="px-2 py-2">UHID</th><th class="px-2 py-2">Patient Name</th>
                        <th class="px-2 py-2">Room / Bed</th><th class="px-2 py-2">Admitted</th><th class="px-2 py-2">Waiting Your Approval</th>
                    </tr></thead>
                    <tbody>
                    @foreach($inpatients as $admission)
                        <tr>
                            <td class="px-2 py-2">{{ $loop->iteration }}</td>
                            <td class="px-2 py-2 font-semibold">{{ $admission->admission_number }}</td>
                            <td class="px-2 py-2">{{ $admission->patient?->uhid }}</td>
                            <td class="px-2 py-2">{{ $admission->patient?->full_name }}</td>
                            <td class="px-2 py-2">Room {{ $admission->currentBedAssignment?->room?->room_number ?? '—' }} · Bed {{ $admission->currentBedAssignment?->bed?->bed_number ?? '—' }}</td>
                            <td class="px-2 py-2">{{ $admission->admission_date?->format('d M Y H:i') }}</td>
                            <td class="px-2 py-2">@if($admission->awaiting_count)<span class="rounded-full bg-[var(--theme-accent)]/15 px-2 py-0.5 text-xs font-bold text-[color:var(--theme-accent-ink)]">{{ $admission->awaiting_count }}</span>@else<span class="text-slate-400">0</span>@endif</td>
                        </tr>
                        <tr class="ns-actions-row border-b border-slate-100"><td colspan="7" class="px-2 pb-3">@include('nursing._row-actions', ['a' => $admission, 'canRequests' => true, 'canChart' => true, 'canTransfer' => $inpatientTransfer ?? false])</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
        </section>
    </div>

    @if($inpatients->isNotEmpty())
        @push('styles')<link rel="stylesheet" href="{{ asset('css/nursing.css').'?v='.filemtime(public_path('css/nursing.css')) }}">@endpush
        @push('scripts')<script src="{{ asset('js/nursing.js').'?v='.filemtime(public_path('js/nursing.js')) }}" defer></script>@endpush
        @include('nursing._service-modal', ['stores' => $stores ?? collect(), 'panelUrl' => route('clinical.doctor-inpatients.panel', 0), 'reloadOnChange' => true,
            'medNote' => 'Medicines you send go straight to Pharmacy for dispensing.'])
        @include('nursing._activity-sheet')
        @if($inpatientTransfer ?? false) @include('nursing._transfer-modal') @endif
        @include('nursing._windows', ['can' => fn () => true, 'canTransfer' => $inpatientTransfer ?? false])
    @endif

    {{-- CONSULTATION DETAILS MODAL --}}
    <div id="doctorQueueError" role="alert" class="hidden rounded-xl border border-[var(--theme-accent)] bg-[var(--theme-accent)]/10 p-4 text-sm text-[color:var(--theme-accent-ink)]"></div>
    <div id="doctorConsultationModal"
         class="fixed inset-0 z-[100] hidden
            items-center justify-center
            bg-slate-950/60 p-3"
         role="dialog"
         aria-modal="true"
         aria-hidden="true"
         aria-labelledby="doctorConsultationModalTitle">

        <div class="w-full max-w-2xl overflow-hidden
                rounded-xl bg-white shadow-2xl">

            <div class="flex items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <h3 id="doctorConsultationModalTitle"
                    class="text-lg font-bold">
                    Patient Consultation Details
                </h3>

                <button type="button"
                        id="doctorModalClose"
                        aria-label="Close"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <div id="doctorConsultationDetails"
                 class="grid grid-cols-1 gap-4 p-5
                    sm:grid-cols-2">
            </div>

            <div class="flex justify-end border-t
                    border-slate-100 bg-slate-50 px-5 py-4">
                <button type="button"
                        id="doctorModalDone"
                        class="rounded-lg bg-[var(--theme-primary)]
                           px-5 py-2.5 text-sm
                           font-semibold text-white">
                    Close
                </button>
            </div>
        </div>
    </div>

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <style>
        .doctor-nav-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            width: 100%;
            border: 1px solid var(--theme-border);
            background: #fff;
            color:var(--theme-primary-ink);
            padding: 11px 12px;
            text-align: left;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .doctor-nav-item:first-of-type {
            border-radius: 8px 8px 0 0;
        }

        .doctor-nav-item:hover,
        .doctor-nav-active {
            background: color-mix(in srgb, var(--theme-primary) 10%, transparent);
            color:var(--theme-primary-ink);
        }

        .doctor-nav-item > span:first-child {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .doctor-nav-count {
            min-width: 26px;
            padding: 3px 7px;
            border-radius: 20px;
            background: var(--theme-accent);
            color: var(--theme-accent-text);
            text-align: center;
            font-size: 11px;
            font-weight: 700;
        }

        .doctor-nav-unavailable {
            display: flex;
            align-items: center;
            gap: 9px;
            border: 1px solid var(--theme-border);
            border-top: 0;
            padding: 10px 12px;
            background: #f8fafc;
            color: #94a3b8;
            font-size: 12px;
            cursor: not-allowed;
        }

        .doctor-chart-legend {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
        }

        .doctor-chart-legend strong {
            margin-left: auto;
            font-size: 13px;
            color:var(--theme-primary-ink);
        }

        .doctor-legend-dot {
            width: 13px;
            height: 13px;
            border-radius: 50%;
            flex-shrink: 0;
        }

        #doctorVisitsTable {
            width: 100% !important;
        }

        #doctorVisitsTable thead th,
        #doctorVisitsTable_wrapper .dataTables_scrollHead thead th {
            background: var(--theme-primary);
            color: var(--theme-primary-text);
            font-size: 11px;
            padding: 12px 9px;
            white-space: nowrap;
        }

        #doctorVisitsTable tbody td {
            padding: 10px 9px;
            color:var(--theme-primary-ink);
            font-size: 12px;
            vertical-align: middle;
        }

        #doctorVisitsTable tbody tr:nth-child(odd) {
            background: color-mix(in srgb, var(--theme-secondary) 5%, transparent);
        }

        #doctorVisitsTable tbody tr:nth-child(even) {
            background: color-mix(in srgb, var(--theme-secondary) 10%, transparent);
        }

        #doctorVisitsTable_wrapper .dataTables_filter,
        #doctorVisitsTable_wrapper .dataTables_length {
            margin-bottom: 12px;
            font-size: 12px;
        }

        #doctorVisitsTable_wrapper .dataTables_filter input,
        #doctorVisitsTable_wrapper .dataTables_length select {
            border: 1px solid var(--theme-border);
            border-radius: 6px;
            padding: 7px;
        }

        .doctor-view-button {
            border: 1px solid var(--theme-primary);
            background: var(--theme-primary);
            color: var(--theme-primary-text);
            border-radius: 6px;
            padding: 7px 10px;
            font-size: 11px;
            font-weight: 600;
        }

        .doctor-view-button:hover {
            background: var(--theme-primary);
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const queueUrl = @json(route('doctor-dashboard.consultations'));
            const dashboardUrl = @json(url()->current());
            const patientsUrl = @json($canViewPatients ? route('patients.index') : null);
            let selectedDate = @json($date);
            let lastDraw = 0;
            let modalTrigger = null;

            const chartValues = {
                pending: @json($pending),
                in_progress: @json($progress),
                finalized: @json($finalized),
            };

            let activeCategory = @json($category);

            const modal = document.getElementById(
                'doctorConsultationModal'
            );

            const modalContent = document.getElementById(
                'doctorConsultationDetails'
            );

            function escapeHtml(value) {
                return $('<div>')
                    .text(String(value ?? ''))
                    .html();
            }

            function formatVisitType(value) {
                return value === 'follow_up'
                    ? 'Follow-Up'
                    : value === 'first_visit'
                        ? 'First Visit'
                        : '—';
            }

            function formatStatus(value) {
                const labels = {
                    pending: 'Pending',
                    waiting: 'Waiting',
                    in_progress: 'In Consultation',
                    completed: 'Finalized',
                    cancelled: 'Cancelled',
                };

                return labels[value] || 'Unknown';
            }

            function statusBadge(status) {
                const classes = {
                    pending: 'bg-slate-100 text-slate-700',
                    waiting: 'bg-[var(--theme-accent)]/10 text-[color:var(--theme-accent-ink)]',
                    in_progress: 'bg-[var(--theme-secondary)]/10 text-[color:var(--theme-secondary-ink)]',
                    completed: 'bg-[var(--theme-secondary)]/10 text-[color:var(--theme-secondary-ink)]',
                    cancelled: 'bg-[var(--theme-accent)]/10 text-[color:var(--theme-accent-ink)]',
                };

                const className = classes[status]
                    || 'bg-slate-100 text-slate-700';

                return `
            <span class="inline-flex rounded-full
                         px-2.5 py-1 text-xs font-semibold
                         ${className}">
                ${escapeHtml(formatStatus(status))}
            </span>
        `;
            }

            function displayChart() {
                const pending = Number(chartValues.pending) || 0;
                const progress = Number(chartValues.in_progress) || 0;
                const finalized = Number(chartValues.finalized) || 0;

                const total = pending + progress + finalized;
                document.getElementById('doctorChartEmpty').hidden = total > 0;

                const chart = document.getElementById(
                    'doctorStatusChart'
                );

                if (total === 0) {
                    chart.style.background = '#e2e8f0';
                    chart.setAttribute(
                        'aria-label',
                        'No consultations for this date'
                    );
                    return;
                }

                const pendingDegrees = (pending / total) * 360;
                const progressDegrees =
                    pendingDegrees + (progress / total) * 360;

                chart.style.background = `conic-gradient(
            var(--theme-accent) 0deg ${pendingDegrees}deg,
            var(--theme-primary) ${pendingDegrees}deg ${progressDegrees}deg,
            var(--theme-secondary) ${progressDegrees}deg 360deg
        )`;

                chart.setAttribute(
                    'aria-label',
                    `${pending} pending, ${progress} in consultation, `
                    + `${finalized} finalized`
                );
            }

            function detail(label, value) {
                return `
            <div class="min-w-0">
                <p class="text-xs font-semibold text-slate-500">
                    ${escapeHtml(label)}
                </p>
                <p class="mt-1 break-words text-sm
                          font-semibold text-[color:var(--theme-primary-ink)]">
                    ${escapeHtml(value || '—')}
                </p>
            </div>
        `;
            }

            function showConsultation(row) {
                window.location.assign(@json(url('/clinical/consultations')) + '/' + encodeURIComponent(row.id));
            }

            function closeModal() {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
                modalTrigger?.focus();
            }

            function showError(message) {
                if (window.Swal) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Unable to Load',
                        text: message,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                } else {
                    const feedback = document.getElementById('doctorQueueError');
                    feedback.textContent = message;
                    feedback.classList.remove('hidden');
                }
            }

            const table = $('#doctorVisitsTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                ordering: false,
                paging: true,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                autoWidth: false,
                scrollX: false,
                scrollCollapse: true,
                deferRender: true,

                ajax: {
                    url: queueUrl,
                    method: 'GET',

                    headers: {
                        Accept: 'application/json',
                    },

                    data: function (data) {
                        data.date = selectedDate;
                        data.category = activeCategory;
                    },

                    dataSrc: function (response) {
                        const mobile = document.getElementById('doctorMobileCards');
                        if (mobile) mobile.innerHTML = (response.data || []).map(row => `<article class="cw-mobile-card"><strong>${escapeHtml(row.patient_name)}</strong><p>${escapeHtml(row.uhid)} · ${escapeHtml(row.age)} / ${escapeHtml(row.gender)}</p><p>${escapeHtml(row.consultation_no)} · ${escapeHtml(row.visit_type)}</p><p>${escapeHtml(row.consultation_date)} · ${escapeHtml(row.status)}</p><a class="cw-button" href="${@json(url('/clinical/consultations'))}/${encodeURIComponent(row.id)}">View</a></article>`).join('');
                        if (response.date === selectedDate && response.draw >= lastDraw) {
                            document.getElementById('doctorQueueError').classList.add('hidden');
                            lastDraw = response.draw;
                            Object.assign(chartValues, response.statistics);
                            document.querySelectorAll('[data-count]').forEach(node => {
                                node.textContent = response.statistics[node.dataset.count] || 0;
                            });
                            document.getElementById('doctorChartTotal').textContent = response.statistics.total;
                            displayChart();
                        }
                        return response.data;
                    },

                    error: function (xhr) {
                        let message = 'Unable to load consultations.';

                        if (xhr.status === 403) {
                            message =
                                'You do not have permission to view this queue.';
                        } else if ([401, 419].includes(xhr.status)) {
                            message =
                                'Your session has expired. Please sign in again.';
                        } else if (xhr.status === 422) {
                            message = xhr.responseJSON?.message || 'Please check the selected date and filters.';
                        }

                        showError(message);
                        $('#doctorVisitsTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row, meta) {
                            return meta.settings._iDisplayStart
                                + meta.row + 1;
                        },
                    },
                    {
                        data: 'uhid',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: 'patient_name',
                        render: function (value) {
                            return `
                        <button type="button" data-action="view" class="text-left font-semibold text-[color:var(--theme-primary-ink)] underline underline-offset-2">
                            ${escapeHtml(value || '—')}
                        </button>
                    `;
                        },
                    },
                    {
                        data: null,
                        render: function (data, type, row) {
                            const sex = row.gender
                                ? String(row.gender).charAt(0).toUpperCase()
                                : '—';

                            return escapeHtml(
                                `${row.age || '—'} / ${sex}`
                            );
                        },
                    },
                    {
                        data: 'consultation_no',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: 'visit_type',
                        render: function (value) {
                            return escapeHtml(formatVisitType(value));
                        },
                    },
                    {
                        data: 'consultation_date',
                        render: function (value) {
                            if (!value) return '—';

                            const parts = String(value).split(' ');
                            return escapeHtml(parts[1] || value);
                        },
                    },
                    {
                        data: 'status',
                        render: function (value) {
                            return statusBadge(value);
                        },
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            return `
                        <button type="button"
                                data-action="view"
                                class="doctor-view-button">
                            View
                        </button>
                        ${patientsUrl ? `<a class="doctor-view-button inline-block mt-1" href="${escapeHtml(patientsUrl + '?uhid=' + encodeURIComponent(row.uhid))}">Patient record</a>` : ''}
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable:
                        'No consultations found for the selected date.',
                    zeroRecords: 'No matching consultations found.',
                    processing: 'Loading consultations...',
                },

                drawCallback: function () {
                    if (window.lucide?.createIcons) {
                        window.lucide.createIcons();
                    }
                },
            });

            /*
            |--------------------------------------------------------------------------
            | CHANGE DATE
            |--------------------------------------------------------------------------
            */

            document.getElementById('doctorVisitDate')
                .addEventListener('change', function () {
                    if (!this.value || !this.validity.valid) {
                        this.reportValidity();
                        return;
                    }
                    selectedDate = this.value;

                    const url = new URL(
                        dashboardUrl,
                        window.location.origin
                    );

                    url.searchParams.set('date', selectedDate);
                    window.history.replaceState(null, '', url.toString());
                    const dateLabel = window.HospitalTime.displayDate(selectedDate);
                    document.querySelectorAll('[data-doctor-date]').forEach(node => node.textContent = dateLabel);
                    closeModal();
                    table.ajax.reload();
                });

            /*
            |--------------------------------------------------------------------------
            | VISIT CATEGORY NAVIGATION
            |--------------------------------------------------------------------------
            */

            /*
            |--------------------------------------------------------------------------
            | VIEW PATIENT
            |--------------------------------------------------------------------------
            */

            $('#doctorVisitsTable tbody').on(
                'click',
                'button[data-action="view"]',
                function () {
                    let row = table.row(
                        $(this).closest('tr')
                    ).data();

                    if (!row) {
                        row = table.row(
                            $(this).closest('tr').prev()
                        ).data();
                    }

                    if (row) {
                        showConsultation(row);
                    }
                }
            );

            $('#doctorVisitsTable tbody').on('click', 'tr', function (event) {
                if ($(event.target).closest('a,button,input,select').length) return;
                const row = table.row(this).data();
                if (row) showConsultation(row);
            });

            document.getElementById('doctorModalClose')
                .addEventListener('click', closeModal);

            document.getElementById('doctorModalDone')
                .addEventListener('click', closeModal);

            modal.addEventListener('click', function (event) {
                if (event.target === modal) closeModal();
            });

            document.addEventListener('keydown', function (event) {
                if (
                    event.key === 'Escape' &&
                    !modal.classList.contains('hidden')
                ) {
                    closeModal();
                }
                if (event.key === 'Tab' && !modal.classList.contains('hidden')) {
                    const first = document.getElementById('doctorModalClose');
                    const last = document.getElementById('doctorModalDone');
                    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
                }
            });

            /*
            |--------------------------------------------------------------------------
            | REFRESH SELECTED DATE
            |--------------------------------------------------------------------------
            */

            document.getElementById('doctorRefresh')
                .addEventListener('click', function () {
                    table.ajax.reload(null, false);
                });

            displayChart();

            if (window.lucide?.createIcons) {
                window.lucide.createIcons();
            }
        });
    </script>

@endsection
