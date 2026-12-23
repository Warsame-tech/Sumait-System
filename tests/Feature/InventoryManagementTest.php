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

function inventoryGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function inventoryGrnQuoteFixture($test): array
{
    $f = inventoryGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function inventoryGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function inventoryGrnQuotePost($test, $payload)
{
    return $test->postJson(inventoryGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function inventoryGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function inventoryGrnAwardFixture($test): array
{
    $f = inventoryGrnQuoteFixture($test);
    $id = inventoryGrnQuotePost($test, $f['quote']);
    inventoryGrnQuoteAct($test, $id, 'submit')->assertOk();
    inventoryGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    inventoryGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function inventoryGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function inventoryGrnPoSave($test, $data)
{
    return $test->postJson(inventoryGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function inventoryGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(inventoryGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function inventoryGrnFixture($test)
{
    $f = inventoryGrnAwardFixture($test);
    $poId = inventoryGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    inventoryGrnPoDecision($test, $poId, 'submit')->assertOk();
    inventoryGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function inventoryGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function inventoryGrnSave($test, $data)
{
    return $test->postJson(inventoryGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function inventoryGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(inventoryGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function installInventoryLedger($test)
{
    (require database_path('migrations/2026_10_26_220000_create_inventory_ledger.php'))->up();
    $test->seed(InventoryMenuSeeder::class);
}
function inventoryUrl($action = 'index', $params = [])
{
    return route('procurement.inventory.'.$action, $params);
}
function historicalInventoryReceipt($test)
{
    $f = inventoryGrnFixture($test);
    DB::table('purchase_order_items')->where('id', $f['order']->items[0]->id)->update(['quantity' => '700.000', 'unit_purchase_price' => '0.3400', 'discount' => 0, 'tax' => 0, 'line_total' => '238.0000']);
    $receipt = [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 700, 'accepted_quantity' => 700, 'rejected_quantity' => 0, 'actual_unit_cost' => '0.3400', 'batch_no' => '2028-11-030', 'expiry_date' => '2028-10-26']]];
    $id = inventoryGrnSave($test, $receipt);
    inventoryGrnAct($test, $id, 'verify')->assertOk();
    inventoryGrnAct($test, $id, 'post')->assertOk();

    return [...$f, 'receipt' => $receipt, 'grn_id' => $id];
}

test('inventory safely backfills 700 historical capsules value 238 without changing GRNs or journals and repeats idempotently', function () {
    $f = historicalInventoryReceipt($this);
    $headers = DB::table('goods_receipts')->get()->toArray();
    $lines = DB::table('goods_receipt_items')->get()->toArray();
    $journals = DB::table('journal_entries')->get()->toArray();
    $journalLines = DB::table('journal_entry_lines')->get()->toArray();
    installInventoryLedger($this);
    $this->getJson(inventoryUrl('balances'))->assertUnprocessable();
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    expect(InventoryMovement::count())->toBe(1)->and(InventoryBatch::count())->toBe(1);
    $movement = InventoryMovement::firstOrFail();
    expect($movement->quantity)->toBe('700.000')->and($movement->total_value)->toBe('238.00')->and($movement->unit_acquisition_cost)->toBe('0.3400')->and($movement->batch->batch_no)->toBe('2028-11-030')->and($movement->batch->expiry_date->toDateString())->toBe('2028-10-26');
    app(InventoryLedgerService::class)->backfill();
    expect(InventoryMovement::count())->toBe(1)->and(DB::table('goods_receipts')->get()->toArray())->toEqual($headers)->and(DB::table('goods_receipt_items')->get()->toArray())->toEqual($lines)->and(DB::table('journal_entries')->get()->toArray())->toEqual($journals)->and(DB::table('journal_entry_lines')->get()->toArray())->toEqual($journalLines);
    $this->getJson(inventoryUrl('balances'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.on_hand_quantity', '700.000')->assertJsonPath('data.0.total_inventory_value', '238.00')->assertJsonPath('data.0.unit_inventory_cost', '0.3400');
});

test('inventory future GRN posting and duplicate posting produce one immutable receipt movement and balance', function () {
    installInventoryLedger($this);
    $f = inventoryGrnFixture($this);
    $id = inventoryGrnSave($this, $f['receipt']);
    expect(InventoryMovement::count())->toBe(0);
    inventoryGrnAct($this, $id, 'verify')->assertOk();
    expect(InventoryMovement::count())->toBe(0);
    inventoryGrnAct($this, $id, 'post')->assertOk();
    inventoryGrnAct($this, $id, 'post')->assertOk();
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(1);
    $m = InventoryMovement::firstOrFail();
    expect($m->quantity)->toBe('10.000')->and($m->total_value)->toBe('21.57')->and($m->journal_entry_id)->toBe(GoodsReceipt::findOrFail($id)->journal_entry_id);
    expect(fn () => $m->update(['quantity' => 1]))->toThrow(DomainException::class);
    expect(fn () => $m->delete())->toThrow(DomainException::class);
    expect(fn () => $m->batch->update(['batch_no' => 'changed']))->toThrow(DomainException::class);
    expect(app(ReceiptStockLedger::class)->balances($m->store_id)[0]['quantity'])->toBe('10.000');
    $this->postJson(inventoryUrl('movements'), [])->assertMethodNotAllowed();
    $this->putJson(inventoryUrl('show', $m->id), [])->assertMethodNotAllowed();
});

test('inventory reversal creates equal opposite movement preserves history and restores quantity without duplicate writes', function () {
    installInventoryLedger($this);
    $f = inventoryGrnFixture($this);
    $id = inventoryGrnSave($this, $f['receipt']);
    inventoryGrnAct($this, $id, 'verify')->assertOk();
    inventoryGrnAct($this, $id, 'post')->assertOk();
    inventoryGrnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertOk();
    inventoryGrnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertOk();
    $moves = InventoryMovement::orderBy('id')->get();
    expect($moves)->toHaveCount(2)->and($moves[1]->reversal_of_id)->toBe($moves[0]->id)->and($moves[1]->quantity)->toBe('-10.000')->and($moves[1]->total_value)->toBe('-21.57')->and(JournalEntry::count())->toBe(2)->and(app(ReceiptStockLedger::class)->balances($moves[0]->store_id))->toBe([]);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    expect(InventoryMovement::count())->toBe(2);
});

test('inventory backfill stops and rolls back for inconsistent journal or existing movement', function () {
    $f = historicalInventoryReceipt($this);
    installInventoryLedger($this);
    $g = GoodsReceipt::findOrFail($f['grn_id']);
    DB::table('journal_entries')->where('id', $g->journal_entry_id)->update(['total_debit' => 1]);
    $this->artisan('inventory:backfill-grns')->assertFailed();
    expect(InventoryMovement::count())->toBe(0)->and(InventoryBatch::count())->toBe(0);
    DB::table('journal_entries')->where('id', $g->journal_entry_id)->update(['total_debit' => 238]);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    DB::table('inventory_movements')->update(['quantity' => 699]);
    $this->artisan('inventory:backfill-grns')->assertFailed();
    expect(InventoryMovement::first()->quantity)->toBe('699.000');
});

test('inventory posting failure rolls back GRN stock journal and PO progress together', function () {
    installInventoryLedger($this);
    $f = inventoryGrnFixture($this);
    $id = inventoryGrnSave($this, $f['receipt']);
    inventoryGrnAct($this, $id, 'verify')->assertOk();
    InventoryMovement::creating(fn () => throw new RuntimeException('Synthetic movement failure'));
    try {
        inventoryGrnAct($this, $id, 'post')->assertStatus(500);
        expect(InventoryMovement::count())->toBe(0)->and(InventoryBatch::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(GoodsReceipt::findOrFail($id)->status)->toBe('verified')->and($f['order']->items[0]->fresh()->received_quantity)->toBe('0.000');
    } finally {
        InventoryMovement::flushEventListeners();
    }
});

test('inventory balances and movements filter sort paginate and show source journal details', function () {
    $f = historicalInventoryReceipt($this);
    installInventoryLedger($this);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    $this->get(inventoryUrl())->assertRedirect(route('procurement.stock-movements.index'));
    $this->getJson(inventoryUrl('movements').'?search[value]=2028-11-030')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.quantity', '700.000');
    $this->getJson(inventoryUrl('balances').'?search[value]=TEST-001&reference=GRN-2026000001')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(inventoryUrl('balances').'?date_to=2026-10-24')->assertJsonCount(0, 'data');
    $this->getJson(inventoryUrl('movements').'?date_from=2026-10-26')->assertJsonCount(0, 'data');
    $this->getJson(inventoryUrl('movements').'?movement_type=controlled_reversal')->assertJsonCount(0, 'data');
    foreach (range(0, 9) as $col) {
        $this->getJson(inventoryUrl('balances').'?order[0][column]='.$col.'&order[0][dir]=desc')->assertOk();
    }
    foreach (range(0, 10) as $col) {
        $this->getJson(inventoryUrl('movements').'?order[0][column]='.$col)->assertOk();
    }
    $this->getJson(inventoryUrl('movements').'?start=10&length=10')->assertJsonCount(0, 'data');
    $id = InventoryMovement::first()->id;
    $this->getJson(inventoryUrl('show', $id))->assertOk()->assertJsonPath('data.source_id', $f['grn_id'])->assertJsonPath('data.batch.batch_no', '2028-11-030')->assertJsonPath('data.journal.total_debit', '238.00');
    $this->getJson(inventoryUrl('balances').'?length=-1')->assertUnprocessable();
    $this->getJson(inventoryUrl('movements').'?date_from=2026-12-31&date_to=2026-01-01')->assertUnprocessable();
});

test('inventory visibility requires permission and nonadministrators cannot access unassigned stores', function () {
    $f = historicalInventoryReceipt($this);
    installInventoryLedger($this);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    $group = Group::create(['name' => 'Store Staff', 'is_active' => true]);
    $user = User::create(['username' => 'inventory-limited', 'password' => 'password', 'group_id' => $group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($user);
    $this->getJson(inventoryUrl('balances'))->assertForbidden();
    Permission::create(['group_id' => $group->id, 'submenu_id' => Submenu::where('route_name', 'procurement.inventory.index')->value('id'), 'can_view' => true]);
    $this->getJson(inventoryUrl('balances'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(inventoryUrl('movements').'?store_id=1')->assertForbidden();
    $this->getJson(inventoryUrl('show', InventoryMovement::first()->id))->assertForbidden();
    $this->getJson(route('procurement.inventory.lookups', 'items'))->assertJsonCount(0, 'results');
    $this->seed(InventoryMenuSeeder::class);
    expect(Submenu::where('route_name', 'procurement.inventory.index')->count())->toBe(1)->and(Permission::where('group_id', $group->id)->count())->toBe(1);
});

test('inventory distinguishes batches stores and expired availability without mutating selling prices', function () {
    installInventoryLedger($this);
    $f = inventoryGrnFixture($this);
    $this->item->update(['track_batch' => true, 'track_expiry' => true]);
    $line = [...$f['receipt']['items'][0], 'received_quantity' => 5, 'accepted_quantity' => 5, 'rejected_quantity' => 0, 'batch_no' => 'BATCH-A', 'expiry_date' => '2026-11-01'];
    $id = inventoryGrnSave($this, [...$f['receipt'], 'items' => [$line, [...$line, 'batch_no' => 'BATCH-B']]]);
    inventoryGrnAct($this, $id, 'verify')->assertOk();
    inventoryGrnAct($this, $id, 'post')->assertOk();
    $pharmacy = Store::where('store_type', 'pharmacy')->value('id');
    $other = inventoryGrnSave($this, [...$f['receipt'], 'store_id' => $pharmacy, 'items' => [$line]]);
    inventoryGrnAct($this, $other, 'verify')->assertOk();
    inventoryGrnAct($this, $other, 'post')->assertOk();
    expect(InventoryBatch::count())->toBe(3)->and(InventoryMovement::count())->toBe(3)->and($this->item->fresh()->selling_price)->toBe('4.1234');
    $this->getJson(inventoryUrl('balances').'?date_to=2026-11-02&store_id='.$pharmacy)->assertJsonCount(1, 'data')->assertJsonPath('data.0.on_hand_quantity', '5.000')->assertJsonPath('data.0.available_quantity', '0.000');
});

test('inventory assigned departmental user sees only their store and cannot bypass movement or selector scope', function () {
    $f = historicalInventoryReceipt($this);
    installInventoryLedger($this);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    $central = Store::findOrFail($f['receipt']['store_id']);
    $central->department_id = $this->department->id;
    $central->save();
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Store Officer'] : ['name' => 'Store Officer', 'code' => 'STR']);
    }
    $employee = Employee::create(['employee_no' => 'EMP-INV-1', 'first_name' => 'Assigned', 'last_name' => 'Storekeeper', 'sex' => 'female', 'phone' => '123', 'employment_status' => 'active', 'department_id' => $this->department->id, 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1]);
    $group = Group::create(['name' => 'Inventory Staff', 'is_active' => true]);
    Permission::create(['group_id' => $group->id, 'submenu_id' => Submenu::where('route_name', 'procurement.inventory.index')->value('id'), 'can_view' => true]);
    $user = User::create(['employee_id' => $employee->id, 'username' => 'assigned-inventory', 'password' => 'password', 'group_id' => $group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($user);
    $this->getJson(inventoryUrl('balances'))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson(inventoryUrl('show', InventoryMovement::first()->id))->assertOk();
    $this->getJson(route('procurement.inventory.lookups', 'stores'))->assertJsonCount(1, 'results');
    $this->getJson(route('procurement.inventory.lookups', 'items'))->assertJsonCount(1, 'results');
    $this->getJson(inventoryUrl('balances').'?store_id='.Store::where('store_type', 'pharmacy')->value('id'))->assertForbidden();
});

test('inventory movement pagination and reversal cannot create negative stock', function () {
    installInventoryLedger($this);
    $f = inventoryGrnFixture($this);
    $line = [...$f['receipt']['items'][0], 'received_quantity' => 1, 'accepted_quantity' => 1, 'rejected_quantity' => 0];
    $id = inventoryGrnSave($this, [...$f['receipt'], 'items' => array_fill(0, 12, $line)]);
    inventoryGrnAct($this, $id, 'verify')->assertOk();
    inventoryGrnAct($this, $id, 'post')->assertOk();
    $this->getJson(inventoryUrl('movements').'?length=10')->assertJsonCount(10, 'data')->assertJsonPath('recordsTotal', 12);
    $this->getJson(inventoryUrl('movements').'?length=10&start=10')->assertJsonCount(2, 'data');
    $this->getJson(inventoryUrl('balances'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.on_hand_quantity', '12.000');
    // Simulate a future authorized outbound source consuming the batch. No outbound CRUD is implemented here.
    $m = InventoryMovement::firstOrFail();
    InventoryMovement::create(['inventory_batch_id' => $m->inventory_batch_id, 'store_id' => $m->store_id, 'item_id' => $m->item_id, 'item_code' => $m->item_code, 'item_name' => $m->item_name, 'unit' => $m->unit, 'movement_type' => 'department_issue_out', 'movement_date' => '2026-10-25', 'quantity' => -12, 'unit_acquisition_cost' => $m->unit_acquisition_cost, 'total_value' => '-25.92', 'currency_code' => 'USD', 'source_type' => 'synthetic_future_issue', 'source_id' => 1, 'source_line_id' => 1, 'reference_no' => 'TEST-OUT', 'posted_by' => $this->user->id, 'posted_at' => now()]);
    inventoryGrnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertUnprocessable();
    expect(GoodsReceipt::findOrFail($id)->status)->toBe('posted')->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::where('movement_type', 'controlled_reversal')->count())->toBe(0);
});

test('inventory store restrictions also protect store-wide stock embedded in GRN view', function () {
    $f = historicalInventoryReceipt($this);
    installInventoryLedger($this);
    $this->artisan('inventory:backfill-grns')->assertSuccessful();
    $group = Group::create(['name' => 'Receipt Viewer', 'is_active' => true]);
    $user = User::create(['username' => 'receipt-viewer', 'password' => 'password', 'group_id' => $group->id, 'is_active' => true, 'must_change_password' => false]);
    Permission::create(['group_id' => $group->id, 'submenu_id' => Submenu::where('route_name', 'procurement.goods-receipts.index')->value('id'), 'can_view' => true]);
    $this->actingAs($user);
    $this->getJson(route('procurement.goods-receipts.show', $f['grn_id']))->assertOk()->assertJsonPath('stock_balances_access', false)->assertJsonCount(0, 'stock_balances')->assertJsonPath('data.grn_no', 'GRN-2026000001');
});
