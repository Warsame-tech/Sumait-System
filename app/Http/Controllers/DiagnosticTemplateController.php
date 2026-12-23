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

class DiagnosticTemplateController extends Controller
{
    private const ROUTE = 'diagnostic-templates.index';
    private const SEARCH = ['template_code', 'template_name', 'modality'];
    private const ORDER = [0 => 'id', 1 => 'template_code', 2 => 'template_name', 3 => 'modality', 4 => 'tests_count', 5 => 'is_active'];

    public function __construct(private readonly PermissionService $permissions) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            if (!$request->ajax() && !$request->expectsJson()) {
                return view('diagnostic-templates.index', [
                    'canCreate' => $this->allowed($request, 'can_create'),
                    'canEdit' => $this->allowed($request, 'can_edit'),
                    'canAssign' => $this->permissions->can($request->user(), 'diagnostic-tests.index', 'can_edit'),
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
            $query = DiagnosticTemplate::query()->withCount('tests');
            $total = DiagnosticTemplate::query()->count();
            if (isset($data['is_active'])) $query->where('is_active', $data['is_active']);
            $term = trim($data['search']['value'] ?? '');
            if ($term !== '') {
                $query->where(function (Builder $query) use ($term) {
                    foreach (self::SEARCH as $field) $query->orWhere($field, 'like', '%'.$term.'%');
                });
            }
            if (!empty($data['modality'])) $query->where('modality', $data['modality']);
            $filtered = (clone $query)->count();
            $column = self::ORDER[$data['order'][0]['column'] ?? 0] ?? 'id';
            $direction = $data['order'][0]['dir'] ?? 'desc';
            $query->orderBy($column, $direction);
            $rows = $query->orderBy('id')->skip($data['start'] ?? 0)->take($data['length'] ?? 10)->get();
            $sanitizer = app(\App\Services\RadiologyTemplateHtml::class);
            $rows->each(fn ($row) => $row->template_content = $sanitizer->sanitize($row->template_content));
            return response()->json(['draw' => $data['draw'] ?? 0, 'recordsTotal' => $total,
                'recordsFiltered' => $filtered, 'data' => $rows]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_create'), 403);
        return $this->save($request);
    }

    public function update(Request $request, DiagnosticTemplate $diagnosticTemplate): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        return $this->save($request, $diagnosticTemplate);
    }

    private function save(Request $request, ?DiagnosticTemplate $record = null): JsonResponse
    {
        try {
            $input = $request->all();
            foreach ($input as $key => $value) if (is_string($value)) $input[$key] = trim($value);
            if (isset($input['template_code']) && is_string($input['template_code'])) $input['template_code'] = mb_strtoupper($input['template_code']);
            $data = Validator::make($input, [
                'template_code' => ['required', 'string', 'max:50', Rule::unique('diagnostic_templates')->ignore($record?->id)],
                'template_name' => ['required', 'string', 'max:150'], 'modality' => ['nullable', 'string', 'max:30'],
                'template_content' => ['required', 'string', 'max:100000'], 'is_active' => ['required', 'boolean'],
                'assignments_present' => ['sometimes', 'boolean'],
                'assigned_test_ids' => ['sometimes', 'array', 'max:2000'],
                'assigned_test_ids.*' => ['integer', 'distinct', 'exists:diagnostic_tests,id'],
                'confirmed_reassign_ids' => ['sometimes', 'array', 'max:2000'],
                'confirmed_reassign_ids.*' => ['integer', 'distinct'],
            ])->validate();
            $assign = array_key_exists('assigned_test_ids', $data) || ($data['assignments_present'] ?? false);
            $testIds = array_map('intval', $data['assigned_test_ids'] ?? []);
            $confirmed = array_map('intval', $data['confirmed_reassign_ids'] ?? []);
            unset($data['assigned_test_ids'], $data['confirmed_reassign_ids'], $data['assignments_present']);
            $sanitizer = app(\App\Services\RadiologyTemplateHtml::class);
            $data['template_content'] = $sanitizer->sanitize($data['template_content']);
            if (!$sanitizer->meaningful($data['template_content'])) {
                throw ValidationException::withMessages(['template_content' => 'Enter meaningful report template content. Empty formatting or unsafe elements cannot be saved.']);
            }
            $saved = DB::transaction(function () use ($data, $record, $assign, $testIds, $confirmed, $request) {
                if ($assign) abort_unless($this->permissions->can($request->user(), 'diagnostic-tests.index', 'can_edit'), 403);
                $current = $record ? DiagnosticTemplate::query()->lockForUpdate()->findOrFail($record->id) : null;
                if ($assign) {
                    $tests = DiagnosticTest::query()->whereIn('id', $testIds)->orderBy('id')->lockForUpdate()->get();
                    $newAssignments = $tests->filter(fn ($test) => !$current || $test->diagnostic_template_id !== $current->id);
                    if (!$data['is_active'] && $newAssignments->isNotEmpty()) throw ValidationException::withMessages(['assigned_test_ids' => 'Activate this reporting template before making new test assignments.']);
                    $conflicts = $newAssignments->filter(fn ($test) => $test->diagnostic_template_id !== null && !in_array($test->id, $confirmed, true));
                    if ($conflicts->isNotEmpty()) return response()->json(['success' => false, 'message' => 'Some tests already use another template. Confirm replacing those assignments.',
                        'assignment_conflicts' => $conflicts->map(fn ($test) => ['id' => $test->id, 'label' => $test->service_code.' — '.$test->test_name])->values()], 409);
                }
                if ($current) $current->update($data); else $current = DiagnosticTemplate::query()->create($data);
                if ($assign) {
                    DiagnosticTest::query()->where('diagnostic_template_id', $current->id)->whereNotIn('id', $testIds)->update(['diagnostic_template_id' => null]);
                    DiagnosticTest::query()->whereIn('id', $testIds)->update(['diagnostic_template_id' => $current->id]);
                }
                return $current;
            }, 3);
            if ($saved instanceof JsonResponse) return $saved;
            return response()->json(['success' => true, 'message' => 'Diagnostic template '.($record ? 'updated' : 'created').' successfully.', 'id' => $saved->id], $record ? 200 : 201);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function toggleStatus(Request $request, DiagnosticTemplate $diagnosticTemplate): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        try {
            DB::transaction(function () use ($diagnosticTemplate) {
                $current = DiagnosticTemplate::query()->lockForUpdate()->findOrFail($diagnosticTemplate->id);
                // References are preserved on deactivation, including already-inactive parents.
                $current->update(['is_active' => !$current->is_active]);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Diagnostic template status updated successfully.']);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function preview(Request $request): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            $data = Validator::make($request->all(), ['template_content' => ['required', 'string', 'max:100000']])->validate();
            return response()->json(['html' => app(\App\Services\RadiologyTemplateHtml::class)->sanitize($data['template_content'])]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function assignedTests(Request $request, DiagnosticTemplate $diagnosticTemplate): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            $data = Validator::make($request->all(), ['page' => ['nullable', 'integer', 'min:1', 'max:100000']])->validate();
            $tests = $diagnosticTemplate->tests()->with('group:id,group_name')->orderBy('test_name')->orderBy('id')->paginate(25, ['id', 'diagnostic_group_id', 'service_code', 'test_name', 'is_active']);
            return response()->json(['data' => $tests->items(), 'total' => $tests->total(), 'has_more' => $tests->hasMorePages()]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function assignmentOptions(Request $request): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view') && $this->permissions->can($request->user(), 'diagnostic-tests.index', 'can_edit'), 403);
        try {
            $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000']])->validate();
            $query = DiagnosticTest::with('group:id,group_name');
            if (!empty($data['q'])) $query->where(fn (Builder $query) => $query->where('service_code', 'like', '%'.$data['q'].'%')->orWhere('test_name', 'like', '%'.$data['q'].'%')->orWhereHas('group', fn (Builder $group) => $group->where('group_name', 'like', '%'.$data['q'].'%')));
            $rows = $query->orderBy('test_name')->orderBy('id')->paginate(25);
            return response()->json(['results' => $rows->getCollection()->map(fn ($test) => ['id' => $test->id, 'text' => $test->service_code.' — '.$test->test_name.' ('.$test->group->group_name.')']), 'pagination' => ['more' => $rows->hasMorePages()]]);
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
