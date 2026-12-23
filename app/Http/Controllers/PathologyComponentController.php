<?php

namespace App\Http\Controllers;

use App\Services\Laboratory\{LaboratoryConfigurationService, PathologyMasterRegistry};
use App\Services\PermissionService;
use Illuminate\Database\Eloquent\{Builder, ModelNotFoundException};
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{Log, Validator};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Shared HTTP mechanics only; clinical integrity rules live in LaboratoryConfigurationService.
abstract class PathologyComponentController extends Controller
{
    protected const MODULE = '';

    public function __construct(protected readonly PathologyMasterRegistry $registry, protected readonly LaboratoryConfigurationService $configuration, protected readonly PermissionService $permissions) {}

    protected function authorizeAction(Request $request, string $permission): void
    {
        abort_unless($this->permissions->can($request->user(), 'pathology-master.index', $permission), 403);
    }

    public function index(Request $request): JsonResponse
    {
        $this->authorizeAction($request, 'can_view');
        try {
            $definition = $this->registry->get(static::MODULE);
            $rules = ['draw' => ['sometimes', 'integer', 'min:0', 'max:2147483647'], 'start' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
                'length' => ['sometimes', 'integer', 'in:10,25,50,100'], 'search.value' => ['nullable', 'string', 'max:150'],
                'is_active' => ['nullable', 'boolean'], 'without_specimen' => ['nullable', 'boolean'], 'order.0.column' => ['sometimes', 'integer', 'min:0', 'max:50'], 'order.0.dir' => ['sometimes', 'in:asc,desc']];
            if (static::MODULE === 'reference-ranges') $rules['configuration_status'] = ['nullable', 'in:incomplete,pending,active,expired,conflict,invalid,examples,duplicates'];
            foreach ($definition['fields'] as $field) {
                if (str_starts_with($field['kind'], 'fk')) $rules[$field['name']] = ['nullable', 'integer', 'exists:'.$this->registry->relationTarget($field['options'])['table'].',id'];
                if ($field['kind'] === 'enum') $rules[$field['name']] = ['nullable', \Illuminate\Validation\Rule::in($field['options'])];
            }
            $data = Validator::make($request->all(), $rules)->validate();
            $query = $definition['model']::query()->with($this->relations($definition));
            $total = $definition['model']::query()->count();
            $referenceAudit = static::MODULE === 'reference-ranges' ? app(\App\Services\Laboratory\ReferenceRangeAudit::class)->snapshot() : null;
            if ($referenceAudit && !empty($data['configuration_status'])) {
                $filter = $data['configuration_status'];
                $matches = array_filter($referenceAudit['records'], fn ($entry) => match ($filter) {
                    'incomplete' => !$entry['has_content'], 'pending' => $entry['has_content'] && !$entry['is_active'] && !$entry['issues'] && !$entry['expired'] && !$entry['example'],
                    'active' => $entry['is_active'], 'expired' => $entry['expired'], 'conflict' => (bool) $entry['conflict_ids'],
                    'invalid' => (bool) $entry['issues'], 'examples' => $entry['example'], 'duplicates' => (bool) $entry['duplicate_ids'],
                });
                $query->whereIn('id', array_keys($matches));
            }
            if (isset($data['is_active'])) $query->where('is_active', $data['is_active']);
            if (static::MODULE === 'antibiotic-mappings' && !empty($data['without_specimen'])) $query->whereNull('lab_sample_id');
            foreach ($definition['fields'] as $field) if ((str_starts_with($field['kind'], 'fk') || $field['kind'] === 'enum') && isset($data[$field['name']])) $query->where($field['name'], $data[$field['name']]);
            if (!empty($data['search']['value'])) {
                $term = $data['search']['value'];
                $query->where(function (Builder $query) use ($term, $definition) {
                    foreach ($definition['fields'] as $field) {
                        $kind = rtrim($field['kind'], '?');
                        if (in_array($kind, ['code', 'string', 'text', 'email'], true)) $query->orWhere($field['name'], 'like', '%'.$term.'%');
                        if ($kind === 'fk') {
                            $target = $this->registry->relationTarget($field['options']);
                            $query->orWhereHas($field['relation'], function (Builder $related) use ($target, $term) {
                                $related->where($target['name'], 'like', '%'.$term.'%');
                                if ($target['code']) $related->orWhere($target['code'], 'like', '%'.$term.'%');
                            });
                        }
                    }
                });
            }
            $filtered = (clone $query)->count();
            $sort = $definition['columns'][($data['order'][0]['column'] ?? 0) - 1] ?? 'id';
            $direction = $data['order'][0]['dir'] ?? 'desc';
            $derivedSort = false;
            if (static::MODULE === 'reference-ranges') {
                if ($sort === 'age_range') {
                    $query->orderByRaw('COALESCE(age_min_days, 0) '.$direction)->orderBy('age_max_days', $direction);
                    $derivedSort = true;
                } elseif ($sort === 'reference_interval') {
                    $query->orderBy('lower_limit', $direction)->orderBy('upper_limit', $direction)->orderBy('reference_text', $direction);
                    $derivedSort = true;
                } elseif ($sort === 'effective_period') {
                    $sort = 'effective_from';
                } elseif ($sort === 'is_active' && $referenceAudit['records']) {
                    $labels = array_values(array_unique(array_column($referenceAudit['records'], 'status')));
                    sort($labels, SORT_STRING);
                    $cases = []; $bindings = [];
                    foreach ($referenceAudit['records'] as $id => $entry) {
                        $cases[] = 'WHEN ? THEN ?'; $bindings[] = (int) $id;
                        $bindings[] = array_search($entry['status'], $labels, true);
                    }
                    $query->orderByRaw('CASE id '.implode(' ', $cases).' END '.$direction, $bindings);
                    $derivedSort = true;
                }
            }
            $field = collect($definition['fields'])->firstWhere('name', $sort);
            if (!$derivedSort && $field && str_starts_with($field['kind'], 'fk')) {
                $target = $this->registry->relationTarget($field['options']);
                $query->orderBy($target['model']::select($target['name'])->whereColumn($target['table'].'.id', $definition['table'].'.'.$sort)->limit(1), $direction);
            } elseif (!$derivedSort) $query->orderBy($field ? $sort : 'id', $direction);
            $rows = $query->orderBy('id')->skip($data['start'] ?? 0)->take($data['length'] ?? 10)->get();
            if ($referenceAudit) $rows->each(fn ($row) => $row->setAttribute('configuration_audit', $referenceAudit['records'][$row->id] ?? null));
            return response()->json(['draw' => (int) ($data['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered,
                'data' => $rows, 'reference_audit' => $referenceAudit ? ['summary' => $referenceAudit['summary'], 'approval_limitation' => $referenceAudit['approval_limitation']] : null]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function show(Request $request, int $record): JsonResponse
    {
        $this->authorizeAction($request, 'can_view');
        try {
            $definition = $this->registry->get(static::MODULE);
            $row = $definition['model']::with($this->relations($definition))->findOrFail($record);
            if (static::MODULE === 'reference-ranges') $row->setAttribute('configuration_audit', app(\App\Services\Laboratory\ReferenceRangeAudit::class)->snapshot()['records'][$record] ?? null);
            if (static::MODULE === 'reference-ranges') $row->setAttribute('approver_name', $row->approvedBy?->name ?? $row->approvedBy?->username);
            if (static::MODULE === 'reference-ranges') $row->setAttribute('definition_hash', $row->definitionHash());
            return response()->json(['data' => $row]);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeAction($request, 'can_create');
        return $this->write($request);
    }

    public function update(Request $request, int $record): JsonResponse
    {
        $this->authorizeAction($request, 'can_edit');
        return $this->write($request, $record);
    }

    private function write(Request $request, ?int $record = null): JsonResponse
    {
        try {
            $saved = $this->configuration->save(static::MODULE, $request->all(), $request->user(), $record);
            return response()->json(['success' => true, 'message' => 'Laboratory configuration saved successfully.', 'id' => $saved->id], $record ? 200 : 201);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    public function toggleStatus(Request $request, int $record): JsonResponse
    {
        $this->authorizeAction($request, 'can_edit');
        try {
            $definition = $this->registry->get(static::MODULE);
            if (static::MODULE === 'reference-ranges') {
                $entry = $definition['model']::findOrFail($record);
                if ($entry->is_active) {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($record, $definition) {
                        $entry = $definition['model']::lockForUpdate()->findOrFail($record);
                        $entry->update(['is_active' => false]);
                    });
                    return response()->json(['success' => true, 'message' => 'Reference definition deactivated. Historical values remain intact.']);
                }
            }
            // Hold the row lock from reading the current state through applying all activation rules.
            \Illuminate\Support\Facades\DB::transaction(function () use ($request, $record, $definition) {
                $current = $definition['model']::lockForUpdate()->findOrFail($record);
                $data = $current->only(array_column($definition['fields'], 'name'));
                foreach (['effective_from', 'effective_to'] as $field) if (isset($data[$field])) $data[$field] = $current->$field->format('Y-m-d');
                $data['is_active'] = !$current->is_active;
                $this->configuration->save(static::MODULE, $data, $request->user(), $current->id);
            }, 3);
            return response()->json(['success' => true, 'message' => 'Laboratory configuration status updated. Historical records remain intact.']);
        } catch (Throwable $error) { return $this->failure($error, $request); }
    }

    protected function relations(array $definition): array
    {
        return array_values(array_map(function ($field) {
            $target = $this->registry->relationTarget($field['options']);
            return $field['relation'].':'.implode(',', array_unique(array_filter(['id', $target['name'], $target['code'], 'is_active'])));
        }, array_filter($definition['fields'], fn ($field) => str_starts_with($field['kind'], 'fk'))));
    }

    protected function failure(Throwable $error, Request $request): JsonResponse
    {
        if ($error instanceof HttpExceptionInterface || $error instanceof ModelNotFoundException) throw $error;
        if ($error instanceof ValidationException) return response()->json(['success' => false, 'message' => 'Please correct the highlighted laboratory settings.', 'errors' => $error->errors()], 422);
        if ($error instanceof UniqueConstraintViolationException) return response()->json(['success' => false, 'message' => 'This code or mapping already exists. Edit the existing configuration.'], 409);
        Log::error('Pathology master operation failed', ['module' => static::MODULE, 'user_id' => $request->user()?->id, 'exception' => $error]);
        return response()->json(['success' => false, 'message' => 'Unable to process laboratory configuration. Please try again.'], 500);
    }
}
