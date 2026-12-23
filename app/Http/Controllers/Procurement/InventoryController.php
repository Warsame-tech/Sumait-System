<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\Store;
use App\Models\User;
use App\Services\Procurement\InventoryAccess;
use App\Services\Procurement\InventoryLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryAccess $access, private readonly InventoryLedgerService $ledger) {}

    public function index(Request $r)
    {
        $this->access->stores($r->user());

        return redirect()->route('procurement.stock-movements.index', $r->query());
    }

    private function filters(Request $r): array
    {
        $d = Validator::make($r->all(), ['store_id' => ['nullable', 'integer', 'exists:stores,id'], 'item_id' => ['nullable', 'integer', 'exists:items,id'], 'movement_type' => ['nullable', Rule::in(array_keys(InventoryMovement::TYPES))],
            'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')], 'reference' => ['nullable', 'string', 'max:100'], 'search.value' => ['nullable', 'string', 'max:100'],
            'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'], 'order.0.column' => ['nullable', 'integer', 'between:0,10'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
        if (isset($d['store_id']) && ! $this->access->stores($r->user())->whereKey($d['store_id'])->exists()) {
            throw new AuthorizationException('This store is outside your inventory access.');
        }

        return $d;
    }

    public function balances(Request $r)
    {
        return $this->safe(function () use ($r) {
            $stores = $this->access->stores($r->user())->select('id');
            $d = $this->filters($r);
            $this->ledger->assertReady();
            $base = $this->ledger->balancesQuery()->whereIn('m.store_id', $stores);
            $total = DB::query()->fromSub(clone $base, 'balances')->count();
            if (isset($d['store_id'])) {
                $base->where('m.store_id', $d['store_id']);
            }if (isset($d['item_id'])) {
                $base->where('m.item_id', $d['item_id']);
            }
            if (isset($d['date_to'])) {
                $base->whereDate('m.movement_date', '<=', $d['date_to']);
            }
            $q = DB::query()->fromSub($base, 'balances');
            $term = trim($r->input('search.value', ''));
            if ($term !== '') {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(function ($q) use ($term) {
                    foreach (['store_name', 'store_code', 'item_code', 'item_name', 'unit', 'batch_no', 'expiry_date'] as $f) {
                        $q->orWhere($f, 'like', $term);
                    }
                });
            }
            if (! empty($d['reference'])) {
                $q->whereIn('id', DB::table('inventory_movements')->where('reference_no', 'like', '%'.addcslashes($d['reference'], '%_\\').'%')->select('inventory_batch_id'));
            }
            $date = $d['date_to'] ?? now('Africa/Mogadishu')->toDateString();
            $q->select('balances.*')->selectRaw('CASE WHEN expiry_date IS NOT NULL AND DATE(expiry_date) <= ? THEN 0 ELSE on_hand_quantity END AS available_quantity', [$date]);
            $columns = ['store_name', 'item_code', 'item_name', 'unit', 'batch_no', 'expiry_date', 'on_hand_quantity', 'available_quantity', 'unit_inventory_cost', 'total_inventory_value'];
            $sort = $columns[(int) $r->input('order.0.column', 1)] ?? 'item_code';
            if ($sort === 'unit_inventory_cost') {
                $q->orderByRaw('CASE WHEN on_hand_quantity = 0 THEN 0 ELSE total_inventory_value / on_hand_quantity END '.($r->input('order.0.dir') === 'desc' ? 'DESC' : 'ASC'));
            } else {
                $q->orderBy($sort, $r->input('order.0.dir') === 'desc' ? 'desc' : 'asc');
            }
            $filtered = (clone $q)->count();
            $rows = $q->orderBy('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get();
            foreach ($rows as $b) {
                $qty = BigDecimal::of($b->on_hand_quantity);
                $b->on_hand_quantity = (string) $qty->toScale(3);
                $b->available_quantity = (string) BigDecimal::of($b->available_quantity)->toScale(3);
                $b->total_inventory_value = (string) BigDecimal::of($b->total_inventory_value)->toScale(2);
                $b->unit_inventory_cost = $qty->isZero() ? '0.0000' : (string) BigDecimal::of($b->total_inventory_value)->dividedBy($qty, 4, RoundingMode::HALF_UP);
            }

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $rows]);
        });
    }

    public function movements(Request $r)
    {
        return $this->safe(function () use ($r) {
            $stores = $this->access->stores($r->user())->select('id');
            $d = $this->filters($r);
            $this->ledger->assertReady();
            $q = InventoryMovement::with(['store:id,store_code,name', 'batch', 'postedBy:id,username'])->whereIn('store_id', $stores);
            $total = (clone $q)->count();
            foreach (['store_id', 'item_id', 'movement_type'] as $f) {
                if (isset($d[$f])) {
                    $q->where($f, $d[$f]);
                }
            }
            if (isset($d['date_from'])) {
                $q->whereDate('movement_date', '>=', $d['date_from']);
            }if (isset($d['date_to'])) {
                $q->whereDate('movement_date', '<=', $d['date_to']);
            }
            if (! empty($d['reference'])) {
                $q->where('reference_no', 'like', '%'.addcslashes($d['reference'], '%_\\').'%');
            }
            $term = trim($r->input('search.value', ''));
            if ($term !== '') {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($q) => $q->where('reference_no', 'like', $term)->orWhere('item_code', 'like', $term)->orWhere('item_name', 'like', $term)->orWhere('movement_type', 'like', $term)->orWhereHas('batch', fn ($b) => $b->where('batch_no', 'like', $term))->orWhereHas('store', fn ($s) => $s->where('name', 'like', $term))->orWhereHas('postedBy', fn ($u) => $u->where('username', 'like', $term)));
            }
            $filtered = (clone $q)->count();
            $sort = ['movement_date', 'reference_no', 'movement_type', Store::select('name')->whereColumn('stores.id', 'inventory_movements.store_id'), 'item_name', InventoryBatch::select('batch_no')->whereColumn('inventory_batches.id', 'inventory_movements.inventory_batch_id'), 'quantity', 'quantity', 'unit_acquisition_cost', 'total_value', User::select('username')->whereColumn('users.id', 'inventory_movements.posted_by')][(int) $r->input('order.0.column', 0)] ?? 'movement_date';
            $rows = $q->orderBy($sort, $r->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get();

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $rows]);
        });
    }

    public function show(Request $r, int $movement)
    {
        return $this->safe(function () use ($r, $movement) {
            $stores = $this->access->stores($r->user());
            $m = InventoryMovement::with(['batch', 'store:id,store_code,name', 'postedBy:id,username', 'journal:id,journal_number,status,total_debit,total_credit', 'reversalOf:id,reference_no,movement_type'])->findOrFail($movement);
            if (! $stores->whereKey($m->store_id)->exists()) {
                throw new AuthorizationException('This store is outside your inventory access.');
            }

            return response()->json(['data' => $m]);
        });
    }

    public function lookups(Request $r, string $kind)
    {
        return $this->safe(function () use ($r, $kind) {
            $stores = $this->access->stores($r->user());
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            $q = $kind === 'stores' ? $stores->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('store_code', 'like', $term))->orderBy('name') : Item::whereIn('id', InventoryMovement::whereIn('store_id', $stores->select('id'))->select('item_id'))->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('item_code', 'like', $term))->orderBy('name');
            $page = $q->paginate(20, ['*'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($v) => ['id' => $v->id, 'text' => ($kind === 'stores' ? $v->store_code : $v->item_code).' — '.$v->name]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    private function safe(callable $fn)
    {
        try {
            return $fn();
        } catch (AuthorizationException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Correct the inventory filters.', 'errors' => $e->errors()], 422);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Movement not found.'], 404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Inventory operation failed', ['user_id' => auth()->id(), 'exception' => $e]);

            return response()->json(['message' => 'Unable to load inventory. Please refresh or contact the administrator.'], 500);
        }
    }
}
