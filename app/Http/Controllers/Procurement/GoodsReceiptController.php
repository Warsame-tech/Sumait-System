<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\AccountingAuditLog;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Store;
use App\Services\PermissionService;
use App\Services\Procurement\GoodsReceiptWorkflowService;
use App\Services\Procurement\ReceiptStockLedger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class GoodsReceiptController extends Controller
{
    public function __construct(private readonly GoodsReceiptWorkflowService $workflow) {}

    private function can(Request $r, string $ability): bool
    {
        return app(PermissionService::class)->can($r->user(), 'procurement.goods-receipts.index', $ability);
    }

    public function index(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
                return view('procurement.goods-receipts.index', ['canCreate' => $this->can($r, 'can_create'), 'canEdit' => $this->can($r, 'can_edit'), 'canVerify' => $this->can($r, 'can_verify'), 'canPost' => $this->can($r, 'can_post'), 'canReverse' => $this->can($r, 'can_reverse'), 'defaultStore' => Store::active()->where('is_default_receiving', true)->first(['id', 'store_code', 'name'])]);
            }
            $d = Validator::make($r->all(), ['status' => ['nullable', Rule::in(['draft', 'verified', 'posted', 'cancelled', 'reversed'])], 'store_id' => ['nullable', 'integer', 'exists:stores,id'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')], 'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'], 'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])]])->validate();
            $q = GoodsReceipt::query();
            $total = $q->count();
            foreach (['status', 'store_id'] as $f) {
                if ($r->filled($f)) {
                    $q->where($f, $d[$f]);
                }
            }
            if ($r->filled('date_from')) {
                $q->whereDate('receipt_date', '>=', $d['date_from']);
            }if ($r->filled('date_to')) {
                $q->whereDate('receipt_date', '<=', $d['date_to']);
            }
            $term = trim($r->input('search.value', ''));
            if ($term !== '') {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(function ($q) use ($term) {
                    foreach (['grn_no', 'po_no', 'supplier_name', 'store_name', 'delivery_reference'] as $f) {
                        $q->orWhere($f, 'like', $term);
                    }
                });
            }
            $filtered = (clone $q)->count();
            $sort = ['grn_no', 'receipt_date', 'po_no', 'supplier_name', 'store_name', 'items_count', 'accepted_value', 'status'][(int) $r->input('order.0.column', 0)] ?? 'grn_no';

            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'summary' => GoodsReceipt::selectRaw('status, COUNT(*) AS count')->groupBy('status')->pluck('count', 'status'), 'data' => $q->withCount('items')->orderBy($sort, $r->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get()]);
        });
    }

    public function show(Request $r, int $goodsReceipt)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($goodsReceipt, $r) {
            $grn = GoodsReceipt::with(['items', 'journal.lines.account', 'reversalJournal'])->findOrFail($goodsReceipt);

            $stockAccess=true;
            if (\Illuminate\Support\Facades\Schema::hasTable('inventory_movements')) {
                try {$stockAccess=app(\App\Services\Procurement\InventoryAccess::class)->stores($r->user())->whereKey($grn->store_id)->exists();}
                catch (AuthorizationException) {$stockAccess=false;}
            }
            return response()->json(['stock_balances_access'=>$stockAccess, 'data' => $grn, 'movements' => app(ReceiptStockLedger::class)->movements($grn->id), 'stock_balances' => $stockAccess ? app(ReceiptStockLedger::class)->balances($grn->store_id) : [], 'audit' => AccountingAuditLog::where('record_type', GoodsReceipt::class)->where('record_id', $grn->id)->orderBy('id')->get(['action', 'user_id', 'created_at', 'after_data'])]);
        });
    }

    public function store(Request $r)
    {
        return $this->save($r);
    }

    public function update(Request $r, int $goodsReceipt)
    {
        return $this->save($r, $goodsReceipt);
    }

    private function save(Request $r, ?int $id = null)
    {
        return $this->safe($r, function () use ($r, $id) {
            $grn = $this->workflow->save($r->user(), $r->all(), $id);

            return response()->json(['message' => $grn->grn_no.' saved.', 'data' => ['id' => $grn->id, 'grn_no' => $grn->grn_no]], $id ? 200 : 201);
        });
    }

    public function action(Request $r, int $goodsReceipt, string $action)
    {
        return $this->safe($r, function () use ($r, $goodsReceipt, $action) {
            $grn = $this->workflow->decide($r->user(), $goodsReceipt, $action, $r->all());

            return response()->json(['message' => $grn->grn_no.' '.str_replace('_', ' ', $grn->status).'.', 'status' => $grn->status, 'journal_entry_id' => $grn->journal_entry_id]);
        });
    }

    public function purchaseOrders(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']])->validate();
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            $q = PurchaseOrder::whereIn('status', ['approved', 'partially_received'])->where('currency_code', 'USD')->whereHas('items', fn ($q) => $q->whereHas('item', fn ($i) => $i->where('is_stock_item', true))->whereRaw("purchase_order_items.quantity > COALESCE((SELECT SUM(gri.accepted_quantity) FROM goods_receipt_items gri INNER JOIN goods_receipts gr ON gr.id = gri.goods_receipt_id WHERE gri.purchase_order_item_id = purchase_order_items.id AND gr.status IN ('draft','verified','posted')), 0)"))
                ->where(fn ($q) => $q->where('po_no', 'like', $term)->orWhere('pr_no', 'like', $term)->orWhere('supplier_name', 'like', $term)->orWhere('department_name', 'like', $term));
            $page = $q->orderByDesc('id')->paginate(20, ['id', 'po_no', 'pr_no', 'supplier_name', 'department_name'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($p) => ['id' => $p->id, 'text' => $p->po_no.' | '.$p->pr_no.' | '.$p->supplier_name.' | '.$p->department_name]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    public function purchaseOrderDetails(Request $r, int $purchaseOrder)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r, $purchaseOrder) {
            $d = Validator::make($r->all(), ['goods_receipt_id' => ['nullable', 'integer', 'exists:goods_receipts,id']])->validate();
            $exclude = $d['goods_receipt_id'] ?? null;
            if ($exclude) {
                $g = GoodsReceipt::findOrFail($exclude);
                if ($g->status !== 'draft' || $g->purchase_order_id !== $purchaseOrder) {
                    throw new \DomainException('Only this PO’s matching draft allocation may be excluded.');
                }
            }
            $po = PurchaseOrder::with('items.item')->findOrFail($purchaseOrder);
            if (! in_array($po->status, ['approved', 'partially_received'], true)) {
                throw new \DomainException('Select an approved or partially received PO.');
            }
            foreach ($po->items as $line) {
                $line->setAttribute('allocation', $this->workflow->allocation($line->id, $exclude));
                $line->setAttribute('agreed_unit_cost', $this->workflow->agreedCost($line));
                $line->withoutInternalPricing();
            }

return response()->json(['data' => $po]);
        });
    }

    public function stores(Request $r)
    {
        abort_unless($this->can($r, 'can_view'), 403);

        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'history' => ['nullable', 'boolean']])->validate();
            $term = '%'.addcslashes($d['q'] ?? '', '%_\\').'%';
            $q = Store::query();
            if (! ($d['history'] ?? false)) {
                $q->active();
            }$page = $q->where(fn ($q) => $q->where('store_code', 'like', $term)->orWhere('name', 'like', $term))->orderByDesc('is_default_receiving')->orderBy('name')->paginate(20, ['id', 'store_code', 'name', 'is_active'], 'page', $d['page'] ?? 1);

            return response()->json(['results' => $page->map(fn ($s) => ['id' => $s->id, 'text' => $s->store_code.' — '.$s->name.($s->is_active ? '' : ' (inactive)')]), 'pagination' => ['more' => $page->hasMorePages()]]);
        });
    }

    private function safe(Request $r, callable $fn)
    {
        try {
            return $fn();
        } catch (ValidationException $e) {
            return response()->json(['message' => 'Correct the receipt or filters.', 'errors' => $e->errors()], 422);
        } catch (AuthorizationException) {
            return response()->json(['message' => 'Goods Receipt permission is required.'], 403);
        } catch (ModelNotFoundException) {
            return response()->json(['message' => 'Record not found.'],404);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()],422);
        } catch (Throwable $e) {
            Log::error('Goods Receipt operation failed',['user_id' => $r->user()?->id, 'exception' => $e]);

            return response()->json(['message' => 'The Goods Receipt operation could not be completed. Refresh and try again.'],500);
        }
    }
}
