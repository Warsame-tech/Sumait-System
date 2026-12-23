<?php

namespace App\Http\Controllers;

use App\Models\{DiagnosticGroup, DiagnosticTemplate, DiagnosticTest};
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Log, Validator};
use Illuminate\Validation\{Rule, ValidationException};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class DiagnosticTestController extends Controller
{
    private const ROUTE = 'diagnostic-tests.index';
    private const SEARCH = ['service_code', 'test_name'];
    private const ORDER = [0 => 'id', 1 => 'service_code', 2 => 'test_name', 3 => 'diagnostic_group_id', 4 => 'diagnostic_template_id', 5 => 'standard_price', 6 => 'doctor_required', 7 => 'is_active'];

    public function __construct(private readonly PermissionService $permissions) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            if (!$request->ajax() && !$request->expectsJson()) {
                return view('diagnostic-tests.index', [
                    'canCreate' => $this->allowed($request, 'can_create'),
                    'canEdit' => $this->allowed($request, 'can_edit'),
                ]);
            }
            $data = Validator::make($request->all(), [
                'draw' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
                'start' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
                'length' => ['sometimes', 'integer', 'in:10,25,50,100'],
                'search.value' => ['nullable', 'string', 'max:150'],
                'is_active' => ['nullable', 'boolean'],
                'diagnostic_group_id' => ['nullable', 'integer', 'exists:diagnostic_groups,id'],
                'test_name' => ['nullable', 'string', 'max:200'],
                'service_code' => ['nullable', 'string', 'max:50'],
                'modality' => ['nullable', 'string', 'max:30'],
                'order.0.column' => ['sometimes', 'integer', 'min:0', 'max:20'],
                'order.0.dir' => ['sometimes', 'in:asc,desc'],
            ])->validate();
            $query = DiagnosticTest::query()->with(['group:id,group_code,group_name,is_active', 'template:id,template_code,template_name,is_active']);
            $total = DiagnosticTest::query()->count();
            if (isset($data['is_active'])) $query->where('is_active', $data['is_active']);
            $term = trim($data['search']['value'] ?? '');
            if ($term !== '') {
                $query->where(function (Builder $query) use ($term) {
                    foreach (self::SEARCH as $field) $query->orWhere($field, 'like', '%'.$term.'%');
                });
            }
            if (!empty($data['diagnostic_group_id'])) $query->where('diagnostic_group_id', $data['diagnostic_group_id']);
            foreach (['test_name', 'service_code'] as $field) if (!empty($data[$field])) $query->where($field, 'like', '%'.$data[$field].'%');
            if (!empty($data['modality'])) $query->whereHas('template', fn (Builder $query) => $query->where('modality', $data['modality']));
            $filtered = (clone $query)->count();
            $column = self::ORDER[$data['order'][0]['column'] ?? 0] ?? 'id';
            $direction = $data['order'][0]['dir'] ?? 'desc';
            if ($column === 'diagnostic_group_id') $query->orderBy(DiagnosticGroup::select('group_name')->whereColumn('diagnostic_groups.id', 'diagnostic_tests.diagnostic_group_id')->limit(1), $direction);
            elseif ($column === 'diagnostic_template_id') $query->orderBy(DiagnosticTemplate::select('template_name')->whereColumn('diagnostic_templates.id', 'diagnostic_tests.diagnostic_template_id')->limit(1), $direction);
            else $query->orderBy($column, $direction);
            $rows = $query->orderBy('id')->skip($data['start'] ?? 0)->take($data['length'] ?? 10)->get();
            return response()->json(['draw' => $data['draw'] ?? 0, 'recordsTotal' => $total,
                'recordsFiltered' => $filtered, 'data' => $rows]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_create'), 403);
        return $this->save($request);
    }

    public function update(Request $request, DiagnosticTest $diagnosticTest): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        return $this->save($request, $diagnosticTest);
    }

    private function save(Request $request, ?DiagnosticTest $record = null): JsonResponse
    {
        try {
            $input = array_replace(['doctor_amount' => '0.00', 'doctor_amount_percent' => '0.00'], $request->all());
            foreach (['doctor_amount', 'doctor_amount_percent'] as $field) {
                if ($input[$field] === null || $input[$field] === '') $input[$field] = '0.00';
            }
            foreach ($input as $key => $value) if (is_string($value)) $input[$key] = trim($value);
            if (isset($input['service_code']) && is_string($input['service_code'])) $input['service_code'] = mb_strtoupper($input['service_code']);
            $data = Validator::make($input, [
                'diagnostic_group_id' => ['required', 'integer', 'exists:diagnostic_groups,id'],
                'test_name' => ['required', 'string', 'max:200'],
                'service_code' => ['required', 'string', 'max:50', Rule::unique('diagnostic_tests')->ignore($record?->id)],
                'diagnostic_template_id' => ['nullable', 'integer', 'exists:diagnostic_templates,id'],
                'sort_order' => ['required', 'integer', 'min:0', 'max:4294967295'],
                'standard_price' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
                'doctor_amount' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/D'],
                'doctor_amount_percent' => ['required', 'numeric', 'between:0,100', 'regex:/^\d{1,3}(\.\d{1,2})?$/D'],
                'is_supplementary' => ['required', 'boolean'], 'doctor_required' => ['required', 'boolean'],
                'is_confidential' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
                'gender' => ['required', Rule::in(['all', 'male', 'female'])],
                'sac_code' => ['nullable', 'string', 'max:50'], 'third_party_code' => ['nullable', 'string', 'max:50'],
            ])->validate();
            $saved = DB::transaction(function () use ($data, $record) {
                $current = $record ? DiagnosticTest::query()->lockForUpdate()->findOrFail($record->id) : null;
                $group = DiagnosticGroup::query()->lockForUpdate()->findOrFail($data['diagnostic_group_id']);
                if (!$group->is_active && (!$current || $current->diagnostic_group_id !== $group->id)) {
                    throw ValidationException::withMessages(['diagnostic_group_id' => 'Select an active diagnostic group for a new assignment.']);
                }
                if (!empty($data['diagnostic_template_id'])) {
                    $template = DiagnosticTemplate::query()->lockForUpdate()->findOrFail($data['diagnostic_template_id']);
                    if (!$template->is_active && (!$current || $current->diagnostic_template_id !== $template->id)) {
                        throw ValidationException::withMessages(['diagnostic_template_id' => 'Select an active reporting template for a new assignment.']);
                    }
                }
                if ((float) $data['doctor_amount'] > 0 && (float) $data['doctor_amount_percent'] > 0) {
                    throw ValidationException::withMessages(['doctor_amount_percent' => 'Use either a fixed doctor amount or a percentage, not both.']);
                }
                if ($current) { $current->update($data); return $current; }
                return DiagnosticTest::query()->create($data);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Diagnostic test '.($record ? 'updated' : 'created').' successfully.', 'id' => $saved->id], $record ? 200 : 201);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function toggleStatus(Request $request, DiagnosticTest $diagnosticTest): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        try {
            DB::transaction(function () use ($diagnosticTest) {
                $current = DiagnosticTest::query()->lockForUpdate()->findOrFail($diagnosticTest->id);
                // References are preserved on deactivation, including already-inactive parents.
                $current->update(['is_active' => !$current->is_active]);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Diagnostic test status updated successfully.']);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function lookups(Request $request, string $type): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        abort_unless(in_array($type, ['groups', 'templates'], true), 404);
        try {
            $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:150'], 'include_inactive' => ['nullable', 'boolean'],
                'page' => ['nullable', 'integer', 'min:1', 'max:100000'], 'test_id' => ['nullable', 'integer', 'exists:diagnostic_tests,id']])->validate();
            $test = !empty($data['test_id']) ? DiagnosticTest::findOrFail($data['test_id']) : null;
            $model = $type === 'groups' ? DiagnosticGroup::class : DiagnosticTemplate::class;
            $code = $type === 'groups' ? 'group_code' : 'template_code';
            $name = $type === 'groups' ? 'group_name' : 'template_name';
            $currentId = $type === 'groups' ? $test?->diagnostic_group_id : $test?->diagnostic_template_id;
            $query = $model::query()->when(empty($data['include_inactive']), fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('is_active', true)->when($currentId, fn (Builder $query) => $query->orWhere('id', $currentId))));
            if (!empty($data['q'])) $query->where(fn (Builder $query) => $query->where($name, 'like', '%'.$data['q'].'%')->orWhere($code, 'like', '%'.$data['q'].'%'));
            $rows = $query->orderBy($name)->orderBy('id')->paginate(25, ['id', $code, $name, 'is_active']);
            return response()->json(['results' => $rows->getCollection()->map(fn ($row) => ['id' => $row->id,
                'text' => $row->$code.' — '.$row->$name.($row->is_active ? '' : ' (inactive, existing assignment)')]),
                'pagination' => ['more' => $rows->hasMorePages()]]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    private function allowed(Request $request, string $permission): bool
    {
        return $this->permissions->can($request->user(), self::ROUTE, $permission);
    }

    private function failure(Throwable $error, Request $request): JsonResponse
    {
        if ($error instanceof HttpExceptionInterface) throw $error;
        if ($error instanceof ValidationException) return response()->json([
            'success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $error->errors(),
        ], 422);
        if ($error instanceof QueryException && ($error instanceof \Illuminate\Database\UniqueConstraintViolationException || (int) ($error->errorInfo[1] ?? 0) === 1062)) {
            return response()->json(['success' => false, 'message' => 'This code already exists. Use a unique code.'], 409);
        }
        Log::error('Diagnostic master operation failed', ['module' => self::ROUTE, 'user_id' => $request->user()?->id, 'exception' => $error]);
        return response()->json(['success' => false, 'message' => 'Unable to process this diagnostic record. Please try again.'], 500);
    }
}
