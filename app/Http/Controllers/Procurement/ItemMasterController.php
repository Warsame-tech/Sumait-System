<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Services\PermissionService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ItemMasterController extends Controller
{
    protected bool $categories = false;

    protected function allowed(Request $request, string $ability): bool
    {
        return app(PermissionService::class)->can($request->user(), $this->routeName().'.index', $ability);
    }

    protected function routeName(): string
    {
        return 'procurement.'.($this->categories ? 'item-categories' : 'items');
    }

    protected function model(): string
    {
        return $this->categories ? ItemCategory::class : Item::class;
    }

    public function index(Request $request)
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        if (! $request->expectsJson() && ! $request->ajax() && ! $request->has('draw')) {
            return view(str_replace('.', '/', $this->routeName()).'/index', [
                'canCreate' => $this->allowed($request, 'can_create'), 'canEdit' => $this->allowed($request, 'can_edit'),
            ]);
        }
        try {
            Validator::make($request->all(), [
                'draw'=>['nullable','integer','min:0'], 'start'=>['nullable','integer','min:0'],
                'length'=>['nullable','integer',Rule::in([10,25,50,100])],
                'search.value'=>['nullable','string','max:100'],
                'is_active'=>['nullable',Rule::in(['0','1'])],
                'item_type'=>['nullable',Rule::in(['medicine','consumable','laboratory','equipment','general'])],
                'item_category_id'=>['nullable','integer','exists:item_categories,id'],
                'order.0.column'=>['nullable','integer','between:0,8'],
                'order.0.dir'=>['nullable',Rule::in(['asc','desc'])],
            ])->validate();
            $query = $this->model()::query();
            $total = (clone $query)->count();
            $search = trim(mb_substr((string) $request->input('search.value', ''), 0, 100));
            $code = $this->categories ? 'code' : 'item_code';
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere($code, 'like', '%'.addcslashes($search, '%_\\').'%'));
            }
            if ($request->filled('is_active')) {
                $query->where('is_active', $request->input('is_active') === '1');
            }
            if (! $this->categories) {
                $query->with('category:id,name');
                if ($request->filled('item_category_id')) {
                    $query->where('item_category_id', $request->input('item_category_id'));
                }
                if ($request->filled('item_type')) {
                    $query->where('item_type', $request->input('item_type'));
                }
            }
            $filtered = (clone $query)->count();
            $length = in_array((int) $request->input('length'), [10, 25, 50, 100], true) ? (int) $request->input('length') : 10;
            $sorts=$this->categories ? [0=>$code,1=>'name',2=>'is_active'] : [0=>$code,1=>'name',2=>'item_type',3=>ItemCategory::select('name')->whereColumn('item_categories.id','items.item_category_id'),4=>'unit',5=>'purchase_cost',6=>'selling_price',7=>'is_active'];
            $sort = $sorts[(int) $request->input('order.0.column', 0)] ?? $code;

            return response()->json(['draw' => (int) $request->input('draw'), 'recordsTotal' => $total, 'recordsFiltered' => $filtered,
                'data' => $query->orderBy($sort, $request->input('order.0.dir') === 'desc' ? 'desc' : 'asc')->orderBy('id')->offset(max(0, (int) $request->input('start')))->limit($length)->get()]);
        } catch (ValidationException $e) {
            return response()->json(['message'=>'Check the directory filters.','errors'=>$e->errors()],422);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function show(Request $request, int $record)
    {
        abort_unless($this->allowed($request, 'can_view'), 403);
        $model = $this->model()::find($record);
        if (! $model) {
            return response()->json(['success' => false, 'message' => 'Record not found.'], 404);
        }
        if (! $this->categories) {
            $model->load('category');
        }

        return response()->json(['success' => true, 'data' => $model]);
    }

    public function store(Request $request)
    {
        return $this->save($request);
    }

    public function update(Request $request, int $record)
    {
        return $this->save($request, $record);
    }

    private function save(Request $request, ?int $id = null)
    {
        abort_unless($this->allowed($request, $id ? 'can_edit' : 'can_create'), 403);
        $model = $id ? $this->model()::find($id) : new ($this->model());
        if (! $model) {
            return response()->json(['success' => false, 'message' => 'Record not found.'], 404);
        }
        $rules = ['name' => ['required', 'string', 'max:'.($this->categories ? 150 : 200)], 'description' => ['nullable', 'string', 'max:5000'], 'is_active' => ['required', 'boolean']];
        if ($this->categories) {
            $rules['code'] = ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('item_categories', 'code')->ignore($id)];
        } else {
            $rules += [
                'item_code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('items', 'item_code')->ignore($id)],
                'item_category_id' => ['required', 'integer', 'exists:item_categories,id'],
                'item_type' => ['required', Rule::in(['medicine', 'consumable', 'laboratory', 'equipment', 'general'])],
                'unit' => ['required', 'string', 'max:50'], 'purchase_cost' => ['required', 'numeric', 'min:0', 'max:9999999999.9999', 'decimal:0,4'],
                'selling_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.9999', 'decimal:0,4'],
                'track_batch' => ['required', 'boolean'], 'track_expiry' => ['required', 'boolean'], 'is_stock_item' => ['required', 'boolean'],
            ];
        }
        $input = $request->all();
        foreach (['name', 'unit', 'description', 'code', 'item_code'] as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $input[$field] = trim($input[$field]);
            }
        }
        if (isset($input['code'])) {
            $input['code'] = strtoupper($input['code']);
        }
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $validator->errors()], 422);
        }
        try {
            $data = $validator->validated();
            DB::transaction(function () use ($id, $model, $data) {
                if ($id) {
                    $model = $this->model()::lockForUpdate()->findOrFail($id);
                }
                $autoCode = ! $this->categories && ! $id && empty($data['item_code']);
                if (! $this->categories) {
                    $category = ItemCategory::lockForUpdate()->findOrFail($data['item_category_id']);
                    if ($data['is_active'] && ! $category->is_active) {
                        throw new \DomainException('An active item requires an active category.');
                    }
                    if ($id && $model->purchaseRequestItems()->exists() && ($model->item_code !== ($data['item_code'] ?? $model->item_code) || $model->unit !== $data['unit'])) {
                        throw new \DomainException('Item code and unit cannot change after a purchase request references this item.');
                    }
                    // A random short reservation fits the column; auto-increment ID provides final concurrency-safe numbering.
                    if (! $id && empty($data['item_code'])) {
                        $data['item_code'] = 'TMP-'.bin2hex(random_bytes(12));
                    }
                    if ($id && empty($data['item_code'])) {
                        $data['item_code'] = $model->item_code;
                    }
                }
                $model->fill($data)->save();
                if ($autoCode) {
                    $model->update(['item_code' => 'ITM-'.str_pad((string) $model->id, 5, '0', STR_PAD_LEFT)]);
                }
            }, 3);

            return response()->json(['success' => true, 'message' => 'Saved successfully.', 'data' => ['id' => $model->id]], $id ? 200 : 201);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function toggleStatus(Request $request, int $record)
    {
        abort_unless($this->allowed($request, 'can_edit'), 403);
        try {
            DB::transaction(function () use ($record) {
                $model = $this->model()::lockForUpdate()->findOrFail($record);
                if (! $this->categories && ! $model->is_active && ! $model->category->is_active) {
                    throw new \DomainException('Activate the category before activating this item.');
                }
                $model->update(['is_active' => ! $model->is_active]);
            });

            return response()->json(['success' => true, 'message' => 'Status updated.']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (ModelNotFoundException) {
            return response()->json(['message'=>'Record not found.'],404);
        } catch (Throwable $e) {
            return $this->failure($e);
        }
    }

    public function categories(Request $request)
    {
        abort_unless($this->allowed($request, 'can_view') || $this->allowed($request, 'can_create') || $this->allowed($request, 'can_edit'), 403);
        $query = ItemCategory::where('is_active', true);
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.addcslashes(mb_substr($request->input('q'), 0, 100), '%_\\').'%');
        }
        $page = $query->orderBy('name')->paginate(20, ['id', 'name'], 'page', max(1, (int) $request->input('page', 1)));

        return response()->json(['results' => $page->map(fn ($c) => ['id' => $c->id, 'text' => $c->name]), 'pagination' => ['more' => $page->hasMorePages()]]);
    }

    private function failure(Throwable $e)
    {
        Log::error('Item master operation failed', ['exception' => $e]);
        $constraint = $e instanceof QueryException && in_array((string) $e->getCode(), ['23000', '23505'], true);

        return response()->json(['success' => false, 'message' => $constraint ? 'This code or related record conflicts with existing data.' : 'Unable to complete the operation. Please try again.'], $constraint ? 409 : 500);
    }
}
