<?php

namespace App\Http\Controllers\Procurement;

use App\Http\Controllers\Controller;
use App\Models\{AccountingAuditLog, InventoryMovement, Store, StoreTransfer};
use App\Services\PermissionService;
use App\Services\Procurement\StoreTransferWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Log, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class StoreTransferController extends Controller
{
    public function __construct(private readonly StoreTransferWorkflowService $workflow) {}

    public function index(Request $r)
    {
        $this->workflow->authorize($r->user(), 'can_view');
        if (! $r->expectsJson() && ! $r->ajax() && ! $r->has('draw')) {
            $permissions = [];
            foreach (['can_create', 'can_edit', 'can_approve', 'can_post'] as $ability) { $permissions[$ability] = app(PermissionService::class)->can($r->user(), StoreTransferWorkflowService::ROUTE, $ability); }
            return view('procurement.store-transfers.index', ['permissions' => $permissions, 'stores' => Store::orderBy('name')->get(['id', 'name', 'store_code', 'is_active'])]);
        }
        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), [
                'status' => ['nullable', Rule::in(StoreTransfer::STATUSES)], 'source_store_id' => ['nullable', 'integer', 'exists:stores,id'], 'destination_store_id' => ['nullable', 'integer', 'exists:stores,id'],
                'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($r->filled('date_from'), 'after_or_equal:date_from')],
                'length' => ['nullable', 'integer', Rule::in([10, 25, 50, 100])], 'start' => ['nullable', 'integer', 'min:0'], 'draw' => ['nullable', 'integer', 'min:0'],
                'search.value' => ['nullable', 'string', 'max:100'], 'order.0.column' => ['nullable', 'integer', 'between:0,8'], 'order.0.dir' => ['nullable', Rule::in(['asc', 'desc'])],
            ])->validate();
            $q = StoreTransfer::query();
            $total = $q->count();
            foreach (['status', 'source_store_id', 'destination_store_id'] as $f) { if ($r->filled($f)) { $q->where($f, $d[$f]); } }
            if ($r->filled('date_from')) { $q->whereDate('transfer_date', '>=', $d['date_from']); }
            if ($r->filled('date_to')) { $q->whereDate('transfer_date', '<=', $d['date_to']); }
            if ($term = trim($r->input('search.value', ''))) {
                $term = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($q) => $q->where('transfer_no', 'like', $term)->orWhere('source_store_name', 'like', $term)->orWhere('destination_store_name', 'like', $term));
            }
            $filtered = (clone $q)->count();
            $sort = ['transfer_no', 'transfer_date', 'source_store_name', 'destination_store_name', 'items_count', 'total_value', 'status'][(int) $r->input('order.0.column', 0)] ?? 'transfer_no';
            return response()->json(['draw' => (int) ($d['draw'] ?? 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $q->withCount('items')->orderBy($sort, $r->input('order.0.dir') === 'asc' ? 'asc' : 'desc')->orderByDesc('id')->offset($d['start'] ?? 0)->limit($d['length'] ?? 10)->get(),
                'summary' => StoreTransfer::selectRaw('status, COUNT(*) AS count, SUM(total_value) AS value')->groupBy('status')->get()->keyBy('status')]);
        });
    }

    public function batches(Request $r)
    {
        $this->workflow->authorize($r->user(), 'can_view');
        return $this->safe($r, function () use ($r) {
            $d = Validator::make($r->all(), ['store_id' => ['required', 'integer', 'exists:stores,id']])->validate();
            return response()->json(['data' => $this->workflow->available($d['store_id'])]);
        });
    }

    public function show(Request $r, int $storeTransfer)
    {
        $this->workflow->authorize($r->user(), 'can_view');
        return $this->safe($r, fn () => response()->json([
            'data' => StoreTransfer::with(['items', 'dispatchJournal.lines.account', 'receiptJournal.lines.account'])->findOrFail($storeTransfer),
            'movements' => InventoryMovement::with(['store:id,name', 'batch'])->where('source_type', 'store_transfer')->where('source_id', $storeTransfer)->orderBy('id')->get(),
            'audit' => AccountingAuditLog::where('record_type', StoreTransfer::class)->where('record_id', $storeTransfer)->orderBy('id')->get(['action', 'created_at', 'user_id']),
        ]));
    }

    public function store(Request $r) { return $this->save($r); }
    public function update(Request $r, int $storeTransfer) { return $this->save($r, $storeTransfer); }
    private function save(Request $r, ?int $id = null)
    {
        return $this->safe($r, function () use ($r, $id) {
            $t = $this->workflow->save($r->user(), $r->all(), $id);
            return response()->json(['message' => $t->transfer_no.' saved.', 'data' => $t], $id ? 200 : 201);
        });
    }
    public function action(Request $r, int $storeTransfer, string $action)
    {
        return $this->safe($r, fn () => response()->json(['message' => 'Transfer updated.', 'data' => $this->workflow->decide($r->user(), $storeTransfer, $action, $r->all())]));
    }

    private function safe(Request $r, callable $fn)
    {
        try { return $fn(); }
        catch (ValidationException $e) { return response()->json(['message' => 'Check the transfer details.', 'errors' => $e->errors()], 422); }
        catch (AuthorizationException) { return response()->json(['message' => 'Store Transfer permission is required.'], 403); }
        catch (ModelNotFoundException) { return response()->json(['message' => 'Record not found.'], 404); }
        catch (\DomainException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        catch (\Throwable $e) {
            Log::error('Store Transfer operation failed', ['user_id' => $r->user()?->id, 'exception' => $e]);
            return response()->json(['message' => 'The transfer could not be completed. Refresh and try again.'], 500);
        }
    }
}
