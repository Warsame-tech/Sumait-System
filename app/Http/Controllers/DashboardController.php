<?php

namespace App\Http\Controllers;

use App\Models\Dashboard;
use App\Models\User;
use App\Models\Employee;
use App\Models\Department;
use App\Models\Branch;
use App\Models\Group;
use App\Models\Doctor;
use App\Models\Consultation;
use App\Services\DashboardAccessService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View as ViewFacade;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardAccessService $dashboardAccess
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | COMMON DASHBOARD ENTRY
    |--------------------------------------------------------------------------
    */

    public function index(Request $request): RedirectResponse|View
    {
        $user = $request->user();

        if (!$this->dashboardAccess->isActiveUser($user)) {
            abort(403, 'Your account is not available.');
        }

        try {
            $dashboards = $this->assignedDashboards($user);

            $dashboard = $this->resolveActiveDashboard(
                $request,
                $dashboards
            );

            if (!$dashboard) {
                $request->session()->forget('active_dashboard_id');

                return view('dashboards.no-access', [
                    'user' => $user,
                    'activeDashboard' => null,
                    'availableDashboards' => $dashboards,
                    'message' =>
                        'No active dashboard has been assigned to your account. Please contact the administrator.',
                ]);
            }

            $request->session()->put(
                'active_dashboard_id',
                $dashboard->id
            );

            return redirect()->route($dashboard->route_name);

        } catch (HttpExceptionInterface $e) {
            throw $e;

        } catch (Throwable $e) {
            Log::error('Hospital ERP dashboard resolution failed', [
                'user_id' => $user->id,
                'exception' => $e,
            ]);

            return $this->unavailableResponse(
                $user,
                'Unable to load your dashboard. Please try again.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SHOW DASHBOARD
    |--------------------------------------------------------------------------
    */

    public function show(Request $request): View|RedirectResponse|\Illuminate\Http\Response
    {
        $user = $request->user();

        if (!$this->dashboardAccess->isActiveUser($user)) {
            abort(403, 'Your account is not available.');
        }

        try {
            $code = $request->route('dashboards');

            if (
                !is_string($code) ||
                !in_array(
                    $code,
                    DashboardAccessService::DASHBOARDS,
                    true
                )
            ) {
                abort(404, 'Dashboard not found.');
            }

            $dashboard = $this->dashboardAccess
                ->findAssigned($user, $code);

            if (!$dashboard) {
                Log::warning('Unauthorized dashboard access attempt', [
                    'user_id' => $user->id,
                    'dashboard_code' => $code,
                    'route' => $request->route()?->getName(),
                ]);

                abort(
                    403,
                    'You are not authorized to access this dashboard.'
                );
            }

            $expectedRoute = $this->dashboardAccess->routeName($code);
            $currentRoute = $request->route()?->getName();

            if (
                !$expectedRoute ||
                $dashboard->route_name !== $expectedRoute ||
                ($currentRoute !== $expectedRoute && !($code === 'doctor' && in_array($currentRoute,['doctor.visits.total','doctor.visits.pending','doctor.visits.finalized','doctor.visits.in_progress'],true))) ||
                !Route::has($expectedRoute)
            ) {
                abort(404, 'Dashboard route is unavailable.');
            }

            $viewName = 'dashboards.' . $code;

            if (!ViewFacade::exists($viewName)) {
                Log::warning('Hospital ERP dashboard view missing', [
                    'dashboard_code' => $code,
                    'view' => $viewName,
                ]);

                $viewName = 'dashboards.unavailable';
            }

            $doctor = null;

            if ($code === 'doctor') {
                $doctor = $this->authenticatedDoctor($user);
            }

            $request->session()->put(
                'active_dashboard_id',
                $dashboard->id
            );

            /*
            |--------------------------------------------------------------------------
            | PRESERVE SHARED DASHBOARD DATA
            |--------------------------------------------------------------------------
            */

            $data = [
                'selectedCategory' => $code === 'doctor' ? ($request->route('category') ?? 'total') : 'total',
                'user' => $user,
                'activeDashboard' => $dashboard,
                'dashboards' => $dashboard,
                'availableDashboards' =>
                    $this->assignedDashboards($user),
                'dashboardError' =>
                    $viewName === 'dashboards.unavailable',
                'statistics' => [],
                'recentEmployees' => collect(),
                'showAdministration' => false,
            ];

            /*
            |--------------------------------------------------------------------------
            | EXISTING ADMINISTRATION DASHBOARD
            |--------------------------------------------------------------------------
            */

            if ($code === 'administration') {
                $filters = $request->validate(['month'=>'nullable|integer|between:1,12', 'year'=>'nullable|integer|between:1900,2100']);
                $current = now(config('app.timezone'));
                $selectedYear = (int)($filters['year'] ?? $current->year);
                $selectedMonth = (int)($filters['month'] ?? $current->month);
                if ($selectedYear > $current->year || ($selectedYear === $current->year && $selectedMonth > $current->month)) {
                    return redirect()->route('dashboards.administration', ['year'=>$current->year, 'month'=>$current->month]);
                }
                $data['overview'] = app(\App\Services\AdministrationDashboardService::class)->build(
                    $user, $selectedYear, $selectedMonth);
                $user->loadMissing(['group', 'employee']);

                $canViewAdministration =
                    $user->group?->name === 'Super Administrator';

                $data['showAdministration'] =
                    $canViewAdministration;

                if (
                    $canViewAdministration &&
                    $viewName === 'dashboards.administration'
                ) {
                    $data['statistics'] =
                        $this->administrationStatistics();

                    $data['recentEmployees'] =
                        $this->recentEmployees();
                }
            }

            /*
            |--------------------------------------------------------------------------
            | DOCTOR DASHBOARD — SELECTED DATE
            |--------------------------------------------------------------------------
            */

            if (
                $code === 'doctor' &&
                $viewName === 'dashboards.doctor'
            ) {
                $selectedDate = $this->selectedDoctorDate(
                    $request
                );

                $data['doctor'] = $doctor;
                $data['viewAsDoctors'] = $user->isSuperAdmin() && !$user->employee_id ? Doctor::selectable()->with('employee')->get()->sortBy(fn ($d) => $d->employee?->full_name)->values() : null;
                $data['selectedDate'] = $selectedDate;
                $data['doctorStatistics'] =
                    $this->doctorStatistics(
                        $doctor,
                        $selectedDate
                    );

                // Admitted patients under this doctor, for the Service Request window (only where the inpatient module is installed).
                $data['inpatients'] = !\Illuminate\Support\Facades\Schema::hasTable('nursing_service_items') ? collect()
                    : app(\App\Services\Clinical\DoctorInpatientAccess::class)->admissions($doctor)
                    ->with(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed'])
                    ->withCount(['serviceItems as awaiting_count' => fn ($q) => $q->where('nursing_service_items.status', 'requested')
                        ->where('nursing_service_requests.doctor_id', $doctor->id)])
                    ->latest('admission_date')->limit(100)->get();
                $data['stores'] = $data['inpatients']->isEmpty() ? collect() : app(\App\Services\Clinical\ClinicalCatalog::class)->stores($user);
                // Transfer Patient / Transfer Doctor follow the Inpatient → Current Inpatients edit permission, as for nurses.
                $data['inpatientTransfer'] = app(\App\Services\PermissionService::class)->can($user, 'inpatient.current.index', 'can_edit');
            }

            if ($code === 'administration') {
                return response()->view($viewName, $data)->header('Cache-Control', 'no-store, private, max-age=0')
                    ->header('Pragma', 'no-cache')->header('Expires', '0');
            }
            return view($viewName, $data);

        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (HttpExceptionInterface $e) {
            throw $e;

        } catch (Throwable $e) {
            Log::error('Hospital ERP dashboard display failed', [
                'user_id' => $user->id,
                'route_name' => $request->route()?->getName(),
                'exception' => $e,
            ]);

            return $this->unavailableResponse(
                $user,
                'The requested dashboard is temporarily unavailable.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RESOLVE AUTHENTICATED DOCTOR
    |--------------------------------------------------------------------------
    */

    private function authenticatedDoctor(User $user): Doctor
    {
        // A Super Administrator without a doctor profile views the dashboard as a chosen doctor.
        if ($user->isSuperAdmin() && !$user->employee_id) {
            return app(\App\Services\Clinical\DoctorInpatientAccess::class)->adminDoctor(request()->integer('view_doctor') ?: null);
        }

        $user->loadMissing('employee');

        if (!$user->employee) {
            abort(
                403,
                'No employee profile is linked to your account.'
            );
        }

        $doctor = Doctor::query()
            ->selectable()
            ->where('employee_id', $user->employee->id)
            ->with(['employee.department', 'employee.designation'])
            ->first();

        if (!$doctor) {
            abort(
                403,
                'Your account is not linked to an active consultation doctor.'
            );
        }

        return $doctor;
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE SELECTED DATE
    |--------------------------------------------------------------------------
    */

    private function selectedDoctorDate(Request $request): string
    {
        $date = $request->query('date');

        if (!$request->query->has('date')) {
            return today(config('app.timezone'))->toDateString();
        }

        if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            abort(422, 'Please select a valid date in YYYY-MM-DD format.');
        }

        $parsed = \DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $date
        );

        if (
            !$parsed ||
            $parsed->format('Y-m-d') !== $date
        ) {
            abort(422, 'Please select a valid date.');
        }

        return $date;
    }

    /*
    |--------------------------------------------------------------------------
    | DOCTOR STATISTICS FOR SELECTED DATE
    |--------------------------------------------------------------------------
    |
    | Total and chart exclude cancelled consultations.
    | Pending includes pending and waiting.
    | Finalized corresponds to completed.
    */

    private function doctorStatistics(
        Doctor $doctor,
        string $date
    ): array {
        $start = Carbon::parse($date, config('app.timezone'))->startOfDay();
        $end = $start->copy()->addDay();

        $counts = Consultation::query()
            ->where('doctor_id', $doctor->id)
            ->where('consultation_date', '>=', $start)
            ->where('consultation_date', '<', $end)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pending = (int) ($counts['pending'] ?? 0)
            + (int) ($counts['waiting'] ?? 0);

        $inProgress = (int) ($counts['in_progress'] ?? 0);
        $finalized = (int) ($counts['completed'] ?? 0);
        $cancelled = (int) ($counts['cancelled'] ?? 0);

        return [
            'total' => $pending + $inProgress + $finalized,
            'pending' => $pending,
            'in_progress' => $inProgress,
            'finalized' => $finalized,
            'cancelled' => $cancelled,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | DOCTOR QUEUE — DATE FILTERED SERVER-SIDE DATATABLE
    |--------------------------------------------------------------------------
    */

    public function doctorQueue(Request $request): JsonResponse
    {
        $user = $request->user();

        if (
            !$this->dashboardAccess->isActiveUser($user) ||
            !$this->dashboardAccess->canAccess($user, 'doctor')
        ) {
            abort(
                403,
                'You cannot access the Doctor Consultation Queue.'
            );
        }

        $doctor = $this->authenticatedDoctor($user);
        $draw = max(0, (int) $request->input('draw', 0));

        try {
            $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
                'draw' => ['sometimes', 'integer', 'min:0'],
                'start' => ['sometimes', 'integer', 'min:0'],
                'length' => ['sometimes', 'integer', 'in:10,25,50,100'],
                'category' => ['sometimes', 'string', 'in:total,pending,finalized,in_progress'],
                'search' => ['sometimes', 'array'],
                'search.value' => ['nullable', 'string', 'max:100'],
            ]);
            if ($validator->fails()) {
                abort(422, $validator->errors()->first());
            }
            $date = $this->selectedDoctorDate($request);

            $startDate = Carbon::parse($date, config('app.timezone'))->startOfDay();
            $endDate = $startDate->copy()->addDay();

            $start = max(0, (int) $request->input('start', 0));
            $length = (int) $request->input('length', 10);

            if (!in_array($length, [10, 25, 50, 100], true)) {
                $length = 10;
            }

            /*
            |--------------------------------------------------------------------------
            | ALWAYS SCOPE DATA TO THE LOGGED-IN DOCTOR
            |--------------------------------------------------------------------------
            */

            $base = Consultation::query()
                ->where('doctor_id', $doctor->id)
                ->where('consultation_date', '>=', $startDate)
                ->where('consultation_date', '<', $endDate)
                ->whereIn('status', ['pending', 'waiting', 'in_progress', 'completed']);

            $recordsTotal = (clone $base)->count();

            $query = clone $base;

            /*
            |--------------------------------------------------------------------------
            | QUEUE CATEGORY FILTER
            |--------------------------------------------------------------------------
            */

            $category = (string) $request->input(
                'category',
                'total'
            );

            switch ($category) {
                case 'pending':
                    $query->whereIn(
                        'status',
                        ['pending', 'waiting']
                    );
                    break;

                case 'finalized':
                    $query->where('status', 'completed');
                    break;

                case 'in_progress':
                    $query->where('status', 'in_progress');
                    break;

                case 'total':
                    break;

                default:
                    abort(422, 'Invalid consultation category.');
            }

            /*
            |--------------------------------------------------------------------------
            | PATIENT / CONSULTATION SEARCH
            |--------------------------------------------------------------------------
            */

            $search = mb_substr(
                trim(
                    (string) $request->input('search.value', '')
                ),
                0,
                100
            );

            if ($search !== '') {
                $term = addcslashes($search, '%_\\');

                $query->where(function ($q) use ($term, $search) {
                    $q->where(
                        'consultation_no',
                        'like',
                        "%{$term}%"
                    )->orWhereHas(
                        'patient',
                        function ($patient) use ($term, $search) {
                            $patient->where('uhid', 'like', "%{$term}%")
                                ->orWhere(function ($name) use ($search) {
                                    foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                                        $word = addcslashes($word, '%_\\');
                                        $name->where(function ($part) use ($word) {
                                            $part->where('first_name', 'like', "%{$word}%")
                                                ->orWhere('middle_name', 'like', "%{$word}%")
                                                ->orWhere('last_name', 'like', "%{$word}%");
                                        });
                                    }
                                });
                        }
                    );
                });
            }

            $recordsFiltered = (clone $query)->count();

            /*
            |--------------------------------------------------------------------------
            | ORDER BY TIME, NEWEST FIRST
            |--------------------------------------------------------------------------
            */

            $records = $query
                ->select(['id', 'patient_id', 'consultation_no', 'consultation_date', 'visit_type', 'status'])
                ->with('patient:id,uhid,first_name,middle_name,last_name,date_of_birth,gender')
                ->orderByDesc('consultation_date')
                ->orderByDesc('id')
                ->skip($start)
                ->take($length)
                ->get();

            $rows = $records->map(
                function (Consultation $consultation) {
                    $patient = $consultation->patient;

                    return [
                        'id' => $consultation->id,
                        'consultation_no' =>
                            $consultation->consultation_no,
                        'uhid' => $patient?->uhid ?? '',
                        'patient_name' =>
                            $patient?->full_name ?? '',
                        'age' => $patient?->age_display ?? '',
                        'gender' => $patient?->gender ?? '',
                        'visit_type' =>
                            $consultation->visit_type,
                        'consultation_date' =>
                            $consultation->consultation_date
                                ?->format('Y-m-d H:i:s'),
                        'status' => $consultation->status,
                    ];
                }
            )->values()->all();

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $rows,
                'date' => $date,
                'statistics' => $this->doctorStatistics($doctor, $date),
            ]);

        } catch (HttpExceptionInterface $e) {
            throw $e;

        } catch (Throwable $e) {
            Log::error('Doctor consultation queue failed', [
                'user_id' => $user->id,
                'doctor_id' => $doctor->id,
                'exception' => $e,
            ]);

            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
                'message' => 'Unable to load consultations.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | EXISTING ASSIGNED DASHBOARD LOGIC
    |--------------------------------------------------------------------------
    */

    private function assignedDashboards(User $user): Collection
    {
        return $this->dashboardAccess
            ->assignedDashboards($user)
            ->filter(function ($dashboard) {
                $code = $this->dashboardAccess
                    ->dashboardCode($dashboard);

                if (!$code) {
                    return false;
                }

                $route = $this->dashboardAccess
                    ->routeName($code);

                return $route !== null
                    && $dashboard->route_name === $route
                    && Route::has($route);
            })
            ->sort(function ($a, $b) {
                $aOrder = (int) (
                    $a->sort_order ?? PHP_INT_MAX
                );

                $bOrder = (int) (
                    $b->sort_order ?? PHP_INT_MAX
                );

                if ($aOrder !== $bOrder) {
                    return $aOrder <=> $bOrder;
                }

                return strcmp(
                    (string) $a->name,
                    (string) $b->name
                );
            })
            ->values();
    }

    private function resolveActiveDashboard(
        Request $request,
        Collection $dashboards
    ): ?Dashboard {
        if ($dashboards->isEmpty()) {
            return null;
        }

        $selectedId = $request->session()->get(
            'active_dashboard_id'
        );

        if ($selectedId !== null) {
            $selected = $dashboards->firstWhere(
                'id',
                (int) $selectedId
            );

            if ($selected) {
                return $selected;
            }
        }

        $default = $dashboards->first(
            fn (Dashboard $dashboard): bool =>
            (bool) ($dashboard->pivot?->is_default ?? false)
        );

        return $default ?: $dashboards->first();
    }

    /*
    |--------------------------------------------------------------------------
    | EXISTING ADMINISTRATION STATISTICS
    |--------------------------------------------------------------------------
    */

    private function administrationStatistics(): array
    {
        return [
            'total_employees' => Employee::count(),

            'active_employees' =>
                Employee::where(
                    'employment_status',
                    'active'
                )->count(),

            'total_departments' => Department::count(),

            'active_departments' =>
                Department::where(
                    'is_active',
                    true
                )->count(),

            'total_branches' => Branch::count(),

            'total_users' => User::count(),

            'active_users' =>
                User::where('is_active', true)->count(),

            'total_groups' => Group::count(),
        ];
    }

    private function recentEmployees(): Collection
    {
        return Employee::query()
            ->with([
                'department',
                'branch',
                'designation',
            ])
            ->latest()
            ->limit(5)
            ->get();
    }

    /*
    |--------------------------------------------------------------------------
    | FRIENDLY DASHBOARD ERROR RESPONSE
    |--------------------------------------------------------------------------
    */

    private function unavailableResponse(
        User $user,
        string $message
    ): View {
        return view('dashboards.unavailable', [
            'user' => $user,
            'message' => $message,
            'dashboardError' => true,
            'activeDashboard' => null,
            'availableDashboards' => collect(),
        ]);
    }
}
