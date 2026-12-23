<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Country;
use App\Models\Currency;
use App\Models\State;
use App\Models\Supplier;
use App\Services\PermissionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SupplierController extends Controller
{
    public const TYPES = ['medicine' => 'Medicine', 'equipment' => 'Equipment', 'laboratory' => 'Laboratory', 'radiology' => 'Radiology', 'consumables' => 'Consumables', 'general' => 'General', 'services' => 'Services', 'other' => 'Other'];

    private function allowed(Request $request, string $ability): bool
    {
        return app(PermissionService::class)->can($request->user(), 'procurement.suppliers.index', $ability);
    }

    public function index(Request $request)
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            if (! $request->expectsJson() && ! $request->ajax() && ! $request->has('draw')) {
                return view('procurement.suppliers.index', [
                    'canCreate' => $this->allowed($request, 'can_create'), 'canEdit' => $this->allowed($request, 'can_edit'), 'types' => self::TYPES,
                    'defaultCurrency' => Currency::active()->where('code', 'USD')->value('code') ?? Currency::active()->orderByDesc('is_base')->orderBy('code')->value('code'),
                ]);
            }
            $data = Validator::make($request->all(), [
                'is_active' => ['nullable', Rule::in(['0', '1'])], 'supplier_type' => ['nullable', Rule::in(array_keys(self::TYPES))],
                'draw' => ['nullable', 'integer', 'min:0'], 'start' => ['nullable', 'integer', 'min:0'], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])],
                'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
            ])->validate();
            $summary = Supplier::selectRaw('COUNT(*) AS total, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END),0) AS active')->first();
            $query = Supplier::query();
            if ($request->filled('is_active')) {
                $query->where('is_active', (int) $data['is_active']);
            }
            if ($request->filled('supplier_type')) {
                $query->where('supplier_type', $data['supplier_type']);
            }
            $search = trim($request->input('search.value', ''));
            if ($search !== '') {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('supplier_code', 'like', $term)->orWhere('name', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('email', 'like', $term)->orWhere('contact_person', 'like', $term));
            }
            $filtered = (clone $query)->count();
            $sort = [0 => 'supplier_code', 1 => 'name', 2 => 'supplier_type', 3 => 'contact_person', 4 => 'phone', 5 => 'email', 6 => 'payment_terms_days', 7 => 'is_active'][(int) $request->input('order.0.column', 1)] ?? 'name';

            return response()->json(['draw' => (int) ($data['draw'] ?? 0), 'recordsTotal' => (int) $summary->total, 'recordsFiltered' => $filtered,
                'summary' => ['total' => (int) $summary->total, 'active' => (int) $summary->active, 'inactive' => (int) $summary->total - (int) $summary->active],
                'data' => $query->orderBy($sort, $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc')->orderBy('id')->offset((int) ($data['start'] ?? 0))->limit((int) ($data['length'] ?? 10))
                    ->get(['id', 'supplier_code', 'name', 'supplier_type', 'contact_person', 'phone', 'email', 'payment_terms_days', 'is_active']),
            ]);
        } catch (ValidationException $e) {
            return $this->validationError($e);
        } catch (Throwable $e) {
            return $this->failure($request, $e);
        }
    }

    public function show(Request $request, int $supplier)
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            $record = Supplier::with(['country:id,name', 'state:id,name', 'city:id,name,state_id', 'currency:code,name,is_active', 'creator:id,username', 'updater:id,username'])->find($supplier);
            if (! $record) {
                return response()->json(['message' => 'Supplier not found.'], 404);
            }

            return response()->json(['success' => true, 'data' => $record]);
        } catch (Throwable $e) {
            return $this->failure($request, $e);
        }
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $supplier)
    {
        return $this->save($request, $supplier);
    }

    private function save(Request $request, ?int $id = null)
    {
        abort_unless($this->allowed($request, $id ? 'can_edit' : 'can_create'), 403);
        try {
            $existing = $id ? Supplier::find($id) : null;
            if ($id && ! $existing) {
                return response()->json(['message' => 'Supplier not found.'], 404);
            }
            $input = $request->all();
            foreach (['name', 'phone', 'alternate_phone', 'contact_person', 'address', 'email', 'tax_registration_no', 'currency_code', 'notes'] as $field) {
                if (isset($input[$field]) && is_string($input[$field])) {
                    $input[$field] = trim($input[$field]);
                }
            }
            if (isset($input['currency_code'])) {
                $input['currency_code'] = strtoupper($input['currency_code']);
            }
            $input['currency_code'] = $input['currency_code'] ?? 'USD';
            $rules = [
                'supplier_code' => ['prohibited'], 'id' => ['prohibited'],
                'name' => ['required', 'string', 'max:200'], 'supplier_type' => ['nullable', Rule::in(array_keys(self::TYPES))],
                'phone' => ['bail', 'required', 'string', 'max:40', 'regex:/^[+0-9][0-9\s()+.\-\/xext]*$/i', function ($attribute, $value, $fail) {
                    if (strlen(preg_replace('/\D/', '', $value)) < 5) {
                        $fail('Enter a valid primary phone number.');
                    }
                }],
                'alternate_phone' => ['nullable', 'string', 'max:40'], 'contact_person' => ['nullable', 'string', 'max:150'],
                'email' => ['nullable', 'email:rfc', 'max:190'], 'address' => ['nullable', 'string', 'max:5000'],
                'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $existing?->country_id ?? 0))],
                'state_id' => ['nullable', 'integer', Rule::exists('states', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $existing?->state_id ?? 0))],
                'city_id' => ['nullable', 'integer', Rule::exists('cities', 'id')->where(fn ($q) => $q->where('state_id', $input['state_id'] ?? 0)->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $existing?->city_id ?? 0)))],
                'tax_registration_no' => ['nullable', 'string', 'max:100'], 'payment_terms_days' => ['required', 'integer', 'between:0,365'],
                'currency_code' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where(fn ($q) => $q->where('is_active', true)->orWhere('code', $existing?->currency_code ?? ''))],
                'notes' => ['nullable', 'string', 'max:5000'], 'is_active' => ['required', 'boolean'],
                'identity_hash' => ['prohibited'], 'created_by' => ['prohibited'], 'updated_by' => ['prohibited'],
            ];
            $validator = Validator::make($input, $rules, ['city_id.exists' => 'Select a city belonging to the selected state.', 'currency_code.exists' => 'Select a supported active currency.']);
            $data = $validator->validate();
            $identity = Supplier::identity($data['name'], $data['phone']);
            if (Supplier::where('identity_hash', $identity)->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw ValidationException::withMessages(['name' => 'A supplier with this legal name and primary phone already exists.']);
            }
            $record = DB::transaction(function () use ($request, $id, $data) {
                $record = $id ? Supplier::lockForUpdate()->findOrFail($id) : new Supplier;
                $record->fill($data);
                if (! $id) {
                    $record->created_by = $request->user()->id;
                }
                $record->updated_by = $request->user()->id;
                $record->save();

                return $record;
            }, 5);
            Log::info('Supplier master saved', ['supplier_id' => $record->id, 'user_id' => $request->user()->id, 'created' => ! $id]);

            return response()->json(['success' => true, 'message' => 'Supplier '.$record->supplier_code.($id ? ' updated successfully.' : ' created successfully.'), 'data' => ['id' => $record->id, 'supplier_code' => $record->supplier_code]], $id ? 200 : 201);
        } catch (ValidationException $e) {
            return $this->validationError($e);
        } catch (Throwable $e) {
            return $this->failure($request, $e);
        }
    }

    public function changeStatus(Request $request, int $supplier)
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        try {
            $record = Supplier::find($supplier);
            if (! $record) {
                return response()->json(['message' => 'Supplier not found.'], 404);
            }
            // Explicit target state makes repeated AJAX retries idempotent.
            $data = Validator::make($request->all(), ['is_active' => ['required', 'boolean']])->validate();
            DB::transaction(function () use ($supplier, $request, $data) {
                $record = Supplier::lockForUpdate()->findOrFail($supplier);
                $record->is_active = $data['is_active'];
                $record->updated_by = $request->user()->id;
                $record->save();
            });
            Log::info('Supplier status changed', ['supplier_id' => $supplier, 'user_id' => $request->user()->id, 'is_active' => $data['is_active']]);

            return response()->json(['success' => true, 'message' => 'Supplier '.($data['is_active'] ? 'activated.' : 'deactivated.')]);
        } catch (ValidationException $e) {
            return $this->validationError($e);
        } catch (Throwable $e) {
            return $this->failure($request, $e);
        }
    }

    public function lookups(Request $request, string $kind)
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        try {
            $data = Validator::make($request->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'state_id' => ['nullable', 'integer', 'exists:states,id']])->validate();
            $class = ['countries' => Country::class, 'states' => State::class, 'cities' => City::class, 'currencies' => Currency::class][$kind] ?? null;
            if (! $class) {
                return response()->json(['message' => 'Lookup not found.'], 404);
            }
            $query = $class::active();
            if ($kind === 'cities') {
                $query->where('state_id', $data['state_id'] ?? 0)->whereHas('state', fn ($q) => $q->where('is_active', true));
            }
            $term = '%'.addcslashes($data['q'] ?? '', '%_\\').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)->when($kind === 'currencies', fn ($q) => $q->orWhere('code', 'like', $term)));
            $page = $query->orderBy('name')->paginate(20, $kind === 'currencies' ? ['code', 'name'] : ['id', 'name'], 'page', $data['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($r) => ['id' => $kind === 'currencies' ? $r->code : $r->id, 'text' => $kind === 'currencies' ? $r->code.' — '.$r->name : $r->name]), 'pagination' => ['more' => $page->hasMorePages()]]);
        } catch (ValidationException $e) {
            return $this->validationError($e);
        } catch (Throwable $e) {
            return $this->failure($request, $e);
        }
    }

    private function validationError(ValidationException $e)
    {
        return response()->json(['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $e->errors()], 422);
    }

    private function failure(Request $request, Throwable $e)
    {
        Log::error('Supplier master operation failed', ['exception' => $e, 'user_id' => $request->user()?->id]);
        $duplicate = $e instanceof QueryException && in_array((string) $e->getCode(), ['23000', '23505'], true);

        return response()->json(['success' => false, 'message' => $duplicate ? 'This supplier conflicts with an existing supplier or related record. Please check the name and phone.' : 'The supplier operation could not be completed. Please try again.'], $duplicate ? 409 : 500);
    }
}
