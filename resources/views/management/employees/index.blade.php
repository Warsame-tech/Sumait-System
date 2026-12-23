
@extends('layouts.app')

@section('title', 'Employees Management')

@section('content')

    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $lookupError = (bool) ($lookupError ?? false);

        $references = [
            'salutations' => $salutations ?? collect(),
            'maritalStatuses' => $maritalStatuses ?? collect(),
            'nationalities' => $nationalities ?? collect(),
            'jobTypes' => $jobTypes ?? collect(),
            'jobFunctions' => $jobFunctions ?? collect(),
            'branches' => $branches ?? collect(),
            'departments' => $departments ?? collect(),
            'designations' => $designations ?? collect(),
        ];

        $referenceFields = [
            ['id' => 'employeeSalutation', 'name' => 'salutation_id',
             'label' => 'Salutation', 'source' => 'salutations', 'required' => false],
            ['id' => 'employeeMarital', 'name' => 'marital_status_id',
             'label' => 'Marital Status', 'source' => 'maritalStatuses', 'required' => false],
            ['id' => 'employeeNationality', 'name' => 'nationality_id',
             'label' => 'Nationality', 'source' => 'nationalities', 'required' => false],
        ];

        $employmentFields = [
            ['id' => 'employeeJobType', 'name' => 'job_type_id',
             'label' => 'Job Type', 'source' => 'jobTypes'],
            ['id' => 'employeeJobFunction', 'name' => 'job_function_id',
             'label' => 'Job Function', 'source' => 'jobFunctions'],
            ['id' => 'employeeBranch', 'name' => 'branch_id',
             'label' => 'Branch', 'source' => 'branches'],
            ['id' => 'employeeDepartment', 'name' => 'department_id',
             'label' => 'Department', 'source' => 'departments'],
            ['id' => 'employeeDesignation', 'name' => 'designation_id',
             'label' => 'Designation', 'source' => 'designations'],
        ];
    @endphp

    {{-- =========================================================
         PAGE HEADER
    ========================================================= --}}

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0">
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">
                    Employees Management
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Manage hospital employees and employment information.
                </p>
            </div>

            @if($canCreate && !$lookupError)
                <button
                    type="button"
                    id="addEmployeeButton"
                    class="inline-flex items-center gap-2 rounded-xl
                       bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold
                       text-white shadow-sm hover:bg-[var(--theme-secondary)]"
                >
                    <i data-lucide="user-plus" class="h-4 w-4"></i>
                    Add Employee
                </button>
            @endif
        </div>

        @if($lookupError)
            <div class="rounded-xl border border-amber-200 bg-amber-50
                    p-4 text-sm text-amber-900">
                Employee reference information is unavailable.
                Please contact the system administrator.
            </div>
        @endif

        <div id="employeeFeedback"
             class="hidden"
             role="status"
             aria-live="polite"></div>

        {{-- EMPLOYEE DIRECTORY --}}
        <section class="w-full min-w-0 overflow-hidden rounded-2xl
                    border border-slate-200 bg-white shadow-sm">

            <div class="border-b border-slate-100 px-5 py-5">
                <h2 class="flex items-center gap-2 font-bold text-[color:var(--theme-primary-ink)]">
                    <i data-lucide="users" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                    Employee Directory
                </h2>
            </div>

            <div class="w-full min-w-0 p-3 md:p-5">
                <table
                    id="employeesTable"
                    class="display stripe hover w-full"
                    style="width:100%"
                    aria-label="Hospital employee directory"
                >
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Employee No.</th>
                        <th>Employee</th>
                        <th>Sex</th>
                        <th>Phone</th>
                        <th>Department</th>
                        <th>Designation</th>
                        <th>Status</th>
                        <th>Hire Date</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>


    {{-- =========================================================
         ADD / EDIT MODAL
    ========================================================= --}}

    <div
        id="employeeModal"
        class="fixed inset-0 z-[100] hidden items-center justify-center
           bg-slate-950/60 p-2 sm:p-5"
        role="dialog"
        aria-modal="true"
        aria-labelledby="employeeModalTitle"
        aria-hidden="true"
    >
        <div class="flex max-h-[95vh] w-full max-w-5xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div class="flex items-center gap-3">
                    <div class="rounded-lg bg-white/10 p-3">
                        <i data-lucide="user-round" class="h-5 w-5"></i>
                    </div>
                    <div>
                        <h2 id="employeeModalTitle" class="text-lg font-semibold">
                            Add Employee
                        </h2>
                        <p class="text-xs text-slate-200">
                            Employee registration and employment details
                        </p>
                    </div>
                </div>

                <button
                    id="closeEmployeeModal"
                    type="button"
                    aria-label="Close employee form"
                    class="rounded-lg p-2 hover:bg-white/10"
                >
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <form
                id="employeeForm"
                class="flex min-h-0 flex-1 flex-col"
                enctype="multipart/form-data"
                novalidate
            >
                @csrf

                <input type="hidden" id="employeeId">

                <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">

                    {{-- EMPLOYEE IDENTIFICATION --}}
                    <section class="mb-7">
                        <h3 class="employee-section-title">
                            1. Employee Identification
                        </h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

                            <div>
                                <label for="employeeNo" class="employee-label">
                                    Employee Number *
                                </label>
                                <input
                                    id="employeeNo"
                                    name="employee_no"
                                    maxlength="30"
                                    required
                                    placeholder="EMP0001"
                                    class="employee-input uppercase"
                                >
                                <p data-error="employee_no"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeSalutation" class="employee-label">
                                    Salutation
                                </label>
                                <select
                                    id="employeeSalutation"
                                    name="salutation_id"
                                    class="employee-select"
                                >
                                    <option value="">Select Salutation</option>
                                    @foreach($references['salutations'] as $item)
                                        <option value="{{ $item['id'] }}">
                                            {{ $item['name'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <p data-error="salutation_id"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeSex" class="employee-label">
                                    Sex *
                                </label>
                                <select
                                    id="employeeSex"
                                    name="sex"
                                    class="employee-select"
                                >
                                    <option value="">Select Sex</option>
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                </select>
                                <p data-error="sex" class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeFirstName" class="employee-label">
                                    First Name *
                                </label>
                                <input
                                    id="employeeFirstName"
                                    name="first_name"
                                    maxlength="100"
                                    required
                                    class="employee-input"
                                >
                                <p data-error="first_name"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeMiddleName" class="employee-label">
                                    Middle Name
                                </label>
                                <input
                                    id="employeeMiddleName"
                                    name="middle_name"
                                    maxlength="100"
                                    class="employee-input"
                                >
                                <p data-error="middle_name"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeLastName" class="employee-label">
                                    Last Name
                                </label>
                                <input
                                    id="employeeLastName"
                                    name="last_name"
                                    maxlength="100"
                                    class="employee-input"
                                >
                                <p data-error="last_name"
                                   class="employee-field-error"></p>
                            </div>
                        </div>
                    </section>

                    {{-- PERSONAL INFORMATION --}}
                    <section class="mb-7">
                        <h3 class="employee-section-title">
                            2. Personal Information
                        </h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

                            <div>
                                <label for="employeeDob" class="employee-label">
                                    Date of Birth
                                </label>
                                <input
                                    id="employeeDob"
                                    type="date"
                                    name="date_of_birth"
                                    class="employee-input"
                                >
                                <p data-error="date_of_birth"
                                   class="employee-field-error"></p>
                            </div>

                            @foreach(array_slice($referenceFields, 1) as $field)
                                <div>
                                    <label for="{{ $field['id'] }}"
                                           class="employee-label">
                                        {{ $field['label'] }}
                                    </label>

                                    <select
                                        id="{{ $field['id'] }}"
                                        name="{{ $field['name'] }}"
                                        class="employee-select"
                                    >
                                        <option value="">
                                            Select {{ $field['label'] }}
                                        </option>
                                        @foreach($references[$field['source']] as $item)
                                            <option value="{{ $item['id'] }}">
                                                {{ $item['name'] }}
                                            </option>
                                        @endforeach
                                    </select>

                                    <p data-error="{{ $field['name'] }}"
                                       class="employee-field-error"></p>
                                </div>
                            @endforeach

                            <div>
                                <label for="employeeMarriageDate" class="employee-label">
                                    Date of Marriage
                                </label>
                                <input
                                    id="employeeMarriageDate"
                                    type="date"
                                    name="date_of_marriage"
                                    class="employee-input"
                                >
                                <p data-error="date_of_marriage"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeBloodGroup" class="employee-label">
                                    Blood Group
                                </label>
                                <select
                                    id="employeeBloodGroup"
                                    name="blood_group"
                                    class="employee-select"
                                >
                                    <option value="">Select Blood Group</option>
                                    @foreach(['A+','A-','B+','B-','AB+','AB-','O+','O-'] as $blood)
                                        <option value="{{ $blood }}">{{ $blood }}</option>
                                    @endforeach
                                </select>
                                <p data-error="blood_group"
                                   class="employee-field-error"></p>
                            </div>
                        </div>
                    </section>

                    {{-- EMPLOYEE PHOTO --}}
                    <section class="mb-7">
                        <h3 class="employee-section-title">
                            3. Employee Photograph
                        </h3>

                        <div class="flex flex-wrap items-start gap-5
                                rounded-xl border border-slate-200
                                bg-slate-50 p-4">

                            {{-- Photo area is completely hidden when empty --}}
                            <div
                                id="employeePhotoFrame"
                                class="hidden h-32 w-32 shrink-0 overflow-hidden
                                   rounded-xl border border-slate-200 bg-white"
                            >
                                <img
                                    id="employeePhotoPreview"
                                    class="hidden h-full w-full object-cover"
                                    alt="Employee photo preview"
                                >
                            </div>

                            <div class="min-w-0 flex-1 space-y-3">

                                <input
                                    id="employeePhoto"
                                    name="photo"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp"
                                    class="hidden"
                                >

                                <div class="flex flex-wrap gap-2">
                                    <button
                                        id="uploadEmployeePhoto"
                                        type="button"
                                        class="employee-photo-btn bg-[var(--theme-primary)]
                                           text-white hover:bg-[var(--theme-primary)]"
                                    >
                                        <i data-lucide="upload" class="h-4 w-4"></i>
                                        Upload Photo
                                    </button>

                                    <button
                                        id="captureEmployeePhoto"
                                        type="button"
                                        class="employee-photo-btn bg-[var(--theme-secondary)]
                                           text-white hover:bg-[var(--theme-secondary)]"
                                    >
                                        <i data-lucide="camera" class="h-4 w-4"></i>
                                        Capture Photo
                                    </button>

                                    <button
                                        id="removeEmployeePhoto"
                                        type="button"
                                        class="employee-photo-btn hidden border
                                           border-red-200 bg-white text-red-600
                                           hover:bg-red-50"
                                    >
                                        Clear Selection
                                    </button>
                                </div>

                                <p class="text-xs text-slate-500">
                                    JPG, PNG or WebP. Maximum 2 MB.
                                    Select or capture a photograph to preview it.
                                </p>

                                <p data-error="photo"
                                   class="employee-field-error"></p>
                            </div>
                        </div>

                        {{-- CAMERA AREA --}}
                        <div
                            id="employeeCameraArea"
                            class="mt-4 hidden rounded-xl border
                               border-slate-200 bg-slate-100 p-4"
                        >
                            <div class="mx-auto max-w-md">
                                <video
                                    id="employeeCameraVideo"
                                    class="w-full rounded-lg bg-black"
                                    autoplay
                                    playsinline
                                    muted
                                ></video>

                                <canvas
                                    id="employeeCameraCanvas"
                                    class="hidden"
                                ></canvas>

                                <div class="mt-3 flex flex-wrap justify-center gap-3">
                                    <button
                                        id="takeEmployeePhoto"
                                        type="button"
                                        class="rounded-lg bg-[var(--theme-secondary)] px-5
                                           py-2.5 text-sm font-semibold text-white"
                                    >
                                        Take Photo
                                    </button>

                                    <button
                                        id="closeEmployeeCamera"
                                        type="button"
                                        class="rounded-lg border border-slate-300
                                           bg-white px-5 py-2.5 text-sm"
                                    >
                                        Close Camera
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>

                    {{-- CONTACT INFORMATION --}}
                    <section class="mb-7">
                        <h3 class="employee-section-title">
                            4. Contact Information
                        </h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">

                            <div>
                                <label for="employeePhone" class="employee-label">
                                    Phone Number *
                                </label>
                                <input
                                    id="employeePhone"
                                    name="phone"
                                    type="tel"
                                    maxlength="30"
                                    class="employee-input"
                                >
                                <p data-error="phone"
                                   class="employee-field-error"></p>
                            </div>

                            <div>
                                <label for="employeeEmail" class="employee-label">
                                    Email Address
                                </label>
                                <input
                                    id="employeeEmail"
                                    name="email"
                                    type="email"
                                    maxlength="150"
                                    class="employee-input"
                                >
                                <p data-error="email"
                                   class="employee-field-error"></p>
                            </div>

                            <div class="md:col-span-2">
                                <label for="employeeAddress" class="employee-label">
                                    Address
                                </label>
                                <textarea
                                    id="employeeAddress"
                                    name="address"
                                    rows="2"
                                    class="employee-input"
                                    placeholder="Employee address"
                                ></textarea>
                                <p data-error="address"
                                   class="employee-field-error"></p>
                            </div>
                        </div>
                    </section>

                    {{-- EMPLOYMENT INFORMATION --}}
                    <section>
                        <h3 class="employee-section-title">
                            5. Employment Information
                        </h3>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">

                            @foreach($employmentFields as $field)
                                <div>
                                    <label for="{{ $field['id'] }}"
                                           class="employee-label">
                                        {{ $field['label'] }} *
                                    </label>
                                    <select
                                        id="{{ $field['id'] }}"
                                        name="{{ $field['name'] }}"
                                        class="employee-select"
                                        required
                                    >
                                        <option value="">
                                            Select {{ $field['label'] }}
                                        </option>
                                        @foreach($references[$field['source']] as $item)
                                            <option value="{{ $item['id'] }}">
                                                {{ $item['name'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <p data-error="{{ $field['name'] }}"
                                       class="employee-field-error"></p>
                                </div>
                            @endforeach

                            <div>
                                <label for="employeeHireDate" class="employee-label">
                                    Hire Date
                                </label>
                                <input
                                    id="employeeHireDate"
                                    name="hire_date"
                                    type="date"
                                    class="employee-input"
                                >
                                <p data-error="hire_date"
                                   class="employee-field-error"></p>
                            </div>

                            <div class="md:col-span-2">
                                <label for="employeeStatus" class="employee-label">
                                    Employment Status *
                                </label>
                                <select
                                    id="employeeStatus"
                                    name="employment_status"
                                    class="employee-select"
                                    required
                                >
                                    <option value="active">Active</option>
                                    <option value="pending_hr">Pending HR details</option><option value="on_leave">On Leave</option>
                                    <option value="suspended">Suspended</option>
                                    <option value="terminated">Terminated</option>
                                </select>
                                <p data-error="employment_status"
                                   class="employee-field-error"></p>
                            </div>
                        </div>
                    </section>
                </div>

                {{-- MODAL FOOTER --}}
                <div class="flex shrink-0 justify-end gap-3 border-t
                        border-slate-200 bg-slate-50 px-5 py-4">

                    <button
                        id="cancelEmployeeModal"
                        type="button"
                        class="rounded-lg border border-slate-300 bg-white
                           px-5 py-2.5 text-sm font-medium text-slate-700
                           hover:bg-slate-100"
                    >
                        Cancel
                    </button>

                    <button
                        id="saveEmployeeButton"
                        type="submit"
                        class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5 text-sm
                           font-semibold text-white hover:bg-[var(--theme-secondary)]
                           disabled:opacity-60"
                    >
                        Save Employee
                    </button>
                </div>
            </form>
        </div>
    </div>


    {{-- =========================================================
         VIEW EMPLOYEE MODAL
    ========================================================= --}}

    <div
        id="employeeViewModal"
        class="fixed inset-0 z-[110] hidden items-center justify-center
           bg-slate-950/60 p-3 sm:p-5"
        role="dialog"
        aria-modal="true"
        aria-labelledby="employeeViewTitle"
        aria-hidden="true"
    >
        <div class="flex max-h-[92vh] w-full max-w-4xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div>
                    <h2 id="employeeViewTitle" class="text-lg font-semibold">
                        Employee Profile
                    </h2>
                    <p class="text-xs text-slate-200">
                        Personal and employment details
                    </p>
                </div>

                <button
                    id="closeEmployeeView"
                    type="button"
                    aria-label="Close employee profile"
                    class="rounded-lg p-2 hover:bg-white/10"
                >
                    <i data-lucide="x" class="h-5 w-5"></i>
                </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto p-5 sm:p-6">

                <div class="mb-6 flex flex-wrap items-center gap-5
                        rounded-xl bg-slate-50 p-4">

                    <img
                        id="viewEmployeePhoto"
                        class="hidden h-28 w-28 shrink-0 rounded-xl
                           border border-slate-200 object-cover"
                        alt="Employee photograph"
                    >

                    <div class="min-w-0">
                        <h3
                            id="viewEmployeeName"
                            class="text-xl font-bold text-[color:var(--theme-primary-ink)]"
                        ></h3>
                        <p
                            id="viewEmployeeNumber"
                            class="mt-1 text-sm text-slate-500"
                        ></p>
                        <p
                            id="viewEmployeeDepartment"
                            class="mt-1 text-sm text-[color:var(--theme-secondary-ink)]"
                        ></p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach([
                        'Sex' => 'viewEmployeeSex',
                        'Phone' => 'viewEmployeePhone',
                        'Email' => 'viewEmployeeEmail',
                        'Designation' => 'viewEmployeeDesignation',
                        'Job Type' => 'viewEmployeeJobType',
                        'Job Function' => 'viewEmployeeJobFunction',
                        'Branch' => 'viewEmployeeBranch',
                        'Employment Status' => 'viewEmployeeStatus',
                        'Hire Date' => 'viewEmployeeHireDate',
                        'Date of Birth' => 'viewEmployeeDob',
                        'Date of Marriage' => 'viewEmployeeMarriage',
                        'Blood Group' => 'viewEmployeeBlood',
                        'Address' => 'viewEmployeeAddress',
                    ] as $label => $id)
                        <div class="employee-detail">
                            <label>{{ $label }}</label>
                            <span id="{{ $id }}"></span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex shrink-0 justify-end border-t border-slate-100
                    bg-slate-50 p-4">
                <button
                    id="closeEmployeeViewFooter"
                    type="button"
                    class="rounded-lg bg-[var(--theme-primary)] px-5 py-2.5
                       text-sm font-semibold text-white hover:bg-[var(--theme-primary)]"
                >
                    Close
                </button>
            </div>
        </div>
    </div>


    {{-- =========================================================
         PAGE STYLES
    ========================================================= --}}

    <link
        rel="stylesheet"
        href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"
    >

    <style>
        .employee-section-title {
            margin-bottom: 16px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--theme-border);
            color:var(--theme-primary-ink);
            font-size: 14px;
            font-weight: 700;
        }

        .employee-label {
            display: block;
            margin-bottom: 6px;
            color:var(--theme-primary-ink);
            font-size: 13px;
            font-weight: 600;
        }

        .employee-input {
            display: block;
            width: 100%;
            min-height: 42px;
            padding: 10px 12px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            color:var(--theme-primary-ink);
            font-size: 13px;
            outline: none;
        }

        .employee-input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        .employee-field-error {
            margin-top: 4px;
            font-size: 12px;
            color:var(--theme-accent-ink);
        }

        .employee-photo-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border-radius: 8px;
            padding: 10px 15px;
            font-size: 13px;
            font-weight: 600;
        }

        .employee-detail {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid var(--theme-border);
            border-radius: 10px;
        }

        .employee-detail label {
            color:var(--theme-primary-ink);
            font-size: 11px;
            font-weight: 700;
        }

        .employee-detail span {
            color:var(--theme-primary-ink);
            font-size: 13px;
            font-weight: 500;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        #employeesTable {
            width: 100% !important;
        }

        #employeesTable thead th {
            padding: 13px 12px;
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        #employeesTable tbody td {
            padding: 12px;
            color:var(--theme-primary-ink);
            font-size: 13px;
            vertical-align: middle;
            white-space: nowrap;
        }

        #employeesTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #employeesTable_wrapper .dataTables_scroll {
            max-width: 100%;
        }

        #employeesTable_wrapper .dataTables_length,
        #employeesTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #employeesTable_wrapper .dataTables_filter input,
        #employeesTable_wrapper .dataTables_length select {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            padding: 8px 10px;
            background: white;
            font-size: 13px;
        }

        #employeesTable_wrapper .dataTables_info,
        #employeesTable_wrapper .dataTables_paginate {
            padding-top: 15px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #employeesTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            border-color: var(--theme-primary) !important;
            color: #fff !important;
            border-radius: 8px;
        }

        #employeeModal .select2-container {
            width: 100% !important;
        }

        #employeeModal .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #employeeModal .select2-selection__rendered {
            line-height: 40px !important;
            font-size: 13px;
        }

        #employeeModal .select2-selection__arrow {
            height: 40px !important;
        }

        @media (max-width: 767px) {
            #employeesTable_wrapper .dataTables_filter,
            #employeesTable_wrapper .dataTables_length {
                float: none;
                width: 100%;
                text-align: left;
            }

            #employeesTable_wrapper .dataTables_filter input {
                display: block;
                width: 100%;
                margin: 8px 0 0;
            }

            #employeesTable_wrapper .dataTables_info,
            #employeesTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    </style>


    {{-- =========================================================
         PAGE SCRIPTS
    ========================================================= --}}

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const lookupError = @json($lookupError);

            const indexUrl = @json(route('employees.index'));
            const storeUrl = @json(route('employees.store'));

            const updateUrlTemplate =
                @json(route('employees.update', ['employee' => '__ID__']));

            const statusUrlTemplate =
                @json(route('employees.status', ['employee' => '__ID__']));

            const form = document.getElementById('employeeForm');
            const modal = document.getElementById('employeeModal');
            const viewModal = document.getElementById('employeeViewModal');

            const saveButton = document.getElementById('saveEmployeeButton');
            const modalTitle = document.getElementById('employeeModalTitle');
            const feedback = document.getElementById('employeeFeedback');

            const photoInput = document.getElementById('employeePhoto');
            const photoPreview = document.getElementById('employeePhotoPreview');
            const photoFrame = document.getElementById('employeePhotoFrame');
            const clearPhotoButton = document.getElementById('removeEmployeePhoto');

            const cameraArea = document.getElementById('employeeCameraArea');
            const cameraVideo = document.getElementById('employeeCameraVideo');
            const cameraCanvas = document.getElementById('employeeCameraCanvas');

            const csrfToken =
                form.querySelector('input[name="_token"]').value;

            let saving = false;
            let lastFocusedElement = null;
            let previousViewFocus = null;

            let previewObjectUrl = null;
            let currentSavedPhotoUrl = null;
            let cameraStream = null;
            let cameraOpening = false;
            let cameraRequestId = 0;

            let currentPhotoRequest = 0;
            let viewPhotoRequest = 0;

            const selectIds = [
                'employeeSalutation',
                'employeeSex',
                'employeeMarital',
                'employeeNationality',
                'employeeBloodGroup',
                'employeeJobType',
                'employeeJobFunction',
                'employeeBranch',
                'employeeDepartment',
                'employeeDesignation',
                'employeeStatus',
            ];

            const fieldIds = {
                employee_no: 'employeeNo',
                salutation_id: 'employeeSalutation',
                first_name: 'employeeFirstName',
                middle_name: 'employeeMiddleName',
                last_name: 'employeeLastName',
                sex: 'employeeSex',
                date_of_birth: 'employeeDob',
                date_of_marriage: 'employeeMarriageDate',
                marital_status_id: 'employeeMarital',
                nationality_id: 'employeeNationality',
                blood_group: 'employeeBloodGroup',
                phone: 'employeePhone',
                email: 'employeeEmail',
                address: 'employeeAddress',
                job_type_id: 'employeeJobType',
                job_function_id: 'employeeJobFunction',
                branch_id: 'employeeBranch',
                department_id: 'employeeDepartment',
                designation_id: 'employeeDesignation',
                hire_date: 'employeeHireDate',
                employment_status: 'employeeStatus',
            };

            function escapeHtml(value) {
                return $('<div>').text(String(value ?? '')).html();
            }

            function routeUrl(template, id) {
                return template.replace('__ID__', encodeURIComponent(id));
            }

            function showMessage(message, success = true) {
                const safeText = String(
                    message || 'Unable to complete the operation.'
                );

                if (window.Swal) {
                    return window.Swal.fire({
                        icon: success ? 'success' : 'error',
                        title: success ? 'Success' : 'Unable to Continue',
                        text: safeText,
                        confirmButtonColor: 'var(--theme-primary)',
                    });
                }

                feedback.textContent = safeText;
                feedback.className = success
                    ? 'rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800'
                    : 'rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800';
            }

            function safeError(xhr, fallback) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const messages = Object.values(xhr.responseJSON.errors)
                        .flat()
                        .filter(value => typeof value === 'string');

                    return [...new Set(messages)].join('\n') ||
                        'Please correct the highlighted fields.';
                }

                if (xhr.status === 401 || xhr.status === 419) {
                    return 'Your session has expired. Please refresh and sign in again.';
                }

                if (xhr.status === 403) {
                    return 'You do not have permission to perform this action.';
                }

                if (xhr.status === 409) {
                    const allowedMessages = [
                        'This employee number already exists.',
                        'The selected employee information conflicts with related hospital records.',
                    ];

                    if (allowedMessages.includes(xhr.responseJSON?.message)) {
                        return xhr.responseJSON.message;
                    }
                }

                return fallback;
            }

            function clearErrors() {
                document.querySelectorAll('#employeeForm [data-error]')
                    .forEach(element => {
                        element.textContent = '';
                    });
            }

            function showValidation(errors) {
                Object.entries(errors).forEach(([field, messages]) => {
                    const target = document.querySelector(
                        `#employeeForm [data-error="${field}"]`
                    );

                    if (target && Array.isArray(messages)) {
                        target.textContent = String(messages[0] ?? '');
                    }
                });
            }

            /*
            |--------------------------------------------------------------------------
            | PHOTO PREVIEW
            |--------------------------------------------------------------------------
            |
            | No image, default avatar, placeholder or broken-image icon
            | is displayed when the photograph is absent.
            */

            function clearObjectPreview() {
                if (previewObjectUrl) {
                    URL.revokeObjectURL(previewObjectUrl);
                    previewObjectUrl = null;
                }
            }

            function updatePhotoPreview(url) {
                const requestId = ++currentPhotoRequest;

                photoPreview.onload = null;
                photoPreview.onerror = null;

                photoPreview.removeAttribute('src');
                photoPreview.classList.add('hidden');
                photoFrame.classList.add('hidden');
                clearPhotoButton.classList.add('hidden');

                if (!url) return;

                photoPreview.onload = function () {
                    if (requestId !== currentPhotoRequest) return;
                    photoFrame.classList.remove('hidden');
                    photoPreview.classList.remove('hidden');
                };

                photoPreview.onerror = function () {
                    if (requestId !== currentPhotoRequest) return;
                    photoPreview.classList.add('hidden');
                    photoFrame.classList.add('hidden');
                };

                photoPreview.src = url;

                // Only offer "Clear Selection" for a newly chosen photo.
                if (photoInput.files?.length) {
                    clearPhotoButton.classList.remove('hidden');
                }
            }

            /*
            |--------------------------------------------------------------------------
            | CAMERA
            |--------------------------------------------------------------------------
            */

            function stopEmployeeCamera() {
                ++cameraRequestId;

                if (cameraStream) {
                    cameraStream.getTracks().forEach(track => track.stop());
                    cameraStream = null;
                }

                cameraVideo.pause();
                cameraVideo.srcObject = null;
                cameraArea.classList.add('hidden');
            }

            async function openEmployeeCamera() {
                if (cameraOpening || cameraStream) return;

                if (!navigator.mediaDevices?.getUserMedia) {
                    showMessage(
                        'Camera is unavailable. Please use Upload Photo.',
                        false
                    );
                    return;
                }

                cameraOpening = true;
                const requestId = ++cameraRequestId;

                try {
                    const stream = await navigator.mediaDevices.getUserMedia({
                        video: { facingMode: 'user' },
                        audio: false,
                    });

                    if (requestId !== cameraRequestId ||
                        modal.classList.contains('hidden')) {
                        stream.getTracks().forEach(track => track.stop());
                        return;
                    }

                    cameraStream = stream;
                    cameraVideo.srcObject = stream;
                    cameraArea.classList.remove('hidden');

                    await cameraVideo.play();

                } catch (error) {
                    stopEmployeeCamera();

                    showMessage(
                        'Unable to access the camera. Check browser permissions or upload a photo.',
                        false
                    );
                } finally {
                    cameraOpening = false;
                }
            }

            async function takeEmployeePhoto() {
                if (!cameraStream ||
                    !cameraVideo.videoWidth ||
                    !cameraVideo.videoHeight) {
                    showMessage('Camera is not ready. Please try again.', false);
                    return;
                }

                const scale = Math.min(1, 960 / cameraVideo.videoWidth);

                cameraCanvas.width = Math.max(
                    1,
                    Math.round(cameraVideo.videoWidth * scale)
                );

                cameraCanvas.height = Math.max(
                    1,
                    Math.round(cameraVideo.videoHeight * scale)
                );

                const context = cameraCanvas.getContext('2d');

                if (!context) {
                    showMessage('Unable to capture the photograph.', false);
                    return;
                }

                context.drawImage(
                    cameraVideo,
                    0,
                    0,
                    cameraCanvas.width,
                    cameraCanvas.height
                );

                const blob = await new Promise(resolve => {
                    cameraCanvas.toBlob(resolve, 'image/jpeg', 0.85);
                });

                if (!blob) {
                    showMessage('Unable to capture the photograph.', false);
                    return;
                }

                if (blob.size > 2 * 1024 * 1024) {
                    showMessage('Captured photo exceeds 2 MB.', false);
                    return;
                }

                try {
                    const capturedFile = new File(
                        [blob],
                        'employee-' + Date.now() + '.jpg',
                        { type: 'image/jpeg' }
                    );

                    const transfer = new DataTransfer();
                    transfer.items.add(capturedFile);
                    photoInput.files = transfer.files;

                    clearObjectPreview();

                    previewObjectUrl = URL.createObjectURL(capturedFile);
                    updatePhotoPreview(previewObjectUrl);

                    stopEmployeeCamera();

                } catch (error) {
                    showMessage(
                        'Unable to prepare captured photo. Please use Upload Photo.',
                        false
                    );
                }
            }

            function clearEmployeePhotoSelection() {
                photoInput.value = '';
                clearObjectPreview();
                updatePhotoPreview(currentSavedPhotoUrl);
            }

            photoInput.addEventListener('change', function () {
                const file = this.files?.[0];

                if (!file) {
                    clearEmployeePhotoSelection();
                    return;
                }

                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    this.value = '';
                    clearEmployeePhotoSelection();
                    showMessage('Select a JPG, PNG or WebP image.', false);
                    return;
                }

                if (file.size > 2 * 1024 * 1024) {
                    this.value = '';
                    clearEmployeePhotoSelection();
                    showMessage('Photo must not exceed 2 MB.', false);
                    return;
                }

                stopEmployeeCamera();
                clearObjectPreview();

                previewObjectUrl = URL.createObjectURL(file);
                updatePhotoPreview(previewObjectUrl);
            });

            document.getElementById('uploadEmployeePhoto')
                .addEventListener('click', () => {
                    stopEmployeeCamera();
                    photoInput.click();
                });

            document.getElementById('captureEmployeePhoto')
                .addEventListener('click', openEmployeeCamera);

            document.getElementById('takeEmployeePhoto')
                .addEventListener('click', takeEmployeePhoto);

            document.getElementById('closeEmployeeCamera')
                .addEventListener('click', stopEmployeeCamera);

            clearPhotoButton.addEventListener(
                'click',
                clearEmployeePhotoSelection
            );

            /*
            |--------------------------------------------------------------------------
            | FORM MODAL
            |--------------------------------------------------------------------------
            */

            function resetForm() {
                stopEmployeeCamera();
                form.reset();
                clearErrors();
                clearObjectPreview();

                currentSavedPhotoUrl = null;

                document.getElementById('employeeId').value = '';
                updatePhotoPreview(null);

                selectIds.forEach(id => {
                    const value = id === 'employeeStatus' ? 'active' : '';
                    $('#' + id).val(value).trigger('change');
                });
            }

            function setModalOpen(open) {
                if (open) {
                    lastFocusedElement = document.activeElement;

                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    modal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';

                    setTimeout(() => {
                        document.getElementById('employeeNo').focus();
                    }, 0);
                } else {
                    stopEmployeeCamera();

                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    modal.setAttribute('aria-hidden', 'true');

                    document.body.style.overflow = '';
                    lastFocusedElement?.focus();
                }
            }

            /*
            |--------------------------------------------------------------------------
            | VIEW MODAL
            |--------------------------------------------------------------------------
            */

            function employeeText(id, value) {
                document.getElementById(id).textContent =
                    value === null || value === undefined || value === ''
                        ? '—'
                        : String(value);
            }

            function setEmployeeViewOpen(open) {
                if (open) {
                    previousViewFocus = document.activeElement;

                    viewModal.classList.remove('hidden');
                    viewModal.classList.add('flex');
                    viewModal.setAttribute('aria-hidden', 'false');

                    document.body.style.overflow = 'hidden';
                    document.getElementById('closeEmployeeView').focus();
                } else {
                    viewModal.classList.add('hidden');
                    viewModal.classList.remove('flex');
                    viewModal.setAttribute('aria-hidden', 'true');

                    document.body.style.overflow = '';
                    previousViewFocus?.focus();
                }
            }

            function openEmployeeView(row) {
                if (!row) return;

                const statusNames = {
                    active: 'Active',
                    pending_hr: 'Pending HR details', on_leave: 'On Leave',
                    suspended: 'Suspended',
                    terminated: 'Terminated',
                };

                const fields = {
                    viewEmployeeName: row.full_name,
                    viewEmployeeNumber: row.employee_no,
                    viewEmployeeDepartment: row.department_name,
                    viewEmployeeSex: row.sex,
                    viewEmployeePhone: row.phone,
                    viewEmployeeEmail: row.email,
                    viewEmployeeDesignation: row.designation_name,
                    viewEmployeeJobType: row.job_type_name,
                    viewEmployeeJobFunction: row.job_function_name,
                    viewEmployeeBranch: row.branch_name,
                    viewEmployeeStatus:
                        statusNames[row.employment_status] || '—',
                    viewEmployeeHireDate: row.hire_date,
                    viewEmployeeDob: row.date_of_birth,
                    viewEmployeeMarriage: row.date_of_marriage,
                    viewEmployeeBlood: row.blood_group,
                    viewEmployeeAddress: row.address,
                };

                Object.entries(fields).forEach(([id, value]) => {
                    employeeText(id, value);
                });

                const photo = document.getElementById('viewEmployeePhoto');
                const requestId = ++viewPhotoRequest;

                photo.onload = null;
                photo.onerror = null;
                photo.removeAttribute('src');
                photo.classList.add('hidden');

                if (row.photo_url) {
                    photo.onload = () => {
                        if (requestId === viewPhotoRequest) {
                            photo.classList.remove('hidden');
                        }
                    };

                    photo.onerror = () => {
                        if (requestId === viewPhotoRequest) {
                            photo.classList.add('hidden');
                        }
                    };

                    photo.src = row.photo_url;
                }

                setEmployeeViewOpen(true);
            }

            document.getElementById('closeEmployeeView')
                .addEventListener('click', () => setEmployeeViewOpen(false));

            document.getElementById('closeEmployeeViewFooter')
                .addEventListener('click', () => setEmployeeViewOpen(false));

            viewModal.addEventListener('click', event => {
                if (event.target === viewModal) {
                    setEmployeeViewOpen(false);
                }
            });

            viewModal.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    setEmployeeViewOpen(false);
                    return;
                }

                if (event.key === 'Tab') {
                    const buttons = Array.from(
                        viewModal.querySelectorAll('button:not([disabled])')
                    );

                    if (!buttons.length) return;

                    const first = buttons[0];
                    const last = buttons[buttons.length - 1];

                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey &&
                        document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });

            /*
            |--------------------------------------------------------------------------
            | SELECT2
            |--------------------------------------------------------------------------
            */

            selectIds.forEach(id => {
                $('#' + id).select2({
                    dropdownParent: $('#employeeModal'),
                    width: '100%',
                    placeholder: 'Select an option',
                    allowClear: true,
                });
            });

            /*
            |--------------------------------------------------------------------------
            | DATATABLES - SERVER-SIDE PAGINATION
            |--------------------------------------------------------------------------
            */

            const table = $('#employeesTable').DataTable({
                processing: true,
                serverSide: true,
                searching: true,
                ordering: true,
                paging: true,
                pageLength: 10,
                lengthMenu: [10, 25, 50, 100],
                order: [[1, 'asc']],
                autoWidth: false,
                scrollX: true,
                scrollCollapse: true,

                ajax: {
                    url: indexUrl,
                    type: 'GET',
                    error: function (xhr) {
                        showMessage(
                            safeError(xhr, 'Unable to load employees. Please try again.'),
                            false
                        );

                        $('#employeesTable_processing').hide();
                    },
                },

                columns: [
                    {
                        data: 'id',
                        width: '50px',
                    },
                    {
                        data: 'employee_no',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'full_name',
                        render: function (value, type, row) {
                            if (type !== 'display') {
                                return value || '';
                            }

                            // No image means no image and no default avatar.
                            const avatar = row.photo_url
                                ? `<img src="${escapeHtml(row.photo_url)}"
                                alt=""
                                class="h-9 w-9 rounded-full object-cover"
                                onerror="this.remove()">`
                                : '';

                            return `
                        <div class="flex items-center gap-3">
                            ${avatar}
                            <div class="min-w-[140px]">
                                <div class="font-semibold text-[color:var(--theme-primary-ink)]">
                                    ${escapeHtml(value)}
                                </div>
                                <div class="text-xs text-slate-500">
                                    ${escapeHtml(row.email || '')}
                                </div>
                            </div>
                        </div>
                    `;
                        },
                    },
                    {
                        data: 'sex',
                        render: function (value) {
                            const text = String(value || '');

                            return escapeHtml(
                                text.charAt(0).toUpperCase() + text.slice(1)
                            );
                        },
                    },
                    {
                        data: 'phone',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'department_name',
                        orderable: false,
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'designation_name',
                        orderable: false,
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: 'employment_status',
                        render: function (value) {
                            const labels = {
                                active: 'Active',
                                pending_hr: 'Pending HR details', on_leave: 'On Leave',
                                suspended: 'Suspended',
                                terminated: 'Terminated',
                            };

                            const colors = {
                                active: 'bg-emerald-50 text-emerald-700',
                                on_leave: 'bg-amber-50 text-amber-700',
                                suspended: 'bg-orange-50 text-orange-700',
                                terminated: 'bg-red-50 text-red-700',
                            };

                            return `
                        <span class="inline-flex rounded-full px-3 py-1
                                     text-xs font-semibold
                                     ${colors[value] || 'bg-slate-100 text-slate-700'}">
                            ${labels[value] || 'Unknown'}
                        </span>
                    `;
                        },
                    },
                    {
                        data: 'hire_date',
                        render: $.fn.dataTable.render.text(),
                    },
                    {
                        data: null,
                        width: '260px',
                        orderable: false,
                        searchable: false,

                        render: function (data, type, row) {
                            if (type !== 'display') return '';

                            const viewButton = `
                        <button
                            type="button"
                            data-action="view"
                            class="rounded-lg border border-sky-200
                                   bg-sky-50 px-3 py-2 text-xs
                                   font-semibold text-sky-700
                                   hover:bg-sky-100"
                        >
                            View
                        </button>
                    `;

                            const editButtons = canEdit && !lookupError
                                ? `
                            <button type="button" data-bio-employee="${Number(row.id)}" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold">Biometric Mapping</button>
                            <button type="button" data-action="edit"
                                    class="rounded-lg border border-slate-200
                                           px-3 py-2 text-xs font-semibold
                                           text-[color:var(--theme-primary-ink)] hover:bg-slate-50">
                                Edit
                            </button>

                            <button type="button" data-action="status"
                                    class="rounded-lg border border-slate-200
                                           px-3 py-2 text-xs font-semibold
                                           text-slate-700 hover:bg-slate-50">
                                Change Status
                            </button>
                        `
                                : '';

                            return `
                        <div class="flex items-center gap-2 whitespace-nowrap">
                            ${viewButton}
                            ${editButtons}
                        </div>
                    `;
                        },
                    },
                ],

                language: {
                    emptyTable: 'No employees found.',
                    zeroRecords: 'No matching employees found.',
                    processing: 'Loading employees...',
                },
            });

            /*
            |--------------------------------------------------------------------------
            | RESPONSIVE COLUMN ADJUSTMENT
            |--------------------------------------------------------------------------
            */

            let resizePending = false;

            function adjustColumns() {
                if (resizePending) return;

                resizePending = true;

                requestAnimationFrame(() => {
                    resizePending = false;
                    table.columns.adjust();
                });
            }

            window.addEventListener('resize', adjustColumns);

            const wrapper = document.querySelector('#employeesTable_wrapper');

            if (wrapper && window.ResizeObserver) {
                const observer = new ResizeObserver(adjustColumns);
                observer.observe(wrapper.parentElement);
            }

            /*
            |--------------------------------------------------------------------------
            | ADD AND EDIT
            |--------------------------------------------------------------------------
            */

            function openAddModal() {
                if (!canCreate || lookupError) return;

                resetForm();

                modalTitle.textContent = 'Add Employee';
                saveButton.textContent = 'Save Employee';

                setModalOpen(true);
            }

            function openEditModal(row) {
                if (!canEdit || lookupError || !row) return;

                resetForm();

                document.getElementById('employeeId').value = row.id;

                Object.entries(fieldIds).forEach(([field, id]) => {
                    const element = document.getElementById(id);

                    if (!element) return;

                    const value = row[field] ?? '';

                    if (selectIds.includes(id)) {
                        $('#' + id).val(String(value)).trigger('change');
                    } else {
                        element.value = value;
                    }
                });

                currentSavedPhotoUrl = row.photo_url || null;
                updatePhotoPreview(currentSavedPhotoUrl);

                modalTitle.textContent = 'Edit Employee';
                saveButton.textContent = 'Update Employee';

                setModalOpen(true);
            }

            document.getElementById('addEmployeeButton')
                ?.addEventListener('click', openAddModal);

            document.getElementById('closeEmployeeModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            document.getElementById('cancelEmployeeModal')
                .addEventListener('click', () => {
                    if (!saving) setModalOpen(false);
                });

            modal.addEventListener('click', event => {
                if (event.target === modal && !saving) {
                    setModalOpen(false);
                }
            });

            document.addEventListener('keydown', event => {
                if (modal.classList.contains('hidden')) return;

                if (event.key === 'Escape' && !saving) {
                    setModalOpen(false);
                }

                if (event.key === 'Tab') {
                    const focusable = Array.from(
                        modal.querySelectorAll(
                            'button:not([disabled]), input:not([disabled]), ' +
                            'textarea:not([disabled]), select:not([disabled]), ' +
                            '[tabindex="0"]'
                        )
                    ).filter(element => element.getClientRects().length > 0);

                    if (!focusable.length) return;

                    const first = focusable[0];
                    const last = focusable[focusable.length - 1];

                    if (event.shiftKey && document.activeElement === first) {
                        event.preventDefault();
                        last.focus();
                    } else if (!event.shiftKey &&
                        document.activeElement === last) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });

            /*
            |--------------------------------------------------------------------------
            | SAVE EMPLOYEE
            |--------------------------------------------------------------------------
            */

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving) return;

                const id = document.getElementById('employeeId').value;
                const isEdit = id !== '';

                const data = new FormData(form);

                if (isEdit) {
                    data.append('_method', 'PUT');
                }

                saving = true;
                saveButton.disabled = true;
                saveButton.textContent = 'Saving...';
                clearErrors();

                $.ajax({
                    url: isEdit ? routeUrl(updateUrlTemplate, id) : storeUrl,
                    type: 'POST',
                    data: data,
                    processData: false,
                    contentType: false,

                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },

                    success: function (response) {
                        setModalOpen(false);
                        clearObjectPreview();

                        table.ajax.reload(null, false);

                        showMessage(
                            response.message || 'Employee saved successfully.'
                        );
                    },

                    error: function (xhr) {
                        if (xhr.status === 422 && xhr.responseJSON?.errors) {
                            showValidation(xhr.responseJSON.errors);
                        }

                        showMessage(
                            safeError(
                                xhr,
                                'Unable to save employee information. Please try again.'
                            ),
                            false
                        );
                    },

                    complete: function () {
                        saving = false;
                        saveButton.disabled = false;
                        saveButton.textContent = isEdit
                            ? 'Update Employee'
                            : 'Save Employee';
                    },
                });
            });

            /*
            |--------------------------------------------------------------------------
            | ROW ACTIONS
            |--------------------------------------------------------------------------
            */

            $('#employeesTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const row = table.row($(this).closest('tr')).data();

                    if (!row) return;

                    const action = $(this).data('action');

                    if (action === 'view') {
                        openEmployeeView(row);
                        return;
                    }

                    if (action === 'edit') {
                        openEditModal(row);
                        return;
                    }

                    if (action !== 'status' || !canEdit) return;

                    if (!window.Swal) {
                        showMessage(
                            'Confirmation service is unavailable.',
                            false
                        );
                        return;
                    }

                    const options = {
                        active: 'Active',
                        pending_hr: 'Pending HR details', on_leave: 'On Leave',
                        suspended: 'Suspended',
                        terminated: 'Terminated',
                    };

                    const result = await Swal.fire({
                        title: 'Change Employment Status',
                        input: 'select',
                        inputOptions: options,
                        inputValue: row.employment_status,
                        inputPlaceholder: 'Select Status',
                        showCancelButton: true,
                        confirmButtonText: 'Continue',
                        confirmButtonColor: 'var(--theme-primary)',
                        inputValidator: value =>
                            !value ? 'Please select a status.' : undefined,
                    });

                    if (!result.isConfirmed ||
                        result.value === row.employment_status) {
                        return;
                    }

                    const confirmation = await Swal.fire({
                        title: 'Confirm Status Change',
                        text: 'Do you want to update this employee status?',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: 'Yes, Update',
                        confirmButtonColor: 'var(--theme-secondary)',
                    });

                    if (!confirmation.isConfirmed) return;

                    $.ajax({
                        url: routeUrl(statusUrlTemplate, row.id),
                        type: 'PATCH',

                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },

                        data: {
                            employment_status: result.value,
                        },

                        success: function (response) {
                            table.ajax.reload(null, false);

                            showMessage(
                                response.message ||
                                'Employment status updated.'
                            );
                        },

                        error: function (xhr) {
                            showMessage(
                                safeError(
                                    xhr,
                                    'Unable to update employee status.'
                                ),
                                false
                            );
                        },
                    });
                }
            );
        });
    </script>

@include('management.employees.biometric-mapping')
@endsection
