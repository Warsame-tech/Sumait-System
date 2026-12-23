<?php

use App\Models\AccountingAuditLog;
use App\Models\AccountingPeriod;
use App\Models\AccountingSetting;
use App\Models\Currency;
use App\Models\Department;
use App\Models\FiscalYear;
use App\Models\GoodsReceipt;
use App\Models\Group;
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
use App\Services\Procurement\ReceiptStockLedger;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountTypeSeeder;
use Database\Seeders\GoodsReceiptMenuSeeder;
use Database\Seeders\HospitalChartOfAccountsSeeder;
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

function grnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function grnQuoteFixture($test): array
{
    $f = grnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function grnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function grnQuotePost($test, $payload)
{
    return $test->postJson(grnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function grnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function grnAwardFixture($test): array
{
    $f = grnQuoteFixture($test);
    $id = grnQuotePost($test, $f['quote']);
    grnQuoteAct($test, $id, 'submit')->assertOk();
    grnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    grnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function grnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function grnPoSave($test, $data)
{
    return $test->postJson(grnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function grnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(grnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function grnFixture($test)
{
    $f = grnAwardFixture($test);
    $poId = grnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    grnPoDecision($test, $poId, 'submit')->assertOk();
    grnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function grnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function grnSave($test, $data)
{
    return $test->postJson(grnUrl('store'), $data)->assertCreated()->json('data.id');
}
function grnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(grnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

test('GRN create edit view eligible PO lookup and verification do not post stock or journals', function () {
    $f = grnFixture($this);
    $this->get(grnUrl())->assertOk()->assertSee('Goods Receipt Directory')->assertSee('GOODS RECEIVED NOTE')->assertSee('sumait-logo.png');
    $this->getJson(grnUrl('purchase-orders'))->assertOk()->assertJsonCount(1, 'results');
    $this->getJson(grnUrl('purchase-order-details', $f['order']->id))->assertOk()->assertJsonPath('data.items.0.allocation.available_quantity', '30.000')->assertJsonPath('data.items.0.agreed_unit_cost', '2.1567');
    $id = grnSave($this, $f['receipt']);
    expect(GoodsReceipt::findOrFail($id)->grn_no)->toBe('GRN-2026000001');
    $this->putJson(grnUrl('update', $id), [...$f['receipt'], 'remarks' => 'Checked delivery'])->assertOk();
    $this->getJson(grnUrl('show', $id))->assertOk()->assertJsonPath('data.accepted_value', '21.57')->assertJsonCount(0, 'stock_balances');
    grnAct($this, $id, 'post')->assertUnprocessable();
    grnAct($this, $id, 'verify')->assertOk();
    grnAct($this, $id, 'verify')->assertUnprocessable();
    $this->putJson(grnUrl('update', $id), $f['receipt'])->assertUnprocessable();
    expect(JournalEntry::count())->toBe(0)->and($f['order']->fresh()->status)->toBe('approved');
    grnAct($this, $id, 'return')->assertOk();
    $this->putJson(grnUrl('update', $id), $f['receipt'])->assertOk();
});

test('GRN posts accepted stock only with balanced Inventory GRNI journals and prevents duplicates', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    grnAct($this, $id, 'verify')->assertOk();
    grnAct($this, $id, 'post')->assertOk()->assertJsonPath('status', 'posted');
    $g = GoodsReceipt::with('journal.lines.account', 'items')->findOrFail($id);
    expect($g->journal->total_debit)->toBe('21.57')->and($g->journal->total_credit)->toBe('21.57')->and($g->journal->lines[0]->account->account_code)->toBe('110303')->and($g->journal->lines[1]->account->account_code)->toBe('210108')->and($g->journal->source_type)->toBe('goods_receipt');
    $balances = app(ReceiptStockLedger::class)->balances($g->store_id);
    expect($balances[0]['quantity'])->toBe('10.000')->and($balances[0]['acquisition_value'])->toBe('21.57');
    expect($f['order']->fresh()->status)->toBe('partially_received')->and($f['order']->items[0]->fresh()->received_quantity)->toBe('10.000');
    grnAct($this, $id, 'post')->assertOk();
    expect(JournalEntry::count())->toBe(1)->and(count(app(ReceiptStockLedger::class)->movements($id)))->toBe(1);
    expect(fn () => $g->items[0]->update(['accepted_quantity' => 1]))->toThrow(DomainException::class);
    expect(fn () => $g->delete())->toThrow(DomainException::class);
});

test('GRN partial multi-store receipts complete PO without overreceipt or double stock', function () {
    $f = grnFixture($this);
    $a = grnSave($this, $f['receipt']);
    $bad = [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 21, 'accepted_quantity' => 21, 'rejected_quantity' => 0]]];
    $this->postJson(grnUrl('store'), $bad)->assertUnprocessable();
    grnAct($this, $a, 'verify')->assertOk();
    grnAct($this, $a, 'post')->assertOk();
    $pharmacy = Store::where('store_type', 'pharmacy')->firstOrFail();
    $b = grnSave($this, [...$f['receipt'], 'store_id' => $pharmacy->id, 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 20, 'accepted_quantity' => 20, 'rejected_quantity' => 0]]]);
    grnAct($this, $b, 'verify')->assertOk();
    grnAct($this, $b, 'post')->assertOk();
    expect($f['order']->fresh()->status)->toBe('received')->and(app(ReceiptStockLedger::class)->balances($pharmacy->id)[0]['quantity'])->toBe('20.000');
    expect(GoodsReceipt::findOrFail($b)->journal->lines[0]->account->account_code)->toBe('110301');
    $this->getJson(grnUrl('purchase-orders'))->assertJsonCount(0, 'results');
});

test('GRN batch expiry rejection arithmetic acquisition variance and inactive stores validate', function () {
    $f = grnFixture($this);
    $this->item->update(['track_batch' => true, 'track_expiry' => true]);
    foreach ([[], ['batch_no' => 'LOT-1'], ['batch_no' => 'LOT-1', 'expiry_date' => '2026-10-24']] as $extra) {
        $this->postJson(grnUrl('store'), [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], ...$extra]]])->assertUnprocessable();
    }
    $line = [...$f['receipt']['items'][0], 'batch_no' => 'LOT-1', 'expiry_date' => '2027-12-31'];
    foreach ([['rejection_reason' => ''], ['received_quantity' => 13], ['actual_unit_cost' => '4'], ['accepted_quantity' => -1]] as $extra) {
        $this->postJson(grnUrl('store'), [...$f['receipt'], 'items' => [[...$line, ...$extra]]])->assertUnprocessable();
    }
    $id = grnSave($this, [...$f['receipt'], 'items' => [$line, [...$line, 'received_quantity' => 5, 'accepted_quantity' => 5, 'rejected_quantity' => 0, 'batch_no' => 'LOT-2']]]);
    grnAct($this, $id, 'verify')->assertOk();
    grnAct($this, $id, 'post')->assertOk();
    expect(count(app(ReceiptStockLedger::class)->balances($f['receipt']['store_id'])))->toBe(2);
});

test('GRN missing account or closed period blocks posting atomically and preserves verified receipt', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    grnAct($this, $id, 'verify')->assertOk();
    $mapping = AccountingSetting::mapping('procurement', 'grni_account')->firstOrFail();
    $mapping->update(['is_active' => false]);
    grnAct($this, $id, 'post')->assertUnprocessable();
    $mapping->update(['is_active' => true]);
    $this->period->update(['status' => 'closed']);
    grnAct($this, $id, 'post')->assertUnprocessable();
    expect(GoodsReceipt::findOrFail($id)->status)->toBe('verified')->and(JournalEntry::count())->toBe(0)->and(app(ReceiptStockLedger::class)->balances($f['receipt']['store_id']))->toBe([])->and($f['order']->items[0]->fresh()->received_quantity)->toBe('0.000');
    $this->period->update(['status' => 'open']);
    grnAct($this, $id, 'post')->assertOk();
});

test('GRN reversal keeps original journal and audit while reversing stock and reopening PO quantity', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    grnAct($this, $id, 'verify')->assertOk();
    grnAct($this, $id, 'post')->assertOk();
    grnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertOk();
    $g = GoodsReceipt::with('journal', 'reversalJournal.lines')->findOrFail($id);
    expect($g->status)->toBe('reversed')->and($g->journal->status)->toBe('posted')->and($g->reversalJournal->reversal_of_id)->toBe($g->journal->id)->and($g->reversalJournal->lines[0]->credit)->toBe('21.57')->and(app(ReceiptStockLedger::class)->balances($g->store_id))->toBe([])->and($f['order']->fresh()->status)->toBe('approved');
    grnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertOk();
    expect(JournalEntry::count())->toBe(2)->and(count(app(ReceiptStockLedger::class)->movements($id)))->toBe(2);
});

test('GRN permissions enforce verify post reverse separately and directory filters work', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    $this->getJson(grnUrl().'?search[value]=DELIVERY-QA')->assertOk()->assertJsonCount(1, 'data');
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.goods-receipts.index'))->update(['can_verify' => false, 'can_post' => false, 'can_reverse' => false]);
    grnAct($this, $id, 'verify')->assertForbidden();
    grnAct($this, $id, 'post')->assertForbidden();
    grnAct($this, $id, 'reverse', ['reversal_date' => '2026-10-25'])->assertForbidden();
    grnAct($this, $id, 'cancel')->assertOk();
    $this->getJson(grnUrl().'?status=cancelled')->assertJsonCount(1, 'data');
    $this->getJson(grnUrl().'?status=draft')->assertJsonCount(0, 'data');
    $this->seed(GoodsReceiptMenuSeeder::class);
    expect(Submenu::where('route_name', 'procurement.goods-receipts.index')->count())->toBe(1);
});

test('GRN failed final audit rolls back stock journal and PO progress atomically', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    grnAct($this, $id, 'verify')->assertOk();
    AccountingAuditLog::creating(function ($a) {
        if ($a->action === 'grn_post') {
            throw new RuntimeException('Synthetic posting audit failure');
        }
    });
    try {
        grnAct($this, $id, 'post')->assertStatus(500);
        expect(JournalEntry::count())->toBe(0)->and(GoodsReceipt::findOrFail($id)->status)->toBe('verified')->and($f['order']->items[0]->fresh()->received_quantity)->toBe('0.000')->and(app(ReceiptStockLedger::class)->balances($f['receipt']['store_id']))->toBe([]);
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
    grnAct($this, $id, 'post')->assertOk();
});

test('GRN cancelled drafts release quantities annual numbering and inactive store checks', function () {
    $f = grnFixture($this);
    $id = grnSave($this, $f['receipt']);
    grnAct($this, $id, 'cancel')->assertOk();
    $next = grnSave($this, $f['receipt']);
    expect(GoodsReceipt::findOrFail($next)->grn_no)->toBe('GRN-2026000002');
    $pharmacy = Store::where('store_type', 'pharmacy')->firstOrFail();
    $pharmacy->is_active = false;
    $pharmacy->save();
    $this->postJson(grnUrl('store'), [...$f['receipt'], 'store_id' => $pharmacy->id])->assertUnprocessable();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00:00'));
    $annual = grnSave($this, [...$f['receipt'], 'receipt_date' => '2027-01-01']);
    expect(GoodsReceipt::findOrFail($annual)->grn_no)->toBe('GRN-2027000001');
    $this->getJson(grnUrl().'?store_id='.$f['receipt']['store_id'].'&length=10&order[0][column]=5')->assertOk()->assertJsonPath('recordsFiltered', 3);
});

test('GRN actual acquisition value posts 238 and inventory mapping errors preserve all records', function () {
    $f = grnFixture($this);
    $data = [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], 'actual_unit_cost' => '23.8000', 'cost_variance_reason' => 'Verified actual delivered acquisition cost']]];
    $id = grnSave($this, $data);
    grnAct($this, $id, 'verify')->assertOk();
    $mapping = AccountingSetting::mapping('store', Store::findOrFail($data['store_id'])->store_code)->firstOrFail();
    $mapping->update(['is_active' => false]);
    grnAct($this, $id, 'post')->assertUnprocessable();
    expect(JournalEntry::count())->toBe(0);
    $mapping->update(['is_active' => true]);
    grnAct($this, $id, 'post')->assertOk();
    $g = GoodsReceipt::findOrFail($id);
    expect($g->accepted_value)->toBe('238.00')->and($g->journal->total_debit)->toBe('238.00')->and($g->journal->total_credit)->toBe('238.00');
});

test('GRN rejects conflicting expiry within batches and allows entirely rejected expired goods without stock', function () {
    $f = grnFixture($this);
    $this->item->update(['track_batch' => true, 'track_expiry' => true]);
    $line = [...$f['receipt']['items'][0], 'batch_no' => 'SAME-BATCH', 'expiry_date' => '2027-01-01'];
    $this->postJson(grnUrl('store'), [...$f['receipt'], 'items' => [$line, [...$line, 'expiry_date' => '2028-01-01']]])->assertUnprocessable();
    $id = grnSave($this, [...$f['receipt'], 'items' => [[...$line, 'accepted_quantity' => 0, 'rejected_quantity' => 12, 'expiry_date' => '2026-10-01', 'rejection_reason' => 'Expired stock refused']]]);
    grnAct($this, $id, 'verify')->assertOk();
    grnAct($this, $id, 'post')->assertOk();
    expect(GoodsReceipt::findOrFail($id)->accepted_value)->toBe('0.00')->and(JournalEntry::count())->toBe(0)->and(app(ReceiptStockLedger::class)->balances($f['receipt']['store_id']))->toBe([])->and($f['order']->fresh()->status)->toBe('approved');
});


test('amended PO acquisition costs drive GRN valuation independently of proposed selling price',function(){
    (require database_path('migrations/2026_10_26_220000_create_inventory_ledger.php'))->up();
    $f=grnAwardFixture($this);
    $poId=grnPoSave($this,[...$f['po'],'items'=>[[...$f['po']['items'][0],'quantity'=>10,'unit_purchase_price'=>'3.0000','proposed_selling_price'=>'99.0000','price_amendment_reason'=>'Negotiated amendment AM-02']]]);
    grnPoDecision($this,$poId,'submit')->assertOk();grnPoDecision($this,$poId,'approve','Approved amendment AM-02')->assertOk();
    $po=PurchaseOrder::with('items')->find($poId);
    expect(DB::table('journal_entries')->count())->toBe(0)->and(DB::table('inventory_movements')->count())->toBe(0);
    $this->getJson(grnUrl('purchase-order-details',$poId))->assertOk()->assertJsonPath('data.items.0.agreed_unit_cost','3.0333')->assertJsonMissingPath('data.items.0.proposed_selling_price');
    $id=grnSave($this,['purchase_order_id'=>$poId,'store_id'=>Store::where('store_type','central')->value('id'),'receipt_date'=>'2026-10-25','delivery_reference'=>'AMENDMENT-QA','items'=>[['purchase_order_item_id'=>$po->items[0]->id,'received_quantity'=>10,'accepted_quantity'=>10,'rejected_quantity'=>0,'actual_unit_cost'=>'3.0333']]]);
    grnAct($this,$id,'verify')->assertOk();grnAct($this,$id,'post')->assertOk();
    $movement=\App\Models\InventoryMovement::sole();
    expect($movement->unit_acquisition_cost)->toBe('3.0333')->and($movement->total_value)->toBe('30.33')->and($this->item->fresh()->selling_price)->toBe('4.1234');
    $this->item->update(['purchase_cost'=>55,'selling_price'=>66]);
    expect($movement->fresh()->total_value)->toBe('30.33')->and(PurchaseOrder::find($poId)->items[0]->proposed_selling_price)->toBe('99.0000');
});
