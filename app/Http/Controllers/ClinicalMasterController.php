<?php

namespace App\Http\Controllers;

use App\Models\ClinicalTerm;
use App\Services\PermissionService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClinicalMasterController extends Controller
{
    private function authorizeKind(Request $request, string $kind, string $ability): void
    {
        abort_unless(array_key_exists($kind, ClinicalTerm::masterKinds())
            && app(PermissionService::class)->can($request->user(), 'clinical.masters.'.$kind, $ability), 403);
    }

    public function index(Request $request)
    {
        if (!$request->ajax() && !$request->expectsJson()) {
            $request->validate(['kind'=>['nullable',Rule::in(array_keys(ClinicalTerm::masterKinds()))]]);
            $kind = $request->input('kind') ?? collect(array_keys(ClinicalTerm::masterKinds()))->first(
                fn ($kind) => app(PermissionService::class)->canView($request->user(), 'clinical.masters.'.$kind));
            abort_unless($kind, 403);
            $this->authorizeKind($request, $kind, 'can_view');
            return redirect()->route('clinical.masters.'.$kind);
        }
        $data = $request->validate([
            'kind'=>['required', Rule::in(array_keys(ClinicalTerm::masterKinds()))],
            'draw'=>'nullable|integer|min:0', 'start'=>'nullable|integer|min:0', 'length'=>'nullable|integer|in:10,25,50,100',
            'search.value'=>'nullable|string|max:180', 'status'=>'nullable|in:0,1', 'order.0.column'=>'nullable|integer|between:0,5', 'order.0.dir'=>'nullable|in:asc,desc',
        ]);
        $this->authorizeKind($request, $data['kind'], 'can_view');
        $base = ClinicalTerm::where('kind',$data['kind']);
        $total = (clone $base)->count();
        if ($request->filled('status')) $base->where('is_active',$data['status']);
        $term = ClinicalTerm::normalize($request->input('search.value') ?? '');
        if ($term !== '') {
            $pattern = '%'.addcslashes($term,'%_\\').'%';
            $base->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?',[$pattern])->orWhereRaw('LOWER(code) LIKE ?',[$pattern]));
        }
        $filtered = (clone $base)->count();
        $fourth = array_key_exists($data['kind'], ClinicalTerm::SERVICE_KINDS) ? 'price' : 'classification';
        $column = ['name','code','category',$fourth,'sort_order','is_active'][(int)$request->input('order.0.column',4)];
        return response()->json(['draw'=>(int)$request->input('draw',0), 'recordsTotal'=>$total, 'recordsFiltered'=>$filtered,
            'data'=>$base->orderBy($column,$request->input('order.0.dir','asc'))->orderBy('id')->offset($request->integer('start',0))
                ->limit($request->integer('length',10))->get()]);
    }

    public function save(Request $request, ?ClinicalTerm $term = null)
    {
        if ($term) $this->authorizeKind($request, $term->kind, 'can_edit');
        $data = $request->validate([
            'kind'=>['required', Rule::in(array_keys(ClinicalTerm::masterKinds()))], 'name'=>'required|string|max:180',
            'code'=>'nullable|string|max:30', 'classification'=>'nullable|string|max:80', 'version'=>'nullable|string|max:40',
            'category'=>'nullable|string|max:100', 'description'=>'nullable|string|max:5000', 'sort_order'=>'nullable|integer|between:0,999999',
            'is_active'=>'required|boolean', 'price'=>'nullable|numeric|min:0|max:999999999999.99|decimal:0,2',
        ]);
        if (!$term) $this->authorizeKind($request, $data['kind'], 'can_create');
        $service = array_key_exists($data['kind'], ClinicalTerm::SERVICE_KINDS);
        // Only service masters carry a list price; documentation terms never do.
        if (!$service) unset($data['price']);
        elseif ($data['kind'] !== 'procedure' && ($data['price'] ?? null) === null) {
            throw ValidationException::withMessages(['price'=>'Enter the service price.']);
        }
        if ($term) abort_unless($term->kind === $data['kind'],422);
        if ($term && (bool)$data['is_active'] !== $term->is_active) {
            $this->authorizeKind($request, $term->kind, 'can_delete');
        }
        $nameKey = ClinicalTerm::normalize($data['name']);
        if ($nameKey === '') throw ValidationException::withMessages(['name'=>'Enter a name.']);
        $data['name'] = preg_replace('/\s+/u',' ',trim($data['name']));
        $data['sort_order'] ??= 0;
        $identity = null;
        if ($data['kind'] === 'diagnosis' && trim($data['code'] ?? '') !== '') {
            $codeKey = ClinicalTerm::normalize($data['code']);
            $system = ClinicalTerm::normalize($data['classification'] ?? '');
            $version = ClinicalTerm::normalize($data['version'] ?? '');
            $duplicate = ClinicalTerm::where('kind','diagnosis')->whereRaw('LOWER(TRIM(code)) = ?',[$codeKey])
                ->whereRaw("LOWER(TRIM(COALESCE(classification,''))) = ?",[$system])
                ->whereRaw("LOWER(TRIM(COALESCE(version,''))) = ?",[$version])->when($term,fn($q)=>$q->where('id','!=',$term->id))->exists();
            if ($duplicate) throw ValidationException::withMessages(['code'=>'This code already exists in the same classification and version.']);
            $identity = hash('sha256', json_encode([$codeKey,$system,$version]));
            $nameKey = 'diagnosis:'.$identity;
        } elseif ($data['kind'] === 'diagnosis') {
            throw ValidationException::withMessages(['code'=>'A diagnosis code is required for new or updated coded diagnoses.']);
        }
        if (ClinicalTerm::where('kind',$data['kind'])->where('name_key',$nameKey)->when($term,fn($q)=>$q->where('id','!=',$term->id))->exists()) {
            throw ValidationException::withMessages(['name'=>'This normalized name already exists.']);
        }
        try {
            $saved = DB::transaction(function () use ($term,$data,$nameKey,$identity,$request) {
                $record = $term ?? new ClinicalTerm(['created_by'=>$request->user()->id]);
                $record->fill([...$data,'name_key'=>$nameKey,'code_identity'=>$identity]);
                // Set directly: mass assignment skips columns missing from Laravel's cached column list.
                if (array_key_exists('price',$data)) $record->price = $data['price'];
                $record->save();
                return $record;
            });
        } catch (QueryException $exception) {
            if (in_array((string)$exception->getCode(), ['23000','23505'],true)) {
                throw ValidationException::withMessages(['name'=>'A matching master record already exists.']);
            }
            throw $exception;
        }
        return response()->json(['message'=>'Saved.', 'data'=>$saved],$term ? 200 : 201);
    }

    public function status(Request $request, ClinicalTerm $term)
    {
        abort_unless(array_key_exists($term->kind,ClinicalTerm::masterKinds()),404);
        $this->authorizeKind($request, $term->kind, 'can_delete');
        $data = $request->validate(['is_active'=>'required|boolean']);
        $term->update($data);
        return response()->json(['message'=>'Status updated.']);
    }
}
