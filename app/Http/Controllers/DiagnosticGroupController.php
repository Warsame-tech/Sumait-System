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

class DiagnosticGroupController extends Controller
{
    private const ROUTE = 'diagnostic-groups.index';
    private const SEARCH = ['group_code', 'group_name'];
    private const ORDER = [0 => 'id', 1 => 'group_code', 2 => 'group_name', 3 => 'tests_count', 4 => 'is_active'];

    public function __construct(private readonly PermissionService $permissions) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            if (!$request->ajax() && !$request->expectsJson()) {
                return view('diagnostic-groups.index', [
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
            $query = DiagnosticGroup::query()->withCount('tests');
            $total = DiagnosticGroup::query()->count();
            if (isset($data['is_active'])) $query->where('is_active', $data['is_active']);
            $term = trim($data['search']['value'] ?? '');
            if ($term !== '') {
                $query->where(function (Builder $query) use ($term) {
                    foreach (self::SEARCH as $field) $query->orWhere($field, 'like', '%'.$term.'%');
                });
            }
            
            $filtered = (clone $query)->count();
            $column = self::ORDER[$data['order'][0]['column'] ?? 0] ?? 'id';
            $direction = $data['order'][0]['dir'] ?? 'desc';
            $query->orderBy($column, $direction);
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

    public function update(Request $request, DiagnosticGroup $diagnosticGroup): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        return $this->save($request, $diagnosticGroup);
    }

    private function save(Request $request, ?DiagnosticGroup $record = null): JsonResponse
    {
        try {
            $input = $request->all();
            foreach ($input as $key => $value) if (is_string($value)) $input[$key] = trim($value);
            if (isset($input['group_code']) && is_string($input['group_code'])) $input['group_code'] = mb_strtoupper($input['group_code']);
            $data = Validator::make($input, [
                'group_code' => ['required', 'string', 'max:30', Rule::unique('diagnostic_groups')->ignore($record?->id)],
                'group_name' => ['required', 'string', 'max:150'], 'is_active' => ['required', 'boolean'],
            ])->validate();
            $saved = DB::transaction(function () use ($data, $record) {
                $current = $record ? DiagnosticGroup::query()->lockForUpdate()->findOrFail($record->id) : null;
                
                if ($current) { $current->update($data); return $current; }
                return DiagnosticGroup::query()->create($data);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Diagnostic group '.($record ? 'updated' : 'created').' successfully.', 'id' => $saved->id], $record ? 200 : 201);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function toggleStatus(Request $request, DiagnosticGroup $diagnosticGroup): JsonResponse
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        try {
            DB::transaction(function () use ($diagnosticGroup) {
                $current = DiagnosticGroup::query()->lockForUpdate()->findOrFail($diagnosticGroup->id);
                // References are preserved on deactivation, including already-inactive parents.
                $current->update(['is_active' => !$current->is_active]);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Diagnostic group status updated successfully.']);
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
