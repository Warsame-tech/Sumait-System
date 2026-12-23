<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\{InventoryMovement, Item, ItemCategory, Store};
use App\Services\Procurement\{InventoryAccess, InventoryLedgerService, StockMovementReportService};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Log, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class StockMovementController extends Controller
{
    public function __construct(private readonly InventoryAccess $access, private readonly InventoryLedgerService $ledger, private readonly StockMovementReportService $report) {}

    private function filters(Request $r): array
    {
        return Validator::make($r->all(), ['store_id' => ['nullable', 'integer', 'exists:stores,id'], 'item_category_id' => ['nullable', 'integer', 'exists:item_categories,id'], 'item_search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')],
            'currency_code' => ['nullable', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'], 'search.value' => ['nullable', 'string', 'max:100'], 'draw' => ['nullable', 'integer', 'min:0'], 'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
    }

    public function index(Request $r)
    {
        return $this->safe(function () use ($r) {
            $stores = $this->access->stores($r->user());
            if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
                return view('procurement.stock-movements.index', ['stores' => $stores->orderBy('name')->get(['id','store_code','name']), 'categories' => ItemCategory::orderBy('name')->get(['id','name']), 'canViewTransfers' => app(\App\Services\PermissionService::class)->can($r->user(), 'procurement.store-transfers.index', 'can_view')]);
            }
            $d = $this->filters($r);
            if (! empty($d['store_id']) && ! (clone $stores)->whereKey($d['store_id'])->exists()) { throw new AuthorizationException('This store is outside your inventory access.'); }
            $this->ledger->assertReady();
            $permitted = $stores->select('id');
            $permittedIds = (clone $permitted)->pluck('id')->all();
            $total = $this->report->directory(clone $permitted)->count();
            $q = $this->report->directory($permitted, $d);
            if (! empty($d['store_id'])) { $q->where('c.store_id', $d['store_id']); }
            if (! empty($d['item_category_id'])) { $q->where('i.item_category_id', $d['item_category_id']); }
            foreach ([trim($d['item_search'] ?? ''), trim($d['search']['value'] ?? '')] as $term) {
                if ($term !== '') {
                    $like = '%'.addcslashes($term, '%_\\').'%';
                    $q->where(fn ($q) => $q->where('i.item_code', 'like', $like)->orWhere('i.name', 'like', $like)->orWhere('cat.name', 'like', $like)->orWhere('s.name', 'like', $like));
                }
            }
            $filtered = (clone $q)->count();
            $sort = ['i.item_code','cat.name','i.unit','s.name','a.quantity_in','a.quantity_out','c.current_balance'][(int) ($d['order'][0]['column'] ?? 0)] ?? 'i.item_code';
            $rows = $q->orderBy($sort, ($d['order'][0]['dir'] ?? '') === 'desc' ? 'desc' : 'asc')->orderBy('c.store_id')->orderBy('c.item_id')->orderBy('c.currency_code')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get();
            foreach ($rows as $row) { foreach (['quantity_in'=>3,'quantity_out'=>3,'current_balance'=>3,'stock_value'=>2] as $field=>$scale) { $row->$field = $this->report->decimal($row->$field, $scale); } }
            return response()->json(['draw'=>(int) ($d['draw'] ?? 0),'recordsTotal'=>$total,'recordsFiltered'=>$filtered,'data'=>$rows,'pending_transfers'=>$this->report->pendingTransfers($permittedIds, $d),'balance_basis'=>'Current balance includes all posted movements. Date filters apply only to movement activity.']);
        });
    }

    private function cardScope(Request $r, int $store, int $item): array
    {
        $stores = $this->access->stores($r->user());
        if (! $stores->whereKey($store)->exists()) { throw new AuthorizationException('This store is outside your inventory access.'); }
        $d = $this->filters($r);
        $this->ledger->assertReady();
        $currency = $d['currency_code'] ?? 'USD';
        if (! InventoryMovement::where('store_id', $store)->where('item_id', $item)->where('currency_code', $currency)->exists()) { abort(404, 'No posted history for this item and store.'); }
        return [$d, $currency];
    }

    private function summary(int $store, int $item, string $currency, array $filters): array
    {
        $base = DB::table('inventory_movements')->where('store_id', $store)->where('item_id', $item)->where('currency_code', $currency);
        $totals = (clone $base)->selectRaw('SUM(quantity) as current_balance, SUM(total_value) as stock_value')->first();
        $opening = ! empty($filters['date_from']) ? (clone $base)->whereDate('movement_date', '<', $filters['date_from'])->sum('quantity') : 0;
        $closing = ! empty($filters['date_to']) ? (clone $base)->whereDate('movement_date', '<=', $filters['date_to'])->sum('quantity') : $totals->current_balance;
        $batches = $this->ledger->balancesQuery()->where('m.store_id', $store)->where('m.item_id', $item)->where('m.currency_code', $currency)->orderBy('b.expiry_date')->orderBy('b.id')->get();
        foreach ($batches as $batch) { $batch->on_hand_quantity = $this->report->decimal($batch->on_hand_quantity, 3); $batch->total_inventory_value = $this->report->decimal($batch->total_inventory_value, 2); }
        return ['item'=>Item::with('category:id,name')->findOrFail($item), 'store'=>Store::findOrFail($store)->only(['id','store_code','name']), 'currency_code'=>$currency,
            'current_balance'=>$this->report->decimal($totals->current_balance, 3), 'stock_value'=>$this->report->decimal($totals->stock_value, 2), 'opening_balance'=>$this->report->decimal($opening, 3), 'period_closing_balance'=>$this->report->decimal($closing, 3), 'batches'=>$batches, 'date_from'=>$filters['date_from'] ?? null, 'date_to'=>$filters['date_to'] ?? null];
    }

    public function card(Request $r, int $store, int $item)
    {
        return $this->safe(function () use ($r, $store, $item) {
            [$d, $currency] = $this->cardScope($r, $store, $item);
            $data = $this->summary($store,$item,$currency,$d);
            $data['locations'] = $this->report->locations($this->access->stores($r->user())->pluck('id')->all(), $item, $currency);
            return response()->json(['data'=>$data]);
        });
    }

    public function transactions(Request $r, int $store, int $item)
    {
        return $this->safe(function () use ($r, $store, $item) {
            [$d,$currency] = $this->cardScope($r,$store,$item);
            $history = $this->report->history($store,$item,$currency);
            $total = (clone $history)->count();
            $q = $this->report->filterHistory($history,$d);
            $count = (clone $q)->count();
            $rows = $q->orderBy('movement_date')->orderBy('posted_at')->orderBy('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get();
            return response()->json(['draw'=>(int) ($d['draw'] ?? 0),'recordsTotal'=>$total,'recordsFiltered'=>$count,'data'=>$this->report->formatHistory($rows)]);
        });
    }

    public function printData(Request $r, int $store, int $item)
    {
        return $this->safe(fn () => DB::transaction(function () use ($r,$store,$item) {
            [$d,$currency] = $this->cardScope($r,$store,$item);
            $q = $this->report->filterHistory($this->report->history($store,$item,$currency),$d);
            if ((clone $q)->count() > 2000) { throw new \DomainException('Select a shorter date range or search to print up to 2,000 transactions.'); }
            return response()->json(['data'=>$this->summary($store,$item,$currency,$d), 'transactions'=>$this->report->formatHistory($q->orderBy('movement_date')->orderBy('posted_at')->orderBy('id')->get()), 'search'=>$d['search']['value'] ?? '', 'printed_at'=>now('Africa/Mogadishu')->format('d M Y H:i')]);
        }));
    }

    private function safe(callable $fn)
    {
        try { return $fn(); }
        catch (AuthorizationException $e) { return response()->json(['message'=>$e->getMessage()],403); }
        catch (ValidationException $e) { return response()->json(['message'=>'Check the report filters.','errors'=>$e->errors()],422); }
        catch (ModelNotFoundException) { return response()->json(['message'=>'Item or store not found.'],404); }
        catch (\DomainException $e) { return response()->json(['message'=>$e->getMessage()],422); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { return response()->json(['message'=>$e->getMessage()],$e->getStatusCode()); }
        catch (\Throwable $e) { Log::error('Stock Movement report failed',['exception'=>$e,'user_id'=>auth()->id()]); return response()->json(['message'=>'Unable to load the stock report. Refresh and try again.'],500); }
    }
}
