<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class DoctorController extends Controller
{
    private const SUBMENU_ROUTE = 'doctors.index';

    public function __construct(
        private readonly PermissionService $permissions
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax() || $request->expectsJson()) {
                return $this->denied();
            }

            abort(403, 'Access denied.');
        }

        if (!$request->ajax() && !$request->expectsJson()) {
            return view('doctors.index', [
                'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
                'canCreate' => $this->allowed($request, 'can_create'),
                'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }

        try {
            $query = Doctor::query()->with('employee.department');
            $total = Doctor::query()->count();

            foreach (['specialization', 'medical_license_no'] as $field) {
                $value = $this->searchTerm($request->input($field, ''));
                if ($value !== '') {
                    $query->where($field, 'like', "%{$value}%");
                }
            }

            $name = $this->searchTerm($request->input('employee_name', ''));
            $number = $this->searchTerm($request->input('employee_no', ''));
            if ($name !== '' || $number !== '' || $request->filled('department_id')) {
                $query->whereHas('employee', function (Builder $employee) use ($request, $name, $number) {
                    if ($name !== '') {
                        $employee->whereRaw("CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?", ["%{$name}%"]);
                    }
                    if ($number !== '') {
                        $employee->where('employee_no', 'like', "%{$number}%");
                    }
                    if ($request->filled('department_id')) {
                        $employee->where('department_id', (int) $request->input('department_id'));
                    }
                });
            }

            if (in_array((string) $request->input('is_active', ''), ['0', '1'], true)) {
                $query->where('is_active', (int) $request->input('is_active'));
            }

            $search = $this->searchTerm($request->input('search.value', ''));
            if ($search !== '') {
                $query->where(function (Builder $doctor) use ($search) {
                    $doctor->where('specialization', 'like', "%{$search}%")
                        ->orWhere('medical_license_no', 'like', "%{$search}%")
                        ->orWhereHas('employee', function (Builder $employee) use ($search) {
                            $employee->where('employee_no', 'like', "%{$search}%")
                                ->orWhereRaw("CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?", ["%{$search}%"]);
                        });
                });
            }

            $filtered = (clone $query)->count();
            $direction = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';
            $column = (int) $request->input('order.0.column', 0);
            if (in_array($column, [1, 2, 3], true)) {
                $employeeColumn = [1 => 'employee_no', 2 => 'first_name', 3 => 'department_id'][$column];
                if ($column === 3) {
                    $query->orderBy(Department::query()->select('name')
                        ->join('employees', 'employees.department_id', '=', 'departments.id')
                        ->whereColumn('employees.id', 'doctors.employee_id')->limit(1), $direction);
                } else {
                    $query->orderBy(Employee::query()->select($employeeColumn)
                        ->whereColumn('employees.id', 'doctors.employee_id')->limit(1), $direction);
                }
            } else {
                $columns = [0 => 'id', 4 => 'specialization', 5 => 'medical_license_no', 6 => 'consultation_fee', 7 => 'is_active'];
                $query->orderBy($columns[$column] ?? 'id', $direction);
            }

            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true) ? $length : 10;

            return response()->json([
                'draw' => max(0, (int) $request->input('draw', 0)),
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $query->orderBy('id')->skip(max(0, (int) $request->input('start', 0)))
                    ->take($length)->get()->map(fn (Doctor $doctor) => $this->doctorData($doctor)),
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request, 'load');
        }
    }

    public function eligibleEmployees(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            return $this->denied();
        }

        $validated = Validator::make($request->all(), [
            'doctor_id' => ['nullable', 'integer', 'exists:doctors,id'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        if ($validated->fails()) {
            return $this->invalid($validated->errors()->toArray());
        }

        try {
            $doctorId = $request->integer('doctor_id');
            $query = $this->eligibleEmployeeQuery()->where(function (Builder $employee) use ($doctorId) {
                $employee->whereDoesntHave('doctor');
                if ($doctorId) {
                    $employee->orWhereHas('doctor', fn (Builder $doctor) => $doctor->whereKey($doctorId));
                }
            });
            $search = $this->searchTerm($request->input('q', ''));
            if ($search !== '') {
                $query->where(function (Builder $employee) use ($search) {
                    $employee->where('employee_no', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT_WS(' ', first_name, middle_name, last_name) LIKE ?", ["%{$search}%"]);
                });
            }

            $employees = $query->with('department')->orderBy('first_name')
                ->orderBy('id')->paginate(25);

            return response()->json([
                'results' => $employees->getCollection()->map(fn (Employee $employee) => [
                    ...$this->employeeData($employee),
                    'text' => $employee->employee_no . ' — ' . $employee->full_name,
                ]),
                'pagination' => ['more' => $employees->hasMorePages()],
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request, 'load eligible employees');
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        return $this->save($request);
    }

    public function update(Request $request, Doctor $doctor): JsonResponse
    {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        return $this->save($request, $doctor);
    }

    private function save(Request $request, ?Doctor $doctor = null): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'medical_license_no' => ['nullable', 'string', 'max:100'],
            'specialization' => ['nullable', 'string', 'max:150'],
            'qualification' => ['nullable', 'string', 'max:150'],
            'consultation_fee' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
            'is_active' => ['required', 'boolean'],
        ], [
            'consultation_fee.regex' => 'Enter a nonnegative fee up to 9999999999.99 with at most two decimal places.',
        ]);
        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }

        try {
            $data = $validator->validated();
            $result = DB::transaction(function () use ($data, $doctor) {
                $current = $doctor ? Doctor::query()->lockForUpdate()->findOrFail($doctor->id) : null;
                $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
                $department = Department::query()->lockForUpdate()->find($employee->department_id);

                if (!$department || !$department->is_active || !$department->has_consultation
                    || $employee->employment_status !== 'active') {
                    throw ValidationException::withMessages([
                        'employee_id' => 'Select an active employee in an active consultation department.',
                    ]);
                }

                if (Doctor::query()->where('employee_id', $employee->id)
                    ->when($current, fn (Builder $query) => $query->where('id', '!=', $current->id))->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This employee already has a doctor profile.',
                        'errors' => ['employee_id' => ['This employee already has a doctor profile.']],
                    ], 409);
                }

                if ($current && $current->employee_id !== $employee->id && $this->hasConsultations($current)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'The linked employee cannot change after consultations have been recorded.',
                        'errors' => ['employee_id' => ['Keep the original employee for this doctor.']],
                    ], 409);
                }

                if ($current) {
                    $current->update($data);
                    return $current;
                }

                return Doctor::query()->create($data);
            }, 3);

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return response()->json([
                'success' => true,
                'message' => $doctor ? 'Doctor updated successfully.' : 'Doctor registered successfully.',
                'doctor_id' => $result->id,
            ], $doctor ? 200 : 201);
        } catch (ValidationException $e) {
            return $this->invalid($e->errors());
        } catch (Throwable $e) {
            return $this->failure($e, $request, $doctor ? 'update' : 'register');
        }
    }

    public function toggleStatus(Request $request, Doctor $doctor): JsonResponse
    {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            DB::transaction(function () use ($doctor) {
                $current = Doctor::query()->lockForUpdate()->findOrFail($doctor->id);
                if (!$current->is_active && !$this->eligibleEmployeeQuery()->whereKey($current->employee_id)->exists()) {
                    throw ValidationException::withMessages([
                        'employee_id' => 'Activate the employee and consultation department before activating this doctor.',
                    ]);
                }
                $current->is_active = !$current->is_active;
                $current->save();
            }, 3);

            return response()->json(['success' => true, 'message' => 'Doctor status updated successfully.']);
        } catch (ValidationException $e) {
            return $this->invalid($e->errors());
        } catch (Throwable $e) {
            return $this->failure($e, $request, 'change status');
        }
    }

    private function eligibleEmployeeQuery(): Builder
    {
        return Employee::query()->active()->whereHas('department', function (Builder $department) {
            $department->consultation();
        });
    }

    private function hasConsultations(Doctor $doctor): bool
    {
        return Schema::hasTable('consultations')
            && Schema::hasColumn('consultations', 'doctor_id')
            && DB::table('consultations')->where('doctor_id', $doctor->id)->exists();
    }

    private function employeeData(Employee $employee): array
    {
        $photo = $employee->photo;
        $photoUrl = $photo && preg_match('#^employees/[a-f0-9-]+\.(jpg|jpeg|png|webp)$#i', $photo)
            && is_file(public_path($photo)) ? asset($photo) : null;

        return [
            'id' => $employee->id,
            'employee_no' => $employee->employee_no,
            'full_name' => $employee->full_name,
            'department_id' => $employee->department_id,
            'department_name' => $employee->department?->name,
            'phone' => $employee->phone,
            'photo_url' => $photoUrl,
        ];
    }

    private function doctorData(Doctor $doctor): array
    {
        return [
            'id' => $doctor->id,
            'employee_id' => $doctor->employee_id,
            'employee' => $this->employeeData($doctor->employee),
            'medical_license_no' => $doctor->medical_license_no,
            'specialization' => $doctor->specialization,
            'qualification' => $doctor->qualification,
            'consultation_fee' => $doctor->consultation_fee,
            'follow_up_fee' => Doctor::FOLLOW_UP_FEE,
            'is_active' => $doctor->is_active,
            'created_at' => $doctor->created_at?->format('d M Y H:i'),
            'employee_locked' => $this->hasConsultations($doctor),
        ];
    }

    private function searchTerm(mixed $value): string
    {
        return is_scalar($value) ? addcslashes(mb_substr(trim((string) $value), 0, 150), '%_\\') : '';
    }

    private function allowed(Request $request, string $permission): bool
    {
        return $this->permissions->can($request->user(), self::SUBMENU_ROUTE, $permission);
    }

    private function denied(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'You do not have permission to perform this action.'], 403);
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $errors], 422);
    }

    private function failure(Throwable $e, Request $request, string $action): JsonResponse
    {
        if ($e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return response()->json(['success' => false, 'message' => 'This employee already has a doctor profile.'], 409);
        }

        Log::error('Doctor operation failed', [
            'action' => $action,
            'user_id' => $request->user()?->id,
            'exception' => $e,
        ]);

        return response()->json(['success' => false, 'message' => 'Unable to ' . $action . ' doctors. Please try again.'], 500);
    }
}
