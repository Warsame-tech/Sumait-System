<?php

use App\Models\AccountingPeriod;
use App\Models\Currency;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FiscalYear;
use App\Models\GoodsReceipt;
use App\Models\Group;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalEntry;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Store;
use App\Models\Submenu;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Models\User;
use App\Models\StoreTransfer;
use App\Models\AccountingSetting;
use App\Models\Account;
use App\Services\Procurement\StoreTransferWorkflowService;
use Database\Seeders\StoreTransferMenuSeeder;
use App\Services\Procurement\InventoryLedgerService;
use App\Services\Procurement\ReceiptStockLedger;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountTypeSeeder;
use Database\Seeders\GoodsReceiptMenuSeeder;
use Database\Seeders\HospitalChartOfAccountsSeeder;
use Database\Seeders\InventoryMenuSeeder;
use Database\Seeders\ProcurementMasterSeeder;
use Database\Seeders\PurchaseOrderMenuSeeder;
use Database\Seeders\QuotationMenuSeeder;
use Database\Seeders\RfqMenuSeeder;
use Database\Seeders\StoreManagementSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) {
        (require $path)->up();
    }
    foreach (['2026_10_25_105302_create_purchase_requests_table.php', '2026_10_25_105304_create_purchase_request_items_table.php'] as $file) {
        (require database_path('migrations/'.$file))->up();
    }
    (require database_path('migrations/2026_10_25_120000_create_shared_item_master.php'))->up();
    (require database_path('migrations/2026_10_25_120100_link_purchase_request_items.php'))->up();
    (require database_path('migrations/2026_10_25_140000_add_purchase_request_annual_sequences.php'))->up();
    (require database_path('migrations/2026_10_26_100000_preserve_legacy_purchase_request_numbers.php'))->up();
    $this->travelTo(CarbonImmutable::parse('2026-10-25 12:00:00'));
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->seed(ProcurementMasterSeeder::class);
    $this->seed(PurchaseRequestApprovalMenuSeeder::class);
    $this->user = User::create(['username' => 'requester', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->approver = User::create(['username' => 'approver', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    (require database_path('migrations/2026_10_26_080000_create_suppliers_table.php'))->up();
    (require database_path('migrations/2026_10_26_120000_create_rfq_management_tables.php'))->up();
    $this->seed(RfqMenuSeeder::class);
    Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_base' => true, 'is_active' => true]);
    (require database_path('migrations/2026_10_26_140000_create_supplier_quotations.php'))->up();
    $this->seed(QuotationMenuSeeder::class);
    (require database_path('migrations/2026_10_26_160000_create_purchase_order_management.php'))->up();
    (require database_path('migrations/2026_10_28_080000_add_purchase_order_price_snapshots.php'))->up();
    $this->seed(PurchaseOrderMenuSeeder::class);
    (require database_path('migrations/2026_10_26_180000_create_stores_master.php'))->up();
    (require database_path('migrations/2026_10_26_200000_create_goods_receipt_management.php'))->up();
    $this->seed(AccountTypeSeeder::class);
    $this->seed(HospitalChartOfAccountsSeeder::class);
    $this->seed(StoreManagementSeeder::class);
    $this->seed(GoodsReceiptMenuSeeder::class);
    $this->year = FiscalYear::create(['code' => 'FY2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    $this->period = AccountingPeriod::create(['fiscal_year_id' => $this->year->id, 'period_number' => 1, 'code' => 'FY2026-P01', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Laboratory', 'code' => 'LAB', 'department_type' => 'diagnostic', 'is_active' => true]);
    $this->category = ItemCategory::where('code', 'LAB')->firstOrFail();
    $this->itemPayload = ['name' => 'Synthetic Test Supply', 'item_category_id' => $this->category->id, 'item_type' => 'laboratory', 'unit' => 'piece', 'purchase_cost' => '2.3456', 'selling_price' => '4.1234', 'track_batch' => false, 'track_expiry' => false, 'is_stock_item' => true, 'is_active' => true];
    $this->item = Item::create([...$this->itemPayload, 'item_code' => 'TEST-001']);
    $this->item2 = Item::create([...$this->itemPayload, 'item_code' => 'TEST-002', 'name' => 'Second Test Supply']);
    $this->payload = ['request_date' => '2026-10-25', 'department_id' => $this->department->id, 'priority' => 'normal', 'required_date' => '2026-10-30', 'remarks' => 'Test request',
        'items' => [['item_id' => $this->item->id, 'quantity' => '100', 'estimated_unit_cost' => '2.3456'], ['item_id' => $this->item2->id, 'quantity' => '30', 'estimated_unit_cost' => '1.0000']]];
});

function transferGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function transferGrnQuoteFixture($test): array
{
    $f = transferGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function transferGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function transferGrnQuotePost($test, $payload)
{
    return $test->postJson(transferGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function transferGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function transferGrnAwardFixture($test): array
{
    $f = transferGrnQuoteFixture($test);
    $id = transferGrnQuotePost($test, $f['quote']);
    transferGrnQuoteAct($test, $id, 'submit')->assertOk();
    transferGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    transferGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function transferGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function transferGrnPoSave($test, $data)
{
    return $test->postJson(transferGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function transferGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(transferGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function transferGrnFixture($test)
{
    $f = transferGrnAwardFixture($test);
    $poId = transferGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    transferGrnPoDecision($test, $poId, 'submit')->assertOk();
    transferGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function transferGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function transferGrnSave($test, $data)
{
    return $test->postJson(transferGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function transferGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(transferGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function installTransferInventoryLedger($test)
{
    (require database_path('migrations/2026_10_26_220000_create_inventory_ledger.php'))->up();
    $test->seed(InventoryMenuSeeder::class);
}
function transferInventoryUrl($action = 'index', $params = [])
{
    return route('procurement.inventory.'.$action, $params);
}
function transferHistoricalReceipt($test)
{
    $f = transferGrnFixture($test);
    DB::table('purchase_order_items')->where('id', $f['order']->items[0]->id)->update(['quantity' => '700.000', 'unit_purchase_price' => '0.3400', 'discount' => 0, 'tax' => 0, 'line_total' => '238.0000']);
    $receipt = [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 700, 'accepted_quantity' => 700, 'rejected_quantity' => 0, 'actual_unit_cost' => '0.3400', 'batch_no' => '2028-11-030', 'expiry_date' => '2028-10-26']]];
    $id = transferGrnSave($test, $receipt);
    transferGrnAct($test, $id, 'verify')->assertOk();
    transferGrnAct($test, $id, 'post')->assertOk();

    return [...$f, 'receipt' => $receipt, 'grn_id' => $id];
}

function transferFixture($test): array
{
    installTransferInventoryLedger($test);
    (require database_path('migrations/2026_10_27_080000_create_store_transfers.php'))->up();
    $test->seed(StoreTransferMenuSeeder::class);
    $f = transferHistoricalReceipt($test);
    $batch = InventoryBatch::firstOrFail();
    return [...$f, 'batch' => $batch, 'transfer' => ['source_store_id' => $batch->store_id, 'destination_store_id' => Store::where('store_type', 'pharmacy')->value('id'), 'transfer_date' => '2026-10-25', 'remarks' => 'Synthetic transfer verification', 'items' => [['inventory_batch_id' => $batch->id, 'quantity' => '300.000']]]];
}
function transferUrl($action = 'index', $params = []) { return route('procurement.store-transfers.'.$action, $params); }
function transferAction($test, $id, $action, $extra = []) { return $test->postJson(transferUrl('action', ['storeTransfer' => $id, 'action' => $action]), ['date' => '2026-10-25', 'reason' => 'Synthetic test', ...$extra]); }
function transferSave($test, array $data) { return $test->postJson(transferUrl('store'), $data)->assertCreated()->json('data.id'); }
function transferApprove($test, $id) { transferAction($test, $id, 'submit')->assertOk(); transferAction($test, $id, 'approve')->assertOk(); }

test('store transfer dispatch and receipt reconcile the original GRN stock and 102 dollar journals without duplicate posting', function () {
    $f = transferFixture($this);
    $grnBefore = GoodsReceipt::with('items')->find($f['grn_id'])->toArray();
    $id = transferSave($this, $f['transfer']);
    expect(StoreTransfer::find($id)->transfer_no)->toBe('TRF-2026000001');
    transferApprove($this, $id);
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(1);
    transferAction($this, $id, 'dispatch')->assertOk();
    transferAction($this, $id, 'dispatch')->assertOk();
    $t = StoreTransfer::find($id);
    expect($t->total_value)->toBe('102.00')->and($t->status)->toBe('dispatched');
    $out = InventoryMovement::where('movement_type', 'store_transfer_out')->sole();
    expect($out->quantity)->toBe('-300.000')->and($out->total_value)->toBe('-102.00')->and($out->unit_acquisition_cost)->toBe('0.3400');
    expect(app(ReceiptStockLedger::class)->balances($t->source_store_id)[0]['quantity'])->toBe('400.000');
    expect(app(ReceiptStockLedger::class)->balances($t->destination_store_id))->toBe([]);
    $this->getJson(transferInventoryUrl('movements', ['reference' => $t->transfer_no, 'movement_type' => 'store_transfer_out', 'store_id' => $t->source_store_id]))->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.quantity', '-300.000');
    $j = $t->dispatchJournal;
    expect($j->total_debit)->toBe('102.00')->and($j->source_type)->toBe('store_transfer_dispatch');
    expect($j->lines->firstWhere('account_id', $t->transit_account_id)->debit)->toBe('102.00');
    expect($j->lines->firstWhere('account_id', $t->source_account_id)->credit)->toBe('102.00');
    transferAction($this, $id, 'receive')->assertOk();
    transferAction($this, $id, 'receive')->assertOk();
    transferAction($this, $id, 'dispatch')->assertOk();
    $t->refresh();
    expect($t->status)->toBe('received')->and(InventoryMovement::count())->toBe(3)->and(JournalEntry::count())->toBe(3);
    $in = InventoryMovement::where('movement_type', 'store_transfer_in')->sole();
    expect($in->quantity)->toBe('300.000')->and($in->total_value)->toBe('102.00')->and($in->batch->batch_no)->toBe($f['batch']->batch_no)->and($in->batch->expiry_date->toDateString())->toBe('2028-10-26');
    expect($t->receiptJournal->lines->firstWhere('account_id', $t->destination_account_id)->debit)->toBe('102.00');
    expect($t->receiptJournal->lines->firstWhere('account_id', $t->transit_account_id)->credit)->toBe('102.00');
    expect((string) DB::table('inventory_movements')->sum('quantity'))->toBe('700')->and((string) DB::table('inventory_movements')->sum('total_value'))->toBe('238');
    expect(GoodsReceipt::with('items')->find($f['grn_id'])->toArray())->toBe($grnBefore);
    $this->putJson(transferUrl('update', $id), $f['transfer'])->assertUnprocessable();
    $this->getJson(transferUrl('show', $id))->assertOk()->assertJsonCount(2, 'data.dispatch_journal.lines')->assertJsonCount(2, 'data.receipt_journal.lines');
    $this->getJson(transferUrl('show', $id))->assertOk()->assertJsonCount(2, 'movements')->assertJsonPath('movements.0.movement_type', 'store_transfer_out')->assertJsonPath('movements.1.movement_type', 'store_transfer_in');
    $this->getJson(transferInventoryUrl('movements', ['reference' => $t->transfer_no, 'movement_type' => 'store_transfer_in', 'store_id' => $t->destination_store_id]))->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.quantity', '300.000');
    $this->getJson(transferInventoryUrl('balances', ['store_id' => $t->destination_store_id]))->assertOk()->assertJsonPath('data.0.on_hand_quantity', '300.000')->assertJsonPath('data.0.total_inventory_value', '102.00');
});

test('transfer drafts edit and cancel while rejecting same store invalid quantities duplicate batches and source mismatches', function () {
    $f = transferFixture($this);
    $payload = $f['transfer'];
    $this->postJson(transferUrl('store'), [...$payload, 'destination_store_id' => $payload['source_store_id']])->assertUnprocessable();
    foreach (['0', '-1', '701', '1.0001'] as $quantity) {
        $this->postJson(transferUrl('store'), [...$payload, 'items' => [['inventory_batch_id' => $f['batch']->id, 'quantity' => $quantity]]])->assertUnprocessable();
    }
    $this->postJson(transferUrl('store'), [...$payload, 'items' => [$payload['items'][0], $payload['items'][0]]])->assertUnprocessable();
    $this->postJson(transferUrl('store'), [...$payload, 'source_store_id' => $payload['destination_store_id'], 'destination_store_id' => $payload['source_store_id']])->assertUnprocessable();
    $id = transferSave($this, $payload);
    $edited = [...$payload, 'items' => [['inventory_batch_id' => $f['batch']->id, 'quantity' => 200]]];
    $this->putJson(transferUrl('update', $id), $edited)->assertOk()->assertJsonPath('data.total_value', '68.00');
    transferAction($this, $id, 'cancel', ['reason' => ''])->assertUnprocessable();
    transferAction($this, $id, 'cancel')->assertOk();
    transferAction($this, $id, 'submit')->assertUnprocessable();
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(1);
    expect(StoreTransfer::find(transferSave($this, $payload))->transfer_no)->toBe('TRF-2026000002');
});

test('transfer workflow enforces stages permissions and immutable submitted drafts', function () {
    $f = transferFixture($this);
    $id = transferSave($this, $f['transfer']);
    transferAction($this, $id, 'approve')->assertUnprocessable();
    transferAction($this, $id, 'receive')->assertUnprocessable();
    transferAction($this, $id, 'dispatch')->assertUnprocessable();
    $p = Permission::where('group_id', $this->group->id)->where('submenu_id', Submenu::where('route_name', StoreTransferWorkflowService::ROUTE)->value('id'))->firstOrFail();
    $p->update(['can_create' => false]);
    $this->postJson(transferUrl('store'), $f['transfer'])->assertForbidden();
    transferAction($this, $id, 'submit')->assertOk();
    $this->putJson(transferUrl('update', $id), $f['transfer'])->assertUnprocessable();
    $p->update(['can_approve' => false]);
    transferAction($this, $id, 'approve')->assertForbidden();
    $p->update(['can_approve' => true]);
    transferAction($this, $id, 'approve')->assertOk();
    $p->update(['can_post' => false]);
    transferAction($this, $id, 'dispatch')->assertForbidden();
    $p->update(['can_post' => true]);
    transferAction($this, $id, 'dispatch')->assertOk();
    $p->update(['can_post' => false]);
    transferAction($this, $id, 'receive')->assertForbidden();
    $p->update(['can_view' => false]);
    $this->getJson(transferUrl())->assertForbidden();
    $this->getJson(transferUrl('batches', ['store_id' => $f['batch']->store_id]))->assertForbidden();
    $this->getJson(transferUrl('show', $id))->assertForbidden();
});

test('competing approved transfers recheck stock and rollback dispatch without negative inventory', function () {
    $f = transferFixture($this);
    $payload = [...$f['transfer'], 'items' => [['inventory_batch_id' => $f['batch']->id, 'quantity' => 500]]];
    $a = transferSave($this, $payload); $b = transferSave($this, $payload);
    transferApprove($this, $a); transferApprove($this, $b);
    transferAction($this, $a, 'dispatch')->assertOk();
    transferAction($this, $b, 'dispatch')->assertUnprocessable();
    expect(StoreTransfer::find($b)->status)->toBe('approved')->and(InventoryMovement::count())->toBe(2)->and(JournalEntry::count())->toBe(2);
    expect(app(ReceiptStockLedger::class)->balances($f['batch']->store_id)[0]['quantity'])->toBe('200.000');
    // A GRN reversal must also fail atomically after its stock has left the store.
    transferGrnAct($this, $f['grn_id'], 'reverse', ['reversal_date' => '2026-10-25'])->assertUnprocessable();
    expect(GoodsReceipt::find($f['grn_id'])->status)->toBe('posted')->and(JournalEntry::count())->toBe(2);
});

test('same inventory account transfers change physical stock without duplicate GL movements', function () {
    $f = transferFixture($this);
    $source = Store::find($f['transfer']['source_store_id']);
    $dest = Store::find($f['transfer']['destination_store_id']);
    $dest->inventoryMapping->update(['account_id' => $source->inventoryMapping->account_id]);
    $id = transferSave($this, $f['transfer']); transferApprove($this, $id);
    transferAction($this, $id, 'dispatch')->assertOk(); transferAction($this, $id, 'receive')->assertOk();
    expect(InventoryMovement::count())->toBe(3)->and(JournalEntry::count())->toBe(1)->and(StoreTransfer::find($id)->dispatch_journal_entry_id)->toBeNull();
});

test('missing mappings and closed periods rollback both posting stages and receipt retains dispatch account snapshots', function () {
    $f = transferFixture($this);
    $id = transferSave($this, $f['transfer']); transferApprove($this, $id);
    $mapping = AccountingSetting::mapping('procurement', 'inventory_in_transit_account')->firstOrFail();
    $mapping->update(['is_active' => false]);
    transferAction($this, $id, 'dispatch')->assertUnprocessable();
    expect(StoreTransfer::find($id)->status)->toBe('approved')->and(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(1);
    $mapping->update(['is_active' => true]);
    $this->period->update(['status' => 'closed']);
    transferAction($this, $id, 'dispatch')->assertUnprocessable();
    expect(InventoryMovement::count())->toBe(1);
    $this->period->update(['status' => 'open']);
    transferAction($this, $id, 'dispatch')->assertOk();
    $t = StoreTransfer::find($id); $account = $t->destination_account_id;
    $t->destinationStore->inventoryMapping->update(['account_id' => $t->source_account_id]);
    $this->period->update(['status' => 'closed']);
    transferAction($this, $id, 'receive')->assertUnprocessable();
    expect(StoreTransfer::find($id)->status)->toBe('dispatched')->and(InventoryMovement::count())->toBe(2);
    $this->period->update(['status' => 'open']);
    transferAction($this, $id, 'receive')->assertOk();
    expect(StoreTransfer::find($id)->receiptJournal->lines->firstWhere('account_id', $account)->debit)->toBe('102.00');
});

test('multiple batches preserve expiry and exact remaining valuation including zero cost stock', function () {
    $f = transferFixture($this);
    // Receive a second batch through the existing GRN pipeline, rather than inventing balances.
    $receipt = [...$f['receipt'], 'delivery_reference' => 'SECOND-BATCH', 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 5, 'accepted_quantity' => 5, 'actual_unit_cost' => 0, 'cost_variance_reason' => 'Free stock', 'batch_no' => 'FREE-BATCH']]];
    DB::table('purchase_order_items')->where('id', $f['order']->items[0]->id)->update(['quantity' => 705]);
    DB::table('purchase_orders')->where('id', $f['order']->id)->update(['status' => 'partially_received']);
    $grn = transferGrnSave($this, $receipt); transferGrnAct($this, $grn, 'verify')->assertOk(); transferGrnAct($this, $grn, 'post')->assertOk();
    $batch2 = InventoryBatch::where('batch_no', 'FREE-BATCH')->firstOrFail();
    $id = transferSave($this, [...$f['transfer'], 'items' => [['inventory_batch_id' => $f['batch']->id, 'quantity' => 700], ['inventory_batch_id' => $batch2->id, 'quantity' => 5]]]);
    transferApprove($this, $id); transferAction($this, $id, 'dispatch')->assertOk(); transferAction($this, $id, 'receive')->assertOk();
    expect(StoreTransfer::find($id)->total_value)->toBe('238.00')->and(InventoryMovement::where('source_type', 'store_transfer')->count())->toBe(4)->and(app(ReceiptStockLedger::class)->balances($f['batch']->store_id))->toBe([]);
    expect(app(ReceiptStockLedger::class)->balances($f['transfer']['destination_store_id']))->toHaveCount(2);
});

test('transfer directory filters pagination available batches and professional single Blade transfer note', function () {
    $f = transferFixture($this);
    $id = transferSave($this, $f['transfer']);
    $this->get(transferUrl())->assertOk()->assertSee('STOCK TRANSFER NOTE')->assertSee('ISBITAALKA DR. SUMAIT')->assertSee('Prepared By')->assertSee('Signature:')->assertSee('In Transit', false);
    $this->get(transferUrl())->assertSee('jquery-3.7.1.min.js', false);
    $this->getJson(transferUrl('batches', ['store_id' => $f['batch']->store_id]))->assertOk()->assertJsonPath('data.0.unit_cost', '0.3400');
    $this->getJson(transferUrl('index', ['draw' => 1, 'status' => 'draft', 'search' => ['value' => 'TRF-2026000001'], 'length' => 10]))->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.items_count', 1);
    $this->getJson(transferUrl('index', ['status' => 'received']))->assertOk()->assertJsonPath('recordsFiltered', 0);
    $this->getJson(transferUrl('index', ['date_from' => '2026-10-26', 'date_to' => '2026-10-25']))->assertUnprocessable();
    $this->getJson(transferUrl('index', ['length' => -1]))->assertUnprocessable();
    $this->getJson(transferUrl('show', $id))->assertOk()->assertJsonCount(1, 'audit');
    expect(glob(resource_path('views/procurement/store-transfers/*.blade.php')))->toHaveCount(1);
    $this->seed(StoreTransferMenuSeeder::class);
    expect(Submenu::where('route_name', StoreTransferWorkflowService::ROUTE)->count())->toBe(1);
});

test('expired stock invalid dispatch dates and inactive stores cannot bypass transfer checks', function () {
    $f = transferFixture($this);
    $id = transferSave($this, $f['transfer']); transferApprove($this, $id);
    transferAction($this, $id, 'dispatch', ['date' => '2026-10-24'])->assertUnprocessable();
    transferAction($this, $id, 'dispatch', ['date' => '2026-10-26'])->assertUnprocessable();
    Store::whereKey($f['transfer']['destination_store_id'])->update(['is_active' => false]);
    transferAction($this, $id, 'dispatch')->assertUnprocessable();
    Store::whereKey($f['transfer']['destination_store_id'])->update(['is_active' => true]);
    // Inject an already-expired source batch into this isolated fixture.
    DB::table('inventory_batches')->where('id', $f['batch']->id)->update(['expiry_date' => '2026-10-24']);
    transferAction($this, $id, 'dispatch')->assertUnprocessable();
    $this->getJson(transferUrl('batches', ['store_id' => $f['batch']->store_id]))->assertOk()->assertJsonCount(0, 'data');
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(1);
    expect(fn () => StoreTransfer::find($id)->items[0]->update(['quantity' => 1]))->toThrow(DomainException::class);
});


