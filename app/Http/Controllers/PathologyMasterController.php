<?php

namespace App\Http\Controllers;

use App\Services\Laboratory\PathologyMasterRegistry;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{Log, Validator};
use Illuminate\Validation\ValidationException;
use Throwable;

class PathologyMasterController extends Controller
{
    public function __construct(private readonly PermissionService $permissions, private readonly PathologyMasterRegistry $registry) {}

    public function index(Request $request): View
    {
        abort_unless($this->permissions->can($request->user(), 'pathology-master.index', 'can_view'), 403);
        return view('pathology-master.index', [
            'modules' => collect(array_keys(PathologyMasterRegistry::MODULES))->mapWithKeys(fn ($key) => [$key => $this->registry->get($key)])->all(),
            'canCreate' => $this->permissions->can($request->user(), 'pathology-master.index', 'can_create'),
            'canEdit' => $this->permissions->can($request->user(), 'pathology-master.index', 'can_edit'),
            'canApprove' => $this->permissions->can($request->user(), 'pathology-master.index', 'can_approve'),
        ]);
    }

    public function lookups(Request $request, string $kind): JsonResponse
    {
        abort_unless($this->permissions->can($request->user(), 'pathology-master.index', 'can_view'), 403);
        $target = $this->registry->relationTarget($kind);
        $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:150'], 'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'component' => ['nullable', 'string', 'max:40'], 'record_id' => ['nullable', 'integer', 'min:1'], 'include_inactive' => ['nullable', 'boolean']])->validate();
        try {
            $currentIds = [];
            if (!empty($data['component']) && !empty($data['record_id'])) {
                $source = $this->registry->get($data['component']);
                $record = $source['model']::findOrFail($data['record_id']);
                foreach ($source['fields'] as $field) if (str_starts_with($field['kind'], 'fk') && $field['options'] === $kind && $record->{$field['name']}) $currentIds[] = $record->{$field['name']};
            }
            $query = $target['model']::query();
            if (empty($data['include_inactive'])) {
                $query->where(function (Builder $query) use ($kind, $currentIds) {
                    if ($kind === 'tests') $query->selectable(); else $query->active();
                    if ($currentIds) $query->orWhereIn('id', $currentIds);
                });
            }
            if (!empty($data['q'])) $query->where(function (Builder $query) use ($target, $data) {
                $query->where($target['name'], 'like', '%'.$data['q'].'%');
                if ($target['code']) $query->orWhere($target['code'], 'like', '%'.$data['q'].'%');
            });
            $rows = $query->orderBy($target['name'])->orderBy('id')->paginate(25, array_values(array_filter(['id', $target['name'], $target['code'], 'is_active'])));
            return response()->json(['results' => $rows->getCollection()->map(fn ($row) => ['id' => $row->id,
                'text' => ($target['code'] ? $row->{$target['code']}.' — ' : '').$row->{$target['name']}.($row->is_active ? '' : ' (inactive)')]),
                'pagination' => ['more' => $rows->hasMorePages()]]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) { throw $error;
        } catch (Throwable $error) {
            Log::error('Pathology lookup failed', ['kind' => $kind, 'user_id' => $request->user()?->id, 'exception' => $error]);
            return response()->json(['success' => false, 'message' => 'Unable to load laboratory master options.'], 500);
        }
    }
}
