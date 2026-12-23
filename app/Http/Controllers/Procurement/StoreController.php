<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AccountingSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Store;
use App\Services\Procurement\StoreManagementService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreController extends Controller
{
    public function __construct(private readonly StoreManagementService $service) {}

    private function can(Request $r, string $ability): bool
    {
        try {
            $this->service->authorize($r->user(), $ability);

            return true;
        } catch (AuthorizationException) {
            return false;
        }
    }

    public function index(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
                return view('procurement.stores.index', ['canCreate' => $this->can($r, 'can_create'), 'canEdit' => $this->can($r, 'can_edit'), 'types' => Store::TYPES]);
            }
            $d = Validator::make($r->all(), ['store_type' => ['nullable', Rule::in(array_keys(Store::TYPES))], 'is_active' => ['nullable', Rule::in(['0', '1'])], 'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'], 'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
            $summary = Store::selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END),0) AS active')->first();
            $q = Store::with(['department:id,name,is_active', 'responsibleEmployee:id,employee_no,first_name,middle_name,last_name,employment_status', 'inventoryMapping.account:id,account_code,account_name,is_active,is_postable']);
            foreach (['store_type', 'is_active', 'department_id'] as $f) {
                if ($r->filled($f)) {
                    $q->where($f, $d[$f]);
                }
            }
            $term = trim($r->input('search.value', ''));
            if ($term !== '') {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($q) => $q->where('store_code', 'like', $term)->orWhere('name', 'like', $term)->orWhere('location', 'like', $term)->orWhereHas('department', fn ($d) => $d->where('name', 'like', $term))->orWhereHas('responsibleEmployee', fn ($e) => $e->where('employee_no', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('middle_name', 'like', $term)->orWhere('last_name', 'like', $term))->orWhereHas('inventoryMapping.account', fn ($a) => $a->where('account_code', 'like', $term)->orWhere('account_name', 'like', $term)));
            }
            $filtered = (clone $q)->count();
            $sort = [0 => 'store_code', 1 => 'name', 2 => 'store_type', 3 => Department::select('name')->whereColumn('departments.id', 'stores.department_id'), 4 => Employee::select('first_name')->whereColumn('employees.id', 'stores.responsible_employee_id'), 5 => AccountingSetting::select('account_id')->whereColumn('setting_key', 'stores.store_code')->where('setting_group', 'store')->where('service_area', 'general')->limit(1), 6 => 'is_default_receiving', 7 => 'is_active'][(int) $r->input('order.0.column', 1)] ?? 'name';
            $rows = $q->orderBy($sort, $r->input('order.0.dir') === 'desc' ? 'desc' : 'asc')->orderBy('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get();

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => (int) $summary->total, 'recordsFiltered' => $filtered, 'summary' => ['total' => (int) $summary->total, 'active' => (int) $summary->active, 'inactive' => (int) $summary->total - (int) $summary->active], 'data' => $rows->map(fn ($s) => $this->details($s))]);
        });
    }

    private function details(Store $s): array
    {
        $data = $s->toArray();
        $data['responsible_employee_name'] = $s->responsibleEmployee?->full_name;
        $data['store_type_label'] = Store::TYPES[$s->store_type] ?? $s->store_type;
        $data['inventory_account_id'] = $s->inventoryMapping?->account_id;
        $data['inventory_account_display'] = $s->inventoryMapping?->account?->display_name ?? 'Not assigned';

        return $data;
    }

    public function show(Request $r, Store $store)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, fn () => response()->json(['data' => $this->details($store->load(['department', 'responsibleEmployee', 'inventoryMapping.account', 'creator:id,username', 'updater:id,username']))]));
    }

    public function store(Request $r)
    {
        return $this->save($r);
    }

    public function update(Request $r, Store $store)
    {
        return $this->save($r, $store->id);
    }

    private function save(Request $r, ?int $id = null)
    {
        return $this->safe($r, function () use ($r, $id) {
            $store = $this->service->save($r->user(), $r->all(), $id);

            return response()->json(['message' => 'Store '.$store->store_code.' saved.', 'data' => ['id' => $store->id, 'store_code' => $store->store_code]], $id ? 200 : 201);
        });
    }

    public function changeStatus(Request $r, Store $store)
    {
        return $this->safe($r, function () use ($r, $store) {
            $this->service->authorize($r->user(), 'can_edit');
            $d = Validator::make($r->all(), ['is_active' => ['required', 'boolean']])->validate();
            $s = $this->service->changeStatus($r->user(), $store->id, (bool) $d['is_active']);

            return response()->json(['message' => $s->store_code.($s->is_active ? ' activated.' : ' deactivated.')]);
        });
    }

    public function setDefault(Request $r, Store $store)
    {
        return $this->safe($r, function () use ($r, $store) {
            $s = $this->service->setDefault($r->user(), $store->id);

            return response()->json(['message' => $s->store_code.' is now the default receiving store.']);
        });
    }

    public function lookups(Request $r, string $kind)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r, $kind) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            if ($kind === 'accounts') {
                $q = $this->service->eligibleAccounts()->where(fn ($q) => $q->where('account_code', 'like', $term)->orWhere('account_name', 'like', $term))->orderBy('account_code');
            } elseif ($kind === 'employees') {
                $q = Employee::active()->where(fn ($q) => $q->where('employee_no', 'like', $term)->orWhere('first_name', 'like', $term)->orWhere('middle_name', 'like', $term)->orWhere('last_name', 'like', $term))->orderBy('first_name');
            } else {
                $q = Department::active()->where('name', 'like', $term)->orderBy('name');
            }
            $page = $q->paginate(20, ['*'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($v) => ['id' => $v->id, 'text' => $kind === 'accounts' ? $v->display_name : ($kind === 'employees' ? $v->employee_no.' — '.$v->full_name : $v->name)]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    private function safe(Request $r, callable $fn)
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Correct the store details or filters.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'Store permission is required.'], 403);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Store or related record not found.'], 404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('Store management operation failed',['exception' => $e, 'user_id' => $r->user()?->id]);
            $conflict = $e instanceof QueryException && in_array((string) $e->getCode(),['23000', '23505'],true);

            return response()->json(['message' => $conflict ? 'This store conflicts with an existing name, code or default assignment.' : 'The store operation could not be completed. Refresh and try again.'],$conflict ? 409 : 500);
        }
    }
}
