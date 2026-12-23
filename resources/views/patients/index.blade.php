@extends('layouts.app')

@section('title', 'Patient Registration & Search')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $salutations = collect($salutations ?? []);
        $maritalStatuses = collect($maritalStatuses ?? []);
        $states = collect($states ?? []);
        $canAdmit = app(\App\Services\PermissionService::class)->can(auth()->user(), 'inpatient.current.index', 'can_create');
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        {{-- PAGE HEADER --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Patient Registration & Search
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Register patients, search UHIDs and manage patient information.
                </p>
            </div>

            <a href="{{ route('consultations.receivables') }}" class="rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-semibold text-[color:var(--theme-primary-ink)]">Unpaid Consultations</a>
            @if($canCreate)
                <button id="addPatientButton" type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)]
                       px-5 py-3 text-sm font-semibold text-white
                       hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="user-round-plus" class="h-4 w-4"></i>
                    Register Patient
                </button>
            @endif
        </div>

        @if($lookupError ?? false)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                Some registration lists could not be loaded.
                Please contact the administrator.
            </div>
        @endif

        <div id="patientFeedback" class="hidden" role="status"></div>

        {{-- PATIENT SEARCH --}}
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">Patient Search</h2>
            </div>

            <form id="patientSearchForm" class="p-4 md:p-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <div class="patient-field">
                        <label for="searchUhid">UHID</label>
                        <input id="searchUhid" type="text" value="{{ is_string(request()->query('uhid')) ? mb_substr(request()->query('uhid'), 0, 100) : '' }}"
                               placeholder="DSH202606857" class="patient-input">
                    </div>
                    <div class="patient-field">
                        <label for="searchFirstName">First Name</label>
                        <input id="searchFirstName" type="text"
                               placeholder="First Name" class="patient-input">
                    </div>
                    <div class="patient-field">
                        <label for="searchMobile">Mobile Number</label>
                        <input id="searchMobile" type="text"
                               placeholder="Mobile Number" class="patient-input">
                    </div>
                    <div class="patient-field">
                        <label for="searchDateFrom">Registration Date (From)</label>
                        <input id="searchDateFrom" type="date" class="patient-input">
                    </div>
                    <div class="patient-field">
                        <label for="searchDateTo">Registration Date (To)</label>
                        <input id="searchDateTo" type="date" class="patient-input">
                    </div>
                </div>

                <div class="mt-4 flex justify-end gap-2">
                    <button id="resetPatientSearch" type="button"
                            class="rounded-lg border border-slate-300 px-5 py-2.5
                               text-sm font-semibold text-slate-700">
                        Reset
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-[var(--theme-primary)] px-6 py-2.5
                               text-sm font-semibold text-white">
                        Search Patients
                    </button>
                </div>
            </form>
        </section>

        {{-- PATIENT DIRECTORY --}}
        <section class="w-full min-w-0 overflow-hidden rounded-2xl
                    border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2
                    border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">
                    Patient Directory
                </h2>
                <span class="text-xs text-slate-500">
                Patient master records
            </span>
            </div>

            <div class="min-w-0 p-3 md:p-5">
                <table id="patientsTable"
                       class="display stripe hover w-full"
                       style="width:100%"
                       aria-label="Patient directory">
                    <thead>
                    <tr>
                        <th>No.</th>
                        <th>UHID</th>
                        <th>Patient Name</th>
                        <th>Age</th>
                        <th>Gender</th>
                        <th>Mobile</th>
                        <th>Registered</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- SINGLE REGISTRATION / EDIT / VIEW MODAL --}}
    <div id="patientModal"
         class="fixed inset-0 z-[100] hidden items-center justify-center
            bg-slate-950/60 p-2 sm:p-4"
         role="dialog"
         aria-modal="true"
         aria-labelledby="patientModalTitle"
         aria-hidden="true">

        <div class="flex max-h-[96vh] w-full max-w-6xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="patientModalTitle" class="text-lg font-bold">
                        Register Patient
                    </h2>
                    <p id="patientModalSubtitle" class="mt-1 text-xs text-slate-200">
                        Only First Name is required. UHID is generated automatically.
                    </p>
                </div>

                <button id="closePatientModal" type="button"
                        aria-label="Close"
                        class="rounded-lg p-2 hover:bg-white/10">
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form id="patientForm"
                  class="flex min-h-0 flex-1 flex-col"
                  enctype="multipart/form-data"
                  novalidate>
                @csrf

                <input type="hidden" id="patientId">
                <input type="hidden" id="dobEstimated" name="dob_is_estimated" value="0">
                <input type="hidden" id="cameraImage" name="camera_image">

                <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6">

                    <div class="mb-5 flex flex-wrap items-center justify-between
                            gap-4 rounded-xl bg-slate-50 p-4">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-500">
                                Patient UHID
                            </label>
                            <input id="patientUhid" readonly
                                   value="Generated after registration"
                                   class="w-full max-w-xs bg-transparent text-base
                                      font-bold text-[color:var(--theme-primary-ink)]">
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <img id="patientPhotoPreview"
                                 alt="Patient photo"
                                 class="hidden h-16 w-16 rounded-xl border
                                    border-slate-200 object-cover">

                            <div class="flex flex-wrap gap-2">
                                <label id="photoUploadLabel"
                                       class="inline-flex cursor-pointer items-center
                                          gap-2 rounded-lg border border-slate-300
                                          bg-white px-3 py-2 text-xs font-semibold">
                                    <i data-lucide="upload" class="h-4 w-4"></i>
                                    Upload Photo
                                    <input id="patientPhoto" name="photo"
                                           type="file"
                                           accept="image/jpeg,image/png,image/webp"
                                           class="hidden">
                                </label>

                                <button id="capturePatientPhoto" type="button"
                                        class="inline-flex items-center gap-2
                                           rounded-lg bg-[var(--theme-secondary)] px-3 py-2
                                           text-xs font-semibold text-white">
                                    <i data-lucide="camera" class="h-4 w-4"></i>
                                    Capture Image
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">

                        <div class="patient-field">
                            <label for="patientIdType">ID Type</label>
                            <select id="patientIdType" name="id_type"
                                    class="patient-input patient-select">
                                <option value="">Select ID Type</option>
                                <option value="National ID">National ID</option>
                                <option value="Passport">Passport</option>
                                <option value="Driving License">Driving License</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientIdNumber">ID Number</label>
                            <input id="patientIdNumber" name="id_number"
                                   type="text" maxlength="100" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientSalutation">Salutation (Title)</label>
                            <select id="patientSalutation" name="salutation_id"
                                    class="patient-input patient-select">
                                <option value="">Select Title</option>
                                @foreach($salutations as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientFirstName">
                                First Name <span class="text-red-600">*</span>
                            </label>
                            <input id="patientFirstName" name="first_name"
                                   type="text" maxlength="150" required
                                   class="patient-input">
                            <p data-patient-error="first_name"
                               class="text-xs text-red-600"></p>
                        </div>

                        <div class="patient-field">
                            <label for="patientMiddleName">Middle Name</label>
                            <input id="patientMiddleName" name="middle_name"
                                   maxlength="150" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientLastName">Last Name</label>
                            <input id="patientLastName" name="last_name"
                                   maxlength="150" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientDob">Date of Birth</label>
                            <input id="patientDob" name="date_of_birth" type="date"
                                   max="{{ now()->format('Y-m-d') }}"
                                   class="patient-input">
                            <p data-patient-error="date_of_birth"
                               class="text-xs text-red-600"></p>
                        </div>

                        <div class="patient-field">
                            <label>Age (Years / Months / Days)</label>
                            <div class="grid grid-cols-3 gap-1">
                                <input id="ageYears" type="number" min="0" max="150"
                                       placeholder="Y" class="patient-input">
                                <input id="ageMonths" type="number" min="0" max="11"
                                       placeholder="M" class="patient-input">
                                <input id="ageDays" type="number" min="0" max="30"
                                       placeholder="D" class="patient-input">
                            </div>
                            <p id="estimatedDobNotice"
                               class="hidden text-xs text-amber-700">
                                DOB estimated from age.
                            </p>
                        </div>

                        <div class="patient-field">
                            <label for="patientGender">Gender</label>
                            <select id="patientGender" name="gender"
                                    class="patient-input patient-select">
                                <option value="">Select Gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientMarital">Marital Status</label>
                            <select id="patientMarital" name="marital_status_id"
                                    class="patient-input patient-select">
                                <option value="">Select Marital Status</option>
                                @foreach($maritalStatuses as $item)
                                    <option value="{{ $item->id }}">
                                        {{ $item->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientMobile">Mobile Number</label>
                            <input id="patientMobile" name="mobile_number"
                                   type="tel" maxlength="30" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientAltPhone">Alternative Phone</label>
                            <input id="patientAltPhone" name="alternative_phone"
                                   type="tel" maxlength="30" class="patient-input">
                        </div>

                        <div class="patient-field sm:col-span-2">
                            <label for="patientAddress">Patient Address</label>
                            <input id="patientAddress" name="address"
                                   maxlength="3000" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientArea">Colony / Area</label>
                            <input id="patientArea" name="area"
                                   maxlength="150" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientPostal">PIN / Postal Code</label>
                            <input id="patientPostal" name="postal_code"
                                   maxlength="30" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientState">State / Region</label>
                            <select id="patientState" name="state_id"
                                    class="patient-input patient-select">
                                <option value="">Select State</option>
                                @foreach($states as $state)
                                    <option value="{{ $state->id }}">
                                        {{ $state->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientCity">City / District</label>
                            <select id="patientCity" name="city_id"
                                    class="patient-input patient-select">
                                <option value="">Select City</option>
                            </select>
                            <p data-patient-error="city_id"
                               class="text-xs text-red-600"></p>
                        </div>

                        <div class="patient-field">
                            <label for="patientNationality">Nationality</label>
                            <input id="patientNationality" name="nationality"
                                   maxlength="100" placeholder="e.g. Somali"
                                   class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientBlood">Blood Group</label>
                            <select id="patientBlood" name="blood_group"
                                    class="patient-input patient-select">
                                <option value="">Select Blood Group</option>
                                @foreach(['A+','A-','B+','B-','AB+','AB-','O+','O-','Unknown'] as $blood)
                                    <option value="{{ $blood }}">
                                        {{ $blood }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientRelation">Relation Type</label>
                            <select id="patientRelation" name="relation_type"
                                    class="patient-input patient-select">
                                <option value="">Select Relation</option>
                                @foreach(['Parent','Spouse','Sibling','Child','Guardian','Other'] as $relation)
                                    <option value="{{ $relation }}">
                                        {{ $relation }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="patient-field">
                            <label for="patientRelative">Relative's Name</label>
                            <input id="patientRelative" name="relative_name"
                                   maxlength="150" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientRelativeMobile">Relative Mobile</label>
                            <input id="patientRelativeMobile" name="relative_mobile"
                                   type="tel" maxlength="30" class="patient-input">
                        </div>

                        <div class="patient-field">
                            <label for="patientStatus">Patient Status</label>
                            <select id="patientStatus" name="is_active"
                                    class="patient-input patient-select">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div id="patientValidationSummary"
                         class="mt-4 hidden rounded-lg bg-red-50 p-3
                            text-sm text-red-700"></div>
                </div>

                <div class="flex shrink-0 justify-end gap-3
                        border-t border-slate-100 bg-slate-50 px-5 py-4">
                    <button id="cancelPatientModal" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm font-semibold">
                        Cancel
                    </button>
                    <button id="savePatientButton" type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5
                               text-sm font-semibold text-white
                               disabled:opacity-50">
                        Register Patient
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- CAMERA MODAL --}}
    <div id="patientCameraModal"
         class="fixed inset-0 z-[120] hidden items-center justify-center
            bg-slate-950/80 p-4">
        <div class="w-full max-w-lg rounded-2xl bg-white p-5">
            <h3 class="mb-3 text-base font-bold text-[color:var(--theme-primary-ink)]">
                Capture Patient Image
            </h3>
            <video id="patientCameraVideo" autoplay playsinline muted
                   class="w-full rounded-xl bg-black"></video>
            <canvas id="patientCameraCanvas" class="hidden"></canvas>

            <div class="mt-4 flex justify-end gap-2">
                <button id="cancelCameraButton" type="button"
                        class="rounded-lg border px-4 py-2 text-sm">
                    Cancel
                </button>
                <button id="takeCameraPhoto" type="button"
                        class="rounded-lg bg-[var(--theme-secondary)] px-4 py-2
                           text-sm font-semibold text-white">
                    Capture
                </button>
            </div>
        </div>
    </div>

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">

    <style>
        .patient-field label {
            display: block;
            margin-bottom: 6px;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 600;
        }

        .patient-input {
            width: 100%;
            min-width: 0;
            min-height: 41px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 9px 11px;
            background: white;
            color:var(--theme-primary-ink);
            font-size: 13px;
        }

        .patient-input:focus {
            outline: none;
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #patientModal .select2-container {
            width: 100% !important;
        }

        #patientModal .select2-selection--single {
            height: 41px !important;
            border: 1px solid var(--theme-border) !important;
            border-radius: 8px !important;
        }

        #patientModal .select2-selection__rendered {
            line-height: 39px !important;
            font-size: 13px;
        }

        #patientModal .select2-selection__arrow {
            height: 39px !important;
        }

        #patientsTable {
            width: 100% !important;
        }

        #patientsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            padding: 13px 11px;
            font-size: 12px;
            white-space: nowrap;
        }

        #patientsTable tbody td {
            padding: 12px 11px;
            color:var(--theme-primary-ink);
            font-size: 12px;
            vertical-align: middle;
        }

        #patientsTable_wrapper .dataTables_length,
        #patientsTable_wrapper .dataTables_filter {
            margin-bottom: 15px;
        }

        #patientsTable_wrapper .dataTables_length select,
        #patientsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            padding: 8px;
            border-radius: 8px;
        }

        #patientsTable_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--theme-primary) !important;
            border: 1px solid var(--theme-primary) !important;
            color: white !important;
        }

        /* COMPACT PATIENT WORKFLOW BUTTONS */
        .patient-action-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            padding: 7px 9px;
            border: 1px solid var(--theme-primary);
            border-radius: 5px;
            background: var(--theme-primary);
            color: var(--theme-primary-text) !important;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.25;
            white-space: nowrap;
            transition: background .15s ease;
            cursor: pointer;
        }

        .patient-action-button:hover {
            background: var(--theme-primary);
        }

        .patient-action-button:focus-visible {
            outline: 3px solid rgba(22,118,83,.25);
            outline-offset: 2px;
        }

        .patient-action-button:disabled {
            opacity: .55;
            cursor: not-allowed;
        }

        .patient-action-button-danger {
            background: #fff;
            border-color: color-mix(in srgb, var(--theme-accent) 10%, white);
            color:var(--theme-accent-ink) !important;
        }

        .patient-action-button-danger:hover {
            background: color-mix(in srgb, var(--theme-accent) 10%, white);
        }

        .patient-action-button-secondary {
            background: #fff;
            border-color: #b8c8d5;
            color:var(--theme-primary-ink) !important;
        }

        .patient-action-button-secondary:hover {
            background: #edf4f7;
        }

        .patient-actions {
            display: flex;
            align-items: center;
            gap: 5px;
            width: max-content;
            white-space: nowrap;
        }

        #patientsTable tbody td:last-child {
            min-width: 590px;
        }

        @media (max-width: 767px) {
            #patientsTable_wrapper .dataTables_length,
            #patientsTable_wrapper .dataTables_filter,
            #patientsTable_wrapper .dataTables_info,
            #patientsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: left;
                width: 100%;
            }
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);

            const indexUrl = @json(route('patients.index'));
            const storeUrl = @json(route('patients.store'));
            const updateTemplate =
                @json(route('patients.update', ['patient' => '__ID__']));
            const statusTemplate =
                @json(route('patients.status', ['patient' => '__ID__']));
            const citiesTemplate =
                @json(route('patients.cities', ['state' => '__ID__']));
            const csrf = @json(csrf_token());

            const modal = document.getElementById('patientModal');
            const form = document.getElementById('patientForm');
            const saveButton = document.getElementById('savePatientButton');
            const preview = document.getElementById('patientPhotoPreview');
            const feedback = document.getElementById('patientFeedback');

            const cameraModal = document.getElementById('patientCameraModal');
            const video = document.getElementById('patientCameraVideo');
            const canvas = document.getElementById('patientCameraCanvas');

            const $state = $('#patientState');
            const $city = $('#patientCity');

            let saving = false;
            let viewMode = false;
            let cameraStream = null;
            let photoObjectUrl = null;
            let cityRequest = null;
            let cityRequestSequence = 0;

            const fields = {
                id_type: 'patientIdType',
                id_number: 'patientIdNumber',
                salutation_id: 'patientSalutation',
                first_name: 'patientFirstName',
                middle_name: 'patientMiddleName',
                last_name: 'patientLastName',
                date_of_birth: 'patientDob',
                gender: 'patientGender',
                marital_status_id: 'patientMarital',
                mobile_number: 'patientMobile',
                alternative_phone: 'patientAltPhone',
                address: 'patientAddress',
                area: 'patientArea',
                postal_code: 'patientPostal',
                nationality: 'patientNationality',
                blood_group: 'patientBlood',
                relation_type: 'patientRelation',
                relative_name: 'patientRelative',
                relative_mobile: 'patientRelativeMobile',
                is_active: 'patientStatus',
            };

            function byId(id) {
                return document.getElementById(id);
            }

            function urlFor(template, id) {
                return template.replace('__ID__', encodeURIComponent(id));
            }

            function bool(value) {
                return value === true || value === 1 ||
                    value === '1' || value === 'true';
            }

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: String(message),
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.className = success
                    ? 'rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800'
                    : 'rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800';

                feedback.textContent = String(message);
            }

            function safeError(xhr, fallback) {
                if ([401, 419].includes(xhr.status)) {
                    return 'Your session expired. Please sign in again.';
                }
                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }
                if (xhr.status === 409) {
                    return 'A duplicate identifier or conflicting record was found.';
                }
                if (xhr.status === 422) {
                    return 'Please correct the highlighted fields.';
                }
                return fallback;
            }

            function clearErrors() {
                document.querySelectorAll('[data-patient-error]')
                    .forEach(el => el.textContent = '');

                byId('patientValidationSummary').textContent = '';
                byId('patientValidationSummary').classList.add('hidden');
            }

            function displayErrors(errors) {
                const otherMessages = [];

                Object.entries(errors || {}).forEach(([field, values]) => {
                    const message = Array.isArray(values)
                        ? String(values[0] || '')
                        : String(values);

                    const target = document.querySelector(
                        `[data-patient-error="${field}"]`
                    );

                    if (target) {
                        target.textContent = message;
                    } else {
                        otherMessages.push(message);
                    }
                });

                if (otherMessages.length) {
                    byId('patientValidationSummary').textContent =
                        [...new Set(otherMessages)].join(' ');

                    byId('patientValidationSummary')
                        .classList.remove('hidden');
                }
            }

            function openModal() {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }

            function closeModal() {
                if (saving) return;

                stopCamera();

                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }

            function releasePhotoPreview() {
                if (photoObjectUrl) {
                    URL.revokeObjectURL(photoObjectUrl);
                    photoObjectUrl = null;
                }

                preview.removeAttribute('src');
                preview.classList.add('hidden');
            }

            function displayPhoto(src) {
                if (!src) {
                    releasePhotoPreview();
                    return;
                }

                preview.src = src;
                preview.classList.remove('hidden');
            }

            function resetForm() {
                form.reset();
                clearErrors();
                releasePhotoPreview();

                byId('patientId').value = '';
                byId('patientUhid').value = 'Generated after registration';
                byId('dobEstimated').value = '0';
                byId('cameraImage').value = '';
                byId('patientPhoto').value = '';

                ['ageYears', 'ageMonths', 'ageDays'].forEach(id => {
                    byId(id).value = '';
                });

                byId('estimatedDobNotice').classList.add('hidden');

                document.querySelectorAll('#patientForm input, #patientForm select')
                    .forEach(element => {
                        element.disabled = false;
                        element.readOnly = false;
                    });

                Object.values(fields).forEach(id => {
                    const element = byId(id);
                    if (element && element.tagName === 'SELECT') {
                        $(element).trigger('change.select2');
                    }
                });

                byId('patientStatus').value = '1';

                $state.val('').trigger('change.select2');

                ++cityRequestSequence;
                if (cityRequest) cityRequest.abort();

                $city.empty()
                    .append(new Option('Select City', '', true, true))
                    .trigger('change.select2');

                viewMode = false;
                saveButton.classList.remove('hidden');
                byId('photoUploadLabel').classList.remove('hidden');
                byId('capturePatientPhoto').classList.remove('hidden');
            }

            /*
            |--------------------------------------------------------------------------
            | DATE OF BIRTH AND AGE
            |--------------------------------------------------------------------------
            */

            function calculateAgeFromDob() {
                const value = byId('patientDob').value;

                if (!value) {
                    ['ageYears', 'ageMonths', 'ageDays'].forEach(
                        id => byId(id).value = ''
                    );
                    return;
                }

                const dob = new Date(value + 'T12:00:00');
                const today = window.HospitalTime.calendarToday();

                if (Number.isNaN(dob.getTime()) || dob > today) {
                    return;
                }

                let years = today.getFullYear() - dob.getFullYear();
                let months = today.getMonth() - dob.getMonth();
                let days = today.getDate() - dob.getDate();

                if (days < 0) {
                    months--;
                    days += new Date(
                        today.getFullYear(),
                        today.getMonth(),
                        0
                    ).getDate();
                }

                if (months < 0) {
                    years--;
                    months += 12;
                }

                byId('ageYears').value = Math.max(0, years);
                byId('ageMonths').value = Math.max(0, months);
                byId('ageDays').value = Math.max(0, days);
            }

            function estimateDobFromAge() {
                const years = Number(byId('ageYears').value || 0);
                const months = Number(byId('ageMonths').value || 0);
                const days = Number(byId('ageDays').value || 0);

                if (
                    years < 0 || years > 150 ||
                    months < 0 || months > 11 ||
                    days < 0 || days > 30
                ) {
                    return;
                }

                const hasAge = ['ageYears', 'ageMonths', 'ageDays']
                    .some(id => byId(id).value !== '');

                if (!hasAge) return;

                const dob = window.HospitalTime.calendarToday();
                dob.setFullYear(dob.getFullYear() - years);
                dob.setMonth(dob.getMonth() - months);
                dob.setDate(dob.getDate() - days);

                const pad = number => String(number).padStart(2, '0');

                byId('patientDob').value =
                    dob.getFullYear() + '-' +
                    pad(dob.getMonth() + 1) + '-' +
                    pad(dob.getDate());

                byId('dobEstimated').value = '1';
                byId('estimatedDobNotice').classList.remove('hidden');
            }

            byId('patientDob').addEventListener('change', function () {
                byId('dobEstimated').value = '0';
                byId('estimatedDobNotice').classList.add('hidden');
                calculateAgeFromDob();
            });

            ['ageYears', 'ageMonths', 'ageDays'].forEach(id => {
                byId(id).addEventListener('change', estimateDobFromAge);
            });

            /*
            |--------------------------------------------------------------------------
            | DEPENDENT STATE -> CITY
            |--------------------------------------------------------------------------
            */

            function loadCities(stateId, selectedCity = '') {
                const requestNumber = ++cityRequestSequence;

                if (cityRequest) cityRequest.abort();

                $city.empty()
                    .append(new Option('Select City', '', true, true))
                    .trigger('change.select2');

                if (!stateId) return;

                cityRequest = $.ajax({
                    url: urlFor(citiesTemplate, stateId),
                    method: 'GET',
                    headers: { Accept: 'application/json' },

                    success: function (response) {
                        if (requestNumber !== cityRequestSequence) return;

                        (response.data || []).forEach(city => {
                            $city.append(
                                new Option(city.name, city.id, false, false)
                            );
                        });

                        $city.val(
                            selectedCity ? String(selectedCity) : ''
                        ).trigger('change.select2');
                    },

                    error: function (xhr, status) {
                        if (
                            status !== 'abort' &&
                            requestNumber === cityRequestSequence
                        ) {
                            notify('Unable to load cities for this state.', false);
                        }
                    },
                });
            }

            $state.select2({
                dropdownParent: $('#patientModal'),
                width: '100%',
                placeholder: 'Select State',
                allowClear: true,
            });

            $city.select2({
                dropdownParent: $('#patientModal'),
                width: '100%',
                placeholder: 'Select City',
                allowClear: true,
            });

            $state.on('change', function () {
                loadCities($state.val());
            });

            document.querySelectorAll('#patientModal .patient-select')
                .forEach(element => {
                    if (
                        element.id === 'patientState' ||
                        element.id === 'patientCity'
                    ) {
                        return;
                    }

                    $(element).select2({
                        dropdownParent: $('#patientModal'),
                        width: '100%',
                        allowClear: true,
                    });
                });

            /*
            |--------------------------------------------------------------------------
            | FUTURE ACTION BUTTONS
            |--------------------------------------------------------------------------
            |
            | They do not create transactions or invoke missing routes.
            |
            */

            const futureActions = {
                card: {
                    title: 'Patient Card',
                    description: 'Patient identification card printing will be available in a future module.',
                },
            };

            function showFutureAction(action, patient) {
                if (bool(patient.is_admitted) && ['consultation', 'opd', 'admission'].includes(action)) {
                    notify('Patient is currently admitted (' + patient.active_admission_number + '). Use Current Inpatients for inpatient care.', false);
                    return;
                }
                if (action === 'admission') {
                    window.location.assign(@json(route('patients.inpatient-admission.create', ['patient' => '__patient__'])).replace('__patient__', encodeURIComponent(patient.id)));
                    return;
                }
                if (action === 'opd' || action === 'history') {
                    const url = action === 'opd'
                        ? @json(route('patients.opd-services', ['patient' => '__patient__']))
                        : @json(route('patients.history', ['patient' => '__patient__']));
                    window.location.assign(url.replace('__patient__', encodeURIComponent(patient.id)));
                    return;
                }
                if (action === 'consultation') {
                    window.location.assign(@json(route('consultations.create')) + '?patient_id=' + encodeURIComponent(patient.id));
                    return;
                }

                const configuration = futureActions[action];

                if (!configuration) return;

                const patientName = patient.full_name || patient.first_name || '';

                if (window.Swal) {
                    Swal.fire({
                        icon: 'info',
                        title: configuration.title,
                        html: `
                    <div style="text-align:left">
                        <p><strong>Patient:</strong>
                            ${escapeHtml(patientName)}
                        </p>
                        <p><strong>UHID:</strong>
                            ${escapeHtml(patient.uhid)}
                        </p>
                        <p style="margin-top:12px">
                            ${escapeHtml(configuration.description)}
                        </p>
                    </div>
                `,
                        confirmButtonText: 'OK',
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                } else {
                    notify(
                        configuration.title + ': ' +
                        configuration.description,
                        true
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | ACTION BUTTON HTML
            |--------------------------------------------------------------------------
            */

            function workflowButton(action, label, icon, blockedReason = '') {
                return `
            <button type="button"
                    data-action="${action}"
                    title="${escapeHtml(blockedReason || label)}"
                    ${blockedReason ? 'disabled aria-disabled="true"' : ''}
                    class="patient-action-button">
                <i data-lucide="${icon}" class="h-3.5 w-3.5"></i>
                ${label}
            </button>
        `;
            }

            /*
            |--------------------------------------------------------------------------
            | PATIENT DIRECTORY DATATABLE
            |--------------------------------------------------------------------------
            */

            const table = $('#patientsTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                ordering: true,
                paging: true,

                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                order: [[6, 'desc']],

                autoWidth: false,
                scrollX: true,
                scrollCollapse: true,
                deferRender: true,

                ajax: {
                    url: indexUrl,
                    method: 'GET',
                    headers: { Accept: 'application/json' },

                    data: function (data) {
                        data.uhid = byId('searchUhid').value.trim();
                        data.first_name = byId('searchFirstName').value.trim();
                        data.mobile_number = byId('searchMobile').value.trim();
                        data.date_from = byId('searchDateFrom').value;
                        data.date_to = byId('searchDateTo').value;
                    },

                    error: function () {
                        notify('Unable to load patient records.', false);
                        $('#patientsTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '55px',
                        className: 'text-center',
                    },
                    {
                        data: 'uhid',
                        width: '140px',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'full_name',
                        width: '20%',
                        render: function (value, type, row) {
                            if (type !== 'display') return value ?? '';

                            const title = row.salutation_name
                                ? escapeHtml(row.salutation_name) + ' '
                                : '';

                            return `
                        <span class="font-semibold text-[color:var(--theme-primary-ink)]">
                            ${title}${escapeHtml(value)}
                        </span>
                    `;
                        },
                    },
                    {
                        data: 'age_display',
                        defaultContent: '—',
                        render: function (value) {
                            return escapeHtml(value || '—');
                        },
                    },
                    {
                        data: 'gender',
                        render: function (value) {
                            if (!value) return '—';

                            return escapeHtml(
                                value.charAt(0).toUpperCase() + value.slice(1)
                            );
                        },
                    },
                    {
                        data: 'mobile_number',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: 'created_at',
                        render: $.fn.dataTable.render.text(),
                        defaultContent: '—',
                    },
                    {
                        data: 'is_active',
                        render: function (value, type, row) {
                            if (bool(row.is_admitted)) return `<span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-800">Admitted</span><small class="block mt-1 text-xs text-slate-500">${escapeHtml(row.active_admission_number)}</small>`;
                            return bool(value)
                                ? `<span class="rounded-full bg-emerald-50 px-3 py-1
                                       text-xs font-semibold text-emerald-700">
                               Active
                           </span>`
                                : `<span class="rounded-full bg-slate-100 px-3 py-1
                                       text-xs font-semibold text-slate-600">
                               Inactive
                           </span>`;
                        },
                    },

                    /*
                    |--------------------------------------------------------------------------
                    | ALL PATIENT ACTION BUTTONS
                    |--------------------------------------------------------------------------
                    */

                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        width: '600px',

                        render: function (value, type, row) {
                            if (type !== 'display') return '';

                            let actions = '';

                            // Patient identification card — future
                            actions += workflowButton(
                                'card',
                                'Card',
                                'id-card'
                            );

                            // Existing Edit functionality
                            if (canEdit) {
                                actions += workflowButton('edit', 'Update', 'pencil', bool(row.is_admitted) ? 'Currently admitted: ' + row.active_admission_number : '');
                            }

                            // Future clinical workflows
                            if (bool(row.is_active)) {
                                const blockedReason = bool(row.is_admitted) ? 'Currently admitted: ' + row.active_admission_number : '';
                                actions += workflowButton(
                                    'consultation',
                                    'Consultation',
                                    'stethoscope', blockedReason
                                );

                                actions += workflowButton(
                                    'opd',
                                    'OPD Services',
                                    'heart-pulse', blockedReason
                                );

                                if (@json($canAdmit)) actions += workflowButton('admission', 'Admission', 'hospital', blockedReason);
                            }

                            // Patient history — future
                            actions += workflowButton(
                                'history',
                                'History',
                                'history'
                            );

                            // Existing status action
                            if (canEdit) {
                                const label = bool(row.is_active)
                                    ? 'Deactivate'
                                    : 'Activate';

                                actions += `
                            <button type="button"
                                    data-action="status"
                                    class="patient-action-button
                                           ${bool(row.is_active)
                                    ? 'patient-action-button-danger'
                                    : 'patient-action-button-secondary'}">
                                ${label}
                            </button>
                        `;
                            }

                            return `
                        <div class="patient-actions">
                            ${actions}
                        </div>
                    `;
                        },
                    },
                ],

                drawCallback: function () {
                    if (window.lucide?.createIcons) {
                        window.lucide.createIcons();
                    }
                },

                language: {
                    emptyTable: 'No patients registered.',
                    zeroRecords: 'No matching patients found.',
                    processing: 'Searching patients...',
                },
            });

            /*
            |--------------------------------------------------------------------------
            | PATIENT SEARCH
            |--------------------------------------------------------------------------
            */

            byId('patientSearchForm').addEventListener(
                'submit',
                function (event) {
                    event.preventDefault();
                    table.ajax.reload();
                }
            );

            byId('resetPatientSearch').addEventListener('click', function () {
                byId('patientSearchForm').reset();
                table.ajax.reload();
            });

            /*
            |--------------------------------------------------------------------------
            | FILL ADD / EDIT / VIEW FORMS
            |--------------------------------------------------------------------------
            */

            function setFieldValues(row) {
                Object.entries(fields).forEach(([key, id]) => {
                    const element = byId(id);
                    if (!element) return;

                    let value = row[key] ?? '';

                    if (key === 'is_active') {
                        value = bool(value) ? '1' : '0';
                    }

                    $(element)
                        .val(String(value))
                        .trigger('change.select2');
                });

                byId('patientId').value = row.id;
                byId('patientUhid').value = row.uhid;

                byId('dobEstimated').value =
                    bool(row.dob_is_estimated) ? '1' : '0';

                byId('estimatedDobNotice').classList.toggle(
                    'hidden',
                    !bool(row.dob_is_estimated)
                );

                $state.val(
                    row.state_id ? String(row.state_id) : ''
                ).trigger('change.select2');

                loadCities(row.state_id, row.city_id);

                if (row.date_of_birth) {
                    calculateAgeFromDob();
                }

                displayPhoto(row.photo_url);
            }

            function openAddPatient() {
                if (!canCreate) return;

                resetForm();

                byId('patientModalTitle').textContent = 'Register Patient';
                saveButton.textContent = 'Register Patient';

                openModal();
            }

            function openEditPatient(row) {
                if (bool(row.is_admitted)) {
                    notify('Patient Update is unavailable while admitted (' + row.active_admission_number + ').', false);
                    return;
                }
                if (!canEdit) return;

                resetForm();
                setFieldValues(row);

                byId('patientModalTitle').textContent = 'Update Patient';
                saveButton.textContent = 'Update Patient';

                openModal();
            }

            byId('addPatientButton')
                ?.addEventListener('click', openAddPatient);

            byId('closePatientModal')
                .addEventListener('click', closeModal);

            byId('cancelPatientModal')
                .addEventListener('click', closeModal);

            modal.addEventListener('click', function (event) {
                if (event.target === modal) {
                    closeModal();
                }
            });

            /*
            |--------------------------------------------------------------------------
            | CAMERA CAPTURE
            |--------------------------------------------------------------------------
            */

            function stopCamera() {
                if (cameraStream) {
                    cameraStream.getTracks().forEach(track => track.stop());
                    cameraStream = null;
                }

                video.srcObject = null;
                cameraModal.classList.add('hidden');
                cameraModal.classList.remove('flex');
            }

            byId('capturePatientPhoto').addEventListener(
                'click',
                async function () {
                    if (viewMode) return;

                    if (!navigator.mediaDevices?.getUserMedia) {
                        notify(
                            'Camera access requires localhost or a secure HTTPS connection.',
                            false
                        );
                        return;
                    }

                    try {
                        cameraStream = await navigator.mediaDevices.getUserMedia({
                            video: { facingMode: 'user' },
                            audio: false,
                        });

                        video.srcObject = cameraStream;
                        cameraModal.classList.remove('hidden');
                        cameraModal.classList.add('flex');

                        await video.play();

                    } catch (error) {
                        stopCamera();
                        notify('Unable to access your camera.', false);
                    }
                }
            );

            byId('takeCameraPhoto').addEventListener('click', function () {
                if (!cameraStream || !video.videoWidth) {
                    notify('Camera is not ready.', false);
                    return;
                }

                const width = Math.min(video.videoWidth, 1024);
                const height = Math.round(
                    width * video.videoHeight / video.videoWidth
                );

                canvas.width = width;
                canvas.height = height;

                canvas.getContext('2d').drawImage(
                    video, 0, 0, width, height
                );

                const imageData = canvas.toDataURL('image/jpeg', 0.82);

                byId('cameraImage').value = imageData;
                byId('patientPhoto').value = '';

                displayPhoto(imageData);
                stopCamera();
            });

            byId('cancelCameraButton').addEventListener(
                'click',
                stopCamera
            );

            byId('patientPhoto').addEventListener('change', function () {
                const file = this.files?.[0];

                if (!file) return;

                if (file.size > 4 * 1024 * 1024) {
                    this.value = '';
                    notify('Photo must be 4 MB or less.', false);
                    return;
                }

                releasePhotoPreview();

                photoObjectUrl = URL.createObjectURL(file);
                displayPhoto(photoObjectUrl);

                byId('cameraImage').value = '';
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE PATIENT
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || viewMode) return;

                const id = byId('patientId').value;
                const isEdit = id !== '';

                if ((!isEdit && !canCreate) || (isEdit && !canEdit)) {
                    return;
                }

                clearErrors();

                if (!byId('patientFirstName').value.trim()) {
                    displayErrors({
                        first_name: ['Patient first name is required.'],
                    });
                    return;
                }

                const payload = new FormData(form);

                if (isEdit) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';

                $.ajax({
                    url: isEdit
                        ? urlFor(updateTemplate, id)
                        : storeUrl,

                    method: 'POST',
                    data: payload,
                    processData: false,
                    contentType: false,

                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        Accept: 'application/json',
                    },

                    success: function (response) {
                        saving = false;
                        closeModal();
                        table.ajax.reload(null, false);

                        const text = response.uhid
                            ? (response.message || 'Patient saved.') +
                            '\nUHID: ' + response.uhid
                            : (response.message || 'Patient saved.');

                        notify(text);
                    },

                    error: function (xhr) {
                        if (
                            xhr.status === 422 &&
                            xhr.responseJSON?.errors
                        ) {
                            displayErrors(xhr.responseJSON.errors);
                        }

                        notify(
                            safeError(
                                xhr,
                                'Unable to save patient information.'
                            ),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = isEdit
                            ? 'Update Patient'
                            : 'Register Patient';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | PATIENT DIRECTORY ACTION HANDLER
            |--------------------------------------------------------------------------
            */

            $('#patientsTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);

                    let row = table.row(button.closest('tr')).data();

                    if (!row) {
                        row = table.row(
                            button.closest('tr').prev()
                        ).data();
                    }

                    if (!row) return;

                    const action = button.data('action');

                    /*
                     * Existing patient actions
                     */
                    if (action === 'edit') {
                        openEditPatient(row);
                        return;
                    }

                    /*
                     * Future patient workflows
                     */
                    if (['consultation', 'opd', 'history', 'admission'].includes(action) || Object.prototype.hasOwnProperty.call(
                        futureActions,
                        action
                    )) {
                        showFutureAction(action, row);
                        return;
                    }

                    /*
                     * Existing status operation
                     */
                    if (action !== 'status' || !canEdit) return;

                    if (!window.Swal) {
                        notify(
                            'Confirmation service is unavailable.',
                            false
                        );
                        return;
                    }

                    const activating = !bool(row.is_active);

                    const result = await Swal.fire({
                        title: activating
                            ? 'Activate Patient?'
                            : 'Deactivate Patient?',

                        text: activating
                            ? 'Activate this patient master record?'
                            : 'Deactivate this patient master record?',

                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, Continue',
                        cancelButtonText: 'Cancel',
                        confirmButtonColor: 'var(--theme-primary)',
                    });

                    if (!result.isConfirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url: urlFor(statusTemplate, row.id),
                        method: 'PATCH',

                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            Accept: 'application/json',
                        },

                        success: function (response) {
                            table.ajax.reload(null, false);
                            notify(
                                response.message ||
                                'Patient status updated.'
                            );
                        },

                        error: function (xhr) {
                            notify(
                                safeError(
                                    xhr,
                                    'Unable to update patient status.'
                                ),
                                false
                            );
                        },

                        complete: function () {
                            button.prop('disabled', false);
                        },
                    });
                }
            );

            /*
            |--------------------------------------------------------------------------
            | RESPONSIVE DATATABLE SUPPORT
            |--------------------------------------------------------------------------
            */

            let resizeScheduled = false;

            function adjustTableWidth() {
                if (resizeScheduled) return;

                resizeScheduled = true;

                requestAnimationFrame(() => {
                    resizeScheduled = false;
                    table.columns.adjust();
                });
            }

            window.addEventListener('resize', adjustTableWidth);

            const tableWrapper =
                document.querySelector('#patientsTable_wrapper');

            if (
                tableWrapper?.parentElement &&
                window.ResizeObserver
            ) {
                const observer = new ResizeObserver(adjustTableWidth);
                observer.observe(tableWrapper.parentElement);
            }

            if (window.lucide?.createIcons) {
                window.lucide.createIcons();
            }
        });
    </script>

@endsection
