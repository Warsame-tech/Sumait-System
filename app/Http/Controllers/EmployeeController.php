<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Permission;
use App\Models\Salutation;
use App\Models\MaritalStatus;
use App\Models\Country;
use App\Models\JobType;
use App\Models\JobFunction;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;

use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

use Throwable;

class EmployeeController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | EMPLOYEE LISTING
    |--------------------------------------------------------------------------
    |
    | - Group-based view permission
    | - Server-side DataTables pagination
    | - Server-side search and sorting
    | - Eager loading
    | - No photo and no default image when the file is absent
    |
    */

    public function index(Request $request): View|JsonResponse
    {
        $user = $request->user();

        if (!$user || !$user->isActive()) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        /*
        |--------------------------------------------------------------------------
        | LOAD BLADE AND REFERENCE DROPDOWNS
        |--------------------------------------------------------------------------
        */

        if (!$request->ajax()) {
            $lookups = [
                'salutations' => collect(),
                'maritalStatuses' => collect(),
                'nationalities' => collect(),
                'jobTypes' => collect(),
                'jobFunctions' => collect(),
                'branches' => collect(),
                'departments' => collect(),
                'designations' => collect(),
            ];

            $lookupError = false;

            try {
                $models = [
                    'salutations' => Salutation::class,
                    'maritalStatuses' => MaritalStatus::class,
                    'nationalities' => Country::class,
                    'jobTypes' => JobType::class,
                    'jobFunctions' => JobFunction::class,
                    'branches' => Branch::class,
                    'departments' => Department::class,
                    'designations' => Designation::class,
                ];

                foreach ($models as $key => $modelClass) {
                    $lookups[$key] = $modelClass::query()
                        ->orderBy('id')
                        ->limit(1000)
                        ->get()
                        ->map(function ($record) {
                            $label = $record->name
                                ?? $record->title
                                ?? $record->description
                                ?? $record->code
                                ?? ('Record ' . $record->id);

                            return [
                                'id' => $record->id,
                                'name' => (string) $label,
                            ];
                        })
                        ->sortBy('name')
                        ->values();
                }

            } catch (Throwable $e) {
                Log::error('Employee reference data failed', [
                    'user_id' => $user->id,
                    'exception' => $e,
                ]);

                $lookupError = true;
            }

            return view(
                'management.employees.index',
                array_merge($lookups, [
                    'canCreate' => $this->allowed(
                        $request,
                        'can_create'
                    ),
                    'canEdit' => $this->allowed(
                        $request,
                        'can_edit'
                    ),
                    'lookupError' => $lookupError,
                ])
            );
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES SERVER-SIDE REQUEST
        |--------------------------------------------------------------------------
        */

        try {
            $length = (int) $request->input('length', 10);

            $length = in_array(
                $length,
                [10, 25, 50, 100],
                true
            ) ? $length : 10;

            $start = max(
                0,
                (int) $request->input('start', 0)
            );

            $page = intdiv($start, $length) + 1;

            $draw = max(
                0,
                (int) $request->input('draw', 0)
            );

            $search = mb_substr(
                trim(
                    (string) $request->input(
                        'search.value',
                        ''
                    )
                ),
                0,
                100
            );

            /*
             * Only allow known database columns for sorting.
             * Never use an arbitrary column from the request.
             */

            $columns = [
                0 => 'employees.id',
                1 => 'employees.employee_no',
                2 => 'employees.first_name',
                3 => 'employees.sex',
                4 => 'employees.phone',
                5 => 'employees.department_id',
                6 => 'employees.designation_id',
                7 => 'employees.employment_status',
                8 => 'employees.hire_date',
            ];

            $orderIndex = (int) $request->input(
                'order.0.column',
                1
            );

            $orderColumn = $columns[$orderIndex]
                ?? 'employees.employee_no';

            $orderDirection = strtolower(
                (string) $request->input(
                    'order.0.dir',
                    'asc'
                )
            ) === 'desc' ? 'desc' : 'asc';

            $totalRecords = Employee::query()->count();

            $query = Employee::query()
                ->with([
                    'salutation',
                    'maritalStatus',
                    'nationality',
                    'jobType',
                    'jobFunction',
                    'branch',
                    'department',
                    'designation',
                ]);

            /*
             * Search on the database server.
             */

            if ($search !== '') {
                $term = addcslashes(
                    $search,
                    '%_\\'
                );

                $query->where(function ($q) use ($term) {
                    $q->where(
                        'employee_no',
                        'like',
                        "%{$term}%"
                    )
                        ->orWhere(
                            'first_name',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'middle_name',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'last_name',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'phone',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'email',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhere(
                            'employment_status',
                            'like',
                            "%{$term}%"
                        )
                        ->orWhereHas(
                            'department',
                            function ($department) use ($term) {
                                $department->where(
                                    'name',
                                    'like',
                                    "%{$term}%"
                                );
                            }
                        );
                });
            }

            /*
             * Laravel fetches only the requested page.
             */

            $employees = $query
                ->orderBy(
                    $orderColumn,
                    $orderDirection
                )
                ->orderBy('employees.id')
                ->paginate(
                    $length,
                    ['employees.*'],
                    'page',
                    $page
                );

            $rows = $employees->getCollection()
                ->map(function (Employee $employee) {
                    /*
                     * If the employee has no image or the
                     * physical file is missing, return null.
                     *
                     * No default photo is returned.
                     */
                    $photoUrl = $this->employeePhotoUrl(
                        $employee->photo
                    );

                    return [
                        'id' => $employee->id,

                        'employee_no' =>
                            $employee->employee_no,

                        'full_name' =>
                            $employee->full_name,

                        'first_name' =>
                            $employee->first_name,

                        'middle_name' =>
                            $employee->middle_name,

                        'last_name' =>
                            $employee->last_name,

                        'sex' =>
                            $employee->sex,

                        'phone' =>
                            $employee->phone,

                        'email' =>
                            $employee->email,

                        'address' =>
                            $employee->address,

                        'date_of_birth' =>
                            $employee->date_of_birth
                                ?->format('Y-m-d'),

                        'date_of_marriage' =>
                            $employee->date_of_marriage
                                ?->format('Y-m-d'),

                        'blood_group' =>
                            $employee->blood_group,

                        'hire_date' =>
                            $employee->hire_date
                                ?->format('Y-m-d'),

                        'employment_status' =>
                            $employee->employment_status,

                        /*
                         * Relationship IDs for Edit modal.
                         */

                        'salutation_id' =>
                            $employee->salutation_id,

                        'marital_status_id' =>
                            $employee->marital_status_id,

                        'nationality_id' =>
                            $employee->nationality_id,

                        'job_type_id' =>
                            $employee->job_type_id,

                        'job_function_id' =>
                            $employee->job_function_id,

                        'branch_id' =>
                            $employee->branch_id,

                        'department_id' =>
                            $employee->department_id,

                        'designation_id' =>
                            $employee->designation_id,

                        /*
                         * Relationship labels.
                         */

                        'department_name' =>
                            $employee->department?->name
                            ?? '—',

                        'designation_name' =>
                            $employee->designation?->name
                            ?? '—',

                        'branch_name' =>
                            $employee->branch?->name
                            ?? '—',

                        'job_type_name' =>
                            $employee->jobType?->name
                            ?? '—',

                        'job_function_name' =>
                            $employee->jobFunction?->name
                            ?? '—',

                        /*
                         * Null when image is absent.
                         */

                        'photo_url' => $photoUrl,
                    ];
                })
                ->values();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $totalRecords,
                'recordsFiltered' => $employees->total(),
                'data' => $rows,
            ]);

        } catch (Throwable $e) {
            Log::error('Employee listing failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => max(
                    0,
                    (int) $request->input('draw', 0)
                ),
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' =>
                    'Unable to load employees. Please try again.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | STORE EMPLOYEE
    |--------------------------------------------------------------------------
    */

    public function store(Request $request): JsonResponse
    {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        $data = $this->validateEmployee($request);

        if ($data instanceof JsonResponse) {
            return $data;
        }

        $newPhoto = null;

        try {
            /*
             * Never attempt to save an UploadedFile object
             * directly into the database photo column.
             */

            unset($data['photo']);

            /*
             * Photo is optional.
             * If no photo was submitted, employee is still saved.
             */

            if ($request->hasFile('photo')) {
                $newPhoto = $this->savePhoto(
                    $request->file('photo')
                );

                $data['photo'] = $newPhoto;
            }

            $employee = Employee::query()->create($data);

            return response()->json([
                'success' => true,
                'message' =>
                    'Employee added successfully.',
                'employee_id' => $employee->id,
            ], 201);

        } catch (Throwable $e) {
            /*
             * Clean up the newly uploaded photo
             * if employee creation failed.
             */

            if ($newPhoto !== null) {
                $this->deletePhoto($newPhoto);
            }

            return $this->operationFailure(
                $request,
                $e,
                'create'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | UPDATE EMPLOYEE
    |--------------------------------------------------------------------------
    */

    public function update(
        Request $request,
        Employee $employee
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        $data = $this->validateEmployee(
            $request,
            $employee
        );

        if ($data instanceof JsonResponse) {
            return $data;
        }

        $newPhoto = null;
        $oldPhoto = $employee->photo;

        try {
            unset($data['photo']);

            /*
             * If no new photo is submitted,
             * preserve the existing photograph.
             */

            if ($request->hasFile('photo')) {
                $newPhoto = $this->savePhoto(
                    $request->file('photo')
                );

                $data['photo'] = $newPhoto;
            }

            $employee->update($data);

        } catch (Throwable $e) {
            /*
             * Employee update failed.
             * Remove only the newly uploaded image.
             */

            if ($newPhoto !== null) {
                $this->deletePhoto($newPhoto);
            }

            return $this->operationFailure(
                $request,
                $e,
                'update',
                $employee->id
            );
        }

        /*
         * The database update succeeded.
         * Clean up the previous photo only when replaced.
         */

        if (
            $newPhoto !== null &&
            $oldPhoto !== null &&
            $oldPhoto !== $newPhoto
        ) {
            $this->deletePhoto($oldPhoto);
        }

        return response()->json([
            'success' => true,
            'message' =>
                'Employee updated successfully.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CHANGE EMPLOYMENT STATUS
    |--------------------------------------------------------------------------
    */

    public function changeStatus(
        Request $request,
        Employee $employee
    ): JsonResponse {
        if (!$request->user()?->isActive() ||
            !$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            $validator = Validator::make(
                $request->all(),
                [
                    'employment_status' => [
                        'required',
                        Rule::in([
                            'active',
                            'on_leave',
                            'pending_hr',
                            'suspended',
                            'terminated',
                        ]),
                    ],
                ]
            );

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Please select a valid employment status.',
                    'errors' =>
                        $validator->errors()->toArray(),
                ], 422);
            }

            if ($validator->validated()['employment_status'] !== 'pending_hr') {
                foreach (['sex', 'phone', 'job_type_id', 'job_function_id', 'branch_id', 'department_id', 'designation_id'] as $field) {
                    if (blank($employee->$field)) {
                        return response()->json(['success' => false, 'message' => 'Complete required HR details in Edit Employee before changing this status.'], 422);
                    }
                }
            }
            $employee->employment_status =
                $validator->validated()['employment_status'];

            $employee->save();

            return response()->json([
                'success' => true,
                'message' =>
                    'Employment status updated successfully.',
            ]);

        } catch (Throwable $e) {
            return $this->operationFailure(
                $request,
                $e,
                'change status',
                $employee->id
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE EMPLOYEE INFORMATION
    |--------------------------------------------------------------------------
    */

    private function validateEmployee(
        Request $request,
        ?Employee $employee = null
    ): array|JsonResponse {
        try {
            $input = $request->all();

            if (is_string($input['employee_no'] ?? null)) {
                $input['employee_no'] = strtoupper(
                    trim($input['employee_no'])
                );
            }

            $rules = [
                'employee_no' => [
                    'required',
                    'string',
                    'max:30',
                    'regex:/^[A-Z0-9_-]+$/',
                    Rule::unique(
                        'employees',
                        'employee_no'
                    )->ignore($employee?->id),
                ],

                'salutation_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('salutations', 'id'),
                ],

                'first_name' => [
                    'required',
                    'string',
                    'max:100',
                ],

                'middle_name' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'last_name' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'sex' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    Rule::in(['male', 'female']),
                ],

                'date_of_birth' => [
                    'nullable',
                    'date',
                    'before_or_equal:today',
                ],

                'date_of_marriage' => [
                    'nullable',
                    'date',
                    'before_or_equal:today',
                ],

                'marital_status_id' => [
                    'nullable',
                    'integer',
                    Rule::exists(
                        'marital_statuses',
                        'id'
                    ),
                ],

                'nationality_id' => [
                    'nullable',
                    'integer',
                    Rule::exists('countries', 'id'),
                ],

                'blood_group' => [
                    'nullable',
                    Rule::in([
                        'A+',
                        'A-',
                        'B+',
                        'B-',
                        'AB+',
                        'AB-',
                        'O+',
                        'O-',
                    ]),
                ],

                'phone' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'string',
                    'max:30',
                ],

                'email' => [
                    'nullable',
                    'email',
                    'max:150',
                ],

                'address' => [
                    'nullable',
                    'string',
                    'max:5000',
                ],

                'job_type_id' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'integer',
                    Rule::exists('job_types', 'id'),
                ],

                'job_function_id' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'integer',
                    Rule::exists(
                        'job_functions',
                        'id'
                    ),
                ],

                'branch_id' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'integer',
                    Rule::exists('branches', 'id'),
                ],

                'department_id' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'integer',
                    Rule::exists(
                        'departments',
                        'id'
                    ),
                ],

                'designation_id' => [
                    ($input['employment_status'] ?? '') === 'pending_hr' ? 'nullable' : 'required',
                    'integer',
                    Rule::exists(
                        'designations',
                        'id'
                    ),
                ],

                'hire_date' => [
                    'nullable',
                    'date',
                ],

                'employment_status' => [
                    'required',
                    Rule::in([
                        'active',
                        'on_leave',
                            'pending_hr',
                        'suspended',
                        'terminated',
                    ]),
                ],

                /*
                 * Upload and camera capture both arrive
                 * as a normal file named "photo".
                 */

                'photo' => [
                    'nullable',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:2048',
                ],
            ];

            $validator = Validator::make(
                $input,
                $rules,
                [
                    'employee_no.unique' =>
                        'This employee number already exists.',

                    'employee_no.regex' =>
                        'Employee number may contain letters, numbers, hyphens and underscores only.',

                    'first_name.required' =>
                        'First name is required.',

                    'sex.required' =>
                        'Please select the employee sex.',

                    'phone.required' =>
                        'Employee phone number is required.',

                    'photo.image' =>
                        'Please upload a valid employee image.',

                    'photo.mimes' =>
                        'Employee photo must be JPG, PNG or WebP.',

                    'photo.max' =>
                        'Employee photo must not exceed 2 MB.',
                ]
            );

            if ($validator->fails()) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Please correct the highlighted fields.',
                    'errors' =>
                        $validator->errors()->toArray(),
                ], 422);
            }

            return $validator->validated();

        } catch (Throwable $e) {
            Log::error('Employee validation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' =>
                    'Unable to validate employee information. Please try again.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE EMPLOYEE PHOTOGRAPH
    |--------------------------------------------------------------------------
    |
    | AGREED LOCATION:
    | public/employees/
    |
    | DATABASE PATH:
    | employees/unique-filename.jpg
    |
    | No storage:link required.
    |
    */

    private function savePhoto(
        UploadedFile $photo
    ): string {
        if (!$photo->isValid()) {
            throw new \RuntimeException(
                'Invalid employee image upload.'
            );
        }

        $directory = public_path('employees');

        if (!is_dir($directory)) {
            if (
                !mkdir($directory, 0755, true) &&
                !is_dir($directory)
            ) {
                throw new \RuntimeException(
                    'Unable to prepare employee image directory.'
                );
            }
        }

        /*
         * Use the MIME-based extension after
         * Laravel has validated the uploaded image.
         */

        $extension = strtolower(
            (string) $photo->extension()
        );

        if (!in_array(
            $extension,
            ['jpg', 'jpeg', 'png', 'webp'],
            true
        )) {
            throw new \RuntimeException(
                'Unsupported employee image format.'
            );
        }

        $filename = Str::uuid()->toString()
            . '.'
            . $extension;

        $photo->move(
            $directory,
            $filename
        );

        return 'employees/' . $filename;
    }

    /*
    |--------------------------------------------------------------------------
    | GET EMPLOYEE PHOTO URL
    |--------------------------------------------------------------------------
    |
    | No default image.
    | No broken image.
    | No image when the file is missing.
    |
    */

    private function employeePhotoUrl(
        ?string $path
    ): ?string {
        if (!$path) {
            return null;
        }

        /*
         * Only accept a known employee image path.
         * Never accept an arbitrary filesystem location.
         */

        if (!preg_match(
            '#^employees/[a-f0-9-]+\.(jpg|jpeg|png|webp)$#i',
            $path
        )) {
            return null;
        }

        if (!is_file(public_path($path))) {
            return null;
        }

        return asset($path);
    }

    /*
    |--------------------------------------------------------------------------
    | DELETE OLD EMPLOYEE PHOTOGRAPH
    |--------------------------------------------------------------------------
    |
    | Called only during cleanup or replacement.
    |
    */

    private function deletePhoto(
        ?string $path
    ): void {
        if (!$path) {
            return;
        }

        if (!preg_match(
            '#^employees/[a-f0-9-]+\.(jpg|jpeg|png|webp)$#i',
            $path
        )) {
            return;
        }

        try {
            $fullPath = public_path($path);

            if (is_file($fullPath)) {
                if (!unlink($fullPath)) {
                    Log::warning(
                        'Employee photo cleanup failed.',
                        ['path' => $path]
                    );
                }
            }

        } catch (Throwable $e) {
            Log::warning(
                'Employee photo cleanup failed.',
                [
                    'path' => $path,
                    'exception' => $e,
                ]
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | GROUP-BASED PERMISSION CHECK
    |--------------------------------------------------------------------------
    |
    | Sidebar visibility is not authorization.
    | Every operation checks permissions independently.
    |
    */

    private function allowed(
        Request $request,
        string $permission
    ): bool {
        if (!in_array(
            $permission,
            [
                'can_view',
                'can_create',
                'can_edit',
            ],
            true
        )) {
            return false;
        }

        $user = $request->user();

        if (
            !$user ||
            !$user->isActive() ||
            !$user->group_id
        ) {
            return false;
        }

        try {
            return Permission::query()
                ->where(
                    'group_id',
                    $user->group_id
                )
                ->where(
                    $permission,
                    true
                )
                ->whereHas(
                    'submenu',
                    function ($query) {
                        $query
                            ->where(
                                'route_name',
                                'employees.index'
                            )
                            ->where(
                                'is_active',
                                true
                            );
                    }
                )
                ->exists();

        } catch (Throwable $e) {
            Log::error('Employee permission check failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return false;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAFE ERROR HANDLING
    |--------------------------------------------------------------------------
    |
    | Show meaningful, safe messages.
    | Log technical details privately.
    |
    */

    private function operationFailure(
        Request $request,
        Throwable $e,
        string $action,
        ?int $employeeId = null
    ): JsonResponse {
        Log::error('Employee operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'employee_id' => $employeeId,
            'exception' => $e,
        ]);

        if ($e instanceof QueryException) {
            $mysqlCode = (int) (
                $e->errorInfo[1] ?? 0
            );

            if ($mysqlCode === 1062) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'This employee number already exists.',
                ], 409);
            }

            if (in_array(
                $mysqlCode,
                [1451, 1452],
                true
            )) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'The selected employee information conflicts with related hospital records.',
                ], 409);
            }
        }

        return response()->json([
            'success' => false,
            'message' =>
                'Unable to complete the employee operation. Please try again or contact the administrator.',
        ], 500);
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESS DENIED RESPONSE
    |--------------------------------------------------------------------------
    */

    private function denied(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' =>
                'You do not have permission to perform this action.',
        ], 403);
    }
}
