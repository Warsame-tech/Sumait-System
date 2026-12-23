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

function stockCardGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function stockCardGrnQuoteFixture($test): array
{
    $f = stockCardGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function stockCardGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function stockCardGrnQuotePost($test, $payload)
{
    return $test->postJson(stockCardGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function stockCardGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function stockCardGrnAwardFixture($test): array
{
    $f = stockCardGrnQuoteFixture($test);
    $id = stockCardGrnQuotePost($test, $f['quote']);
    stockCardGrnQuoteAct($test, $id, 'submit')->assertOk();
    stockCardGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    stockCardGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function stockCardGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function stockCardGrnPoSave($test, $data)
{
    return $test->postJson(stockCardGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function stockCardGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(stockCardGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function stockCardGrnFixture($test)
{
    $f = stockCardGrnAwardFixture($test);
    $poId = stockCardGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    stockCardGrnPoDecision($test, $poId, 'submit')->assertOk();
    stockCardGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function stockCardGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function stockCardGrnSave($test, $data)
{
    return $test->postJson(stockCardGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function stockCardGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(stockCardGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function installStockCardLedger($test)
{
    (require database_path('migrations/2026_10_26_220000_create_inventory_ledger.php'))->up();
    $test->seed(InventoryMenuSeeder::class);
}
function stockCardLegacyUrl($action = 'index', $params = [])
{
    return route('procurement.inventory.'.$action, $params);
}
function stockCardHistoricalReceipt($test)
{
    $f = stockCardGrnFixture($test);
    DB::table('purchase_order_items')->where('id', $f['order']->items[0]->id)->update(['quantity' => '700.000', 'unit_purchase_price' => '0.3400', 'discount' => 0, 'tax' => 0, 'line_total' => '238.0000']);
    $receipt = [...$f['receipt'], 'items' => [[...$f['receipt']['items'][0], 'received_quantity' => 700, 'accepted_quantity' => 700, 'rejected_quantity' => 0, 'actual_unit_cost' => '0.3400', 'batch_no' => '2028-11-030', 'expiry_date' => '2028-10-26']]];
    $id = stockCardGrnSave($test, $receipt);
    stockCardGrnAct($test, $id, 'verify')->assertOk();
    stockCardGrnAct($test, $id, 'post')->assertOk();

    return [...$f, 'receipt' => $receipt, 'grn_id' => $id];
}

function stockReportFixture($test): array
{
    installStockCardLedger($test);
    $f = stockCardHistoricalReceipt($test);
    $test->seed(\Database\Seeders\StockMovementMenuSeeder::class);
    return [...$f,'store'=>$f['receipt']['store_id'],'item'=>$test->item->id];
}
function stockReportUrl($action='index', $params=[]) { return route('procurement.stock-movements.'.$action,$params); }
function stockReportCard($f,$action='card',$extra=[]) { return stockReportUrl($action,['store'=>$f['store'],'item'=>$f['item'],...$extra]); }
function stockReportIssues($test, int $count = 25): void
{
    $m = InventoryMovement::firstOrFail();
    foreach (range(1,$count) as $n) {
        InventoryMovement::create(['inventory_batch_id'=>$m->inventory_batch_id,'store_id'=>$m->store_id,'item_id'=>$m->item_id,'item_code'=>$m->item_code,'item_name'=>$m->item_name,'unit'=>$m->unit,
            'movement_type'=>'department_issue_out','movement_date'=>'2026-10-26','quantity'=>'-1.000','unit_acquisition_cost'=>'0.3400','total_value'=>'-0.34','currency_code'=>'USD',
            'source_type'=>'synthetic_department_issue','source_id'=>$n,'source_line_id'=>1,'reference_no'=>sprintf('ISSUE-%03d',$n),'posted_by'=>$test->user->id,'posted_at'=>'2026-10-26 15:00:00','created_at'=>'2026-10-26 15:00:00']);
    }
}

test('stock movement reports the original 700 receipt and 238 value without changing journals or ledger',function(){
    $f=stockReportFixture($this);
    $before=['movements'=>DB::table('inventory_movements')->get()->toArray(),'grns'=>DB::table('goods_receipts')->get()->toArray(),'journals'=>DB::table('journal_entries')->get()->toArray(),'lines'=>DB::table('journal_entry_lines')->get()->toArray()];
    $this->get(stockReportUrl())->assertOk()->assertSee('Stock Movement Directory')->assertSee('Stock Card')->assertSee('STOCK CARD')->assertDontSee('balancesTab',false)->assertDontSee('movementsTab',false);
    $this->getJson(stockReportUrl())->assertOk()->assertJsonPath('data.0.quantity_in','700.000')->assertJsonPath('data.0.quantity_out','0.000')->assertJsonPath('data.0.current_balance','700.000')->assertJsonPath('data.0.stock_value','238.00');
    $this->getJson(stockReportCard($f))->assertOk()->assertJsonPath('data.current_balance','700.000')->assertJsonPath('data.stock_value','238.00')->assertJsonPath('data.batches.0.batch_no','2028-11-030');
    $this->getJson(stockReportCard($f,'transactions'))->assertOk()->assertJsonPath('data.0.reference_no','GRN-2026000001')->assertJsonPath('data.0.unit_acquisition_cost','0.3400')->assertJsonPath('data.0.running_balance','700.000')->assertJsonPath('data.0.movement_label','Goods Receipt In');
    $this->getJson(stockReportCard($f,'print'))->assertOk()->assertJsonCount(1,'transactions')->assertJsonPath('transactions.0.total_value','238.00');
    expect(DB::table('inventory_movements')->get()->toArray())->toEqual($before['movements'])->and(DB::table('goods_receipts')->get()->toArray())->toEqual($before['grns'])->and(DB::table('journal_entries')->get()->toArray())->toEqual($before['journals'])->and(DB::table('journal_entry_lines')->get()->toArray())->toEqual($before['lines']);
    $this->get(stockCardLegacyUrl())->assertRedirect(stockReportUrl());
    $this->getJson(stockCardLegacyUrl('balances'))->assertOk()->assertJsonPath('data.0.on_hand_quantity','700.000');
    expect(glob(resource_path('views/procurement/stock-movements/*.blade.php')))->toHaveCount(1);
});

test('stock movement and stock card use the exact requested column order including the printable card',function(){
    stockReportFixture($this);
    $html=$this->get(stockReportUrl())->assertOk()->getContent();
    $document=new DOMDocument;
    $previous=libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();libxml_use_internal_errors($previous);
    $xpath=new DOMXPath($document);
    $headings=function(string $id)use($xpath){$labels=[];foreach($xpath->query('//table[@id="'.$id.'"]/thead/tr/th') as $node){$labels[]=trim($node->textContent);}return $labels;};
    expect($headings('stockDirectory'))->toBe(['Item','Category','Unit','Location / Store','Qty In','Qty Out','Balance','Action']);
    expect($headings('stockCardTransactions'))->toBe(['Date','Type','Reference','Store','Qty In','Qty Out','Balance']);
    $labels=[];foreach($xpath->query('//template[@id="stockCardPrintTemplate"]//thead/tr/th') as $node){$labels[]=trim($node->textContent);}
    expect($labels)->toBe(['Date','Type','Reference','Store','Qty In','Qty Out','Balance']);
});

test('stock card running balances include earlier rows across pagination search and date filters in deterministic order',function(){
    $f=stockReportFixture($this);stockReportIssues($this);
    $this->getJson(stockReportCard($f,'transactions',['length'=>10]))->assertOk()->assertJsonCount(10,'data')->assertJsonPath('recordsTotal',26)->assertJsonPath('data.0.running_balance','700.000')->assertJsonPath('data.9.running_balance','691.000');
    $this->getJson(stockReportCard($f,'transactions',['length'=>10,'start'=>10]))->assertOk()->assertJsonPath('data.0.reference_no','ISSUE-010')->assertJsonPath('data.0.running_balance','690.000')->assertJsonPath('data.9.running_balance','681.000');
    $this->getJson(stockReportCard($f,'transactions',['length'=>10,'start'=>20]))->assertOk()->assertJsonCount(6,'data')->assertJsonPath('data.0.running_balance','680.000')->assertJsonPath('data.5.running_balance','675.000');
    $this->getJson(stockReportCard($f,'transactions',['search'=>['value'=>'ISSUE-025']]))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.running_balance','675.000');
    $this->getJson(stockReportCard($f,'transactions',['search'=>['value'=>'Department Issue']]))->assertOk()->assertJsonPath('recordsFiltered',25)->assertJsonPath('data.0.running_balance','699.000');
    $this->getJson(stockReportCard($f,'transactions',['date_from'=>'2026-10-26']))->assertOk()->assertJsonPath('recordsFiltered',25)->assertJsonPath('data.0.running_balance','699.000');
    $this->getJson(stockReportCard($f,'card',['date_from'=>'2026-10-26','date_to'=>'2026-10-26']))->assertOk()->assertJsonPath('data.opening_balance','700.000')->assertJsonPath('data.period_closing_balance','675.000');
    $this->getJson(stockReportCard($f,'print',['search'=>['value'=>'ISSUE-025']]))->assertOk()->assertJsonPath('transactions.0.running_balance','675.000');
});

test('stock movement activity filters preserve current balances and support category search sorting pagination',function(){
    $f=stockReportFixture($this);stockReportIssues($this);
    $this->getJson(stockReportUrl('index',['date_from'=>'2026-10-25','date_to'=>'2026-10-25']))->assertOk()->assertJsonPath('data.0.quantity_in','700.000')->assertJsonPath('data.0.quantity_out','0.000')->assertJsonPath('data.0.current_balance','675.000')->assertJsonPath('data.0.stock_value','229.50');
    $this->getJson(stockReportUrl('index',['date_from'=>'2026-10-26']))->assertOk()->assertJsonPath('data.0.quantity_in','0.000')->assertJsonPath('data.0.quantity_out','25.000');
    $this->getJson(stockReportUrl('index',['date_from'=>'2026-11-01']))->assertOk()->assertJsonPath('recordsFiltered',0);
    $this->getJson(stockReportUrl('index',['item_category_id'=>$this->category->id,'item_search'=>'TEST-001']))->assertOk()->assertJsonPath('recordsFiltered',1);
    $this->getJson(stockReportUrl('index',['search'=>['value'=>'missing']]))->assertJsonPath('recordsFiltered',0);
    foreach(range(0,7) as $column){$this->getJson(stockReportUrl('index',['order'=>[['column'=>$column,'dir'=>'desc']]]))->assertOk();}
    $this->getJson(stockReportUrl('index',['start'=>10,'length'=>10]))->assertOk()->assertJsonCount(0,'data');
    $this->getJson(stockReportUrl('index',['length'=>-1]))->assertUnprocessable();
    $this->getJson(stockReportCard($f,'transactions',['date_from'=>'2026-11-01','date_to'=>'2026-10-25']))->assertUnprocessable();
});

test('stock reports ignore draft and verified receipts and preserve authorized reversal history',function(){
    installStockCardLedger($this);$this->seed(\Database\Seeders\StockMovementMenuSeeder::class);
    $f=stockCardGrnFixture($this);$id=stockCardGrnSave($this,$f['receipt']);
    $this->getJson(stockReportUrl())->assertOk()->assertJsonCount(0,'data');
    stockCardGrnAct($this,$id,'verify')->assertOk();
    $this->getJson(stockReportUrl())->assertOk()->assertJsonCount(0,'data');
    stockCardGrnAct($this,$id,'post')->assertOk();stockCardGrnAct($this,$id,'post')->assertOk();
    $params=['store'=>$f['receipt']['store_id'],'item'=>$this->item->id];
    $this->getJson(stockReportUrl('transactions',$params))->assertOk()->assertJsonCount(1,'data');
    stockCardGrnAct($this,$id,'reverse',['reversal_date'=>'2026-10-25'])->assertOk();
    $this->getJson(stockReportUrl('transactions',$params))->assertOk()->assertJsonCount(2,'data')->assertJsonPath('data.1.movement_type','controlled_reversal')->assertJsonPath('data.1.running_balance','0.000');
    $this->getJson(stockReportUrl())->assertOk()->assertJsonPath('data.0.current_balance','0.000')->assertJsonPath('data.0.stock_value','0.00');
});

test('stock card transfer histories reconcile source destination and shared ledger without report writes',function(){
    $f=stockReportFixture($this);
    (require database_path('migrations/2026_10_27_080000_create_store_transfers.php'))->up();$this->seed(\Database\Seeders\StoreTransferMenuSeeder::class);
    $batch=InventoryBatch::firstOrFail();$destination=Store::where('store_type','pharmacy')->value('id');
    $service=app(\App\Services\Procurement\StoreTransferWorkflowService::class);
    $transfer=$service->save($this->user,['source_store_id'=>$f['store'],'destination_store_id'=>$destination,'transfer_date'=>'2026-10-25','items'=>[['inventory_batch_id'=>$batch->id,'quantity'=>300]]]);
    foreach(['submit','approve'] as $action){$service->decide($this->user,$transfer->id,$action,['date'=>'2026-10-25']);}
    $this->getJson(stockReportUrl('index',['store_id'=>$f['store']]))->assertOk()->assertJsonPath('data.0.current_balance','700.000')->assertJsonPath('data.0.quantity_out','0.000')->assertJsonPath('pending_transfers.0.status','approved')->assertJsonPath('pending_transfers.0.quantity','300.000');
    $this->getJson(stockReportUrl('index',['store_id'=>$destination]))->assertOk()->assertJsonCount(0,'data')->assertJsonPath('pending_transfers.0.destination_store_id',$destination);
    $card=$this->getJson(stockReportCard($f))->assertOk()->json('data.locations');
    $destinationLocation=collect($card)->firstWhere('store_id',$destination);
    expect($destinationLocation['current_balance'])->toBe('0.000')->and($destinationLocation['awaiting_dispatch_in'])->toBe('300.000')->and($destinationLocation['in_transit_in'])->toBe('0.000');
    $service->decide($this->user,$transfer->id,'dispatch',['date'=>'2026-10-25']);
    $this->getJson(stockReportUrl('index',['store_id'=>$f['store']]))->assertOk()->assertJsonPath('data.0.current_balance','400.000')->assertJsonPath('data.0.quantity_out','300.000');
    $this->getJson(stockReportUrl('index',['store_id'=>$destination]))->assertOk()->assertJsonCount(0,'data');
    $this->getJson(stockReportUrl('index',['store_id'=>$destination]))->assertOk()->assertJsonPath('pending_transfers.0.status','dispatched');
    $card=$this->getJson(stockReportCard($f))->assertOk()->json('data.locations');
    $destinationLocation=collect($card)->firstWhere('store_id',$destination);
    expect($destinationLocation['current_balance'])->toBe('0.000')->and($destinationLocation['awaiting_dispatch_in'])->toBe('0.000')->and($destinationLocation['in_transit_in'])->toBe('300.000');
    $service->decide($this->user,$transfer->id,'receive',['date'=>'2026-10-25']);
    $count=JournalEntry::count();$movements=InventoryMovement::count();
    $this->getJson(stockReportCard($f,'transactions'))->assertOk()->assertJsonPath('data.1.movement_type','store_transfer_out')->assertJsonPath('data.1.running_balance','400.000');
    $this->getJson(stockReportUrl('transactions',['store'=>$destination,'item'=>$f['item']]))->assertOk()->assertJsonPath('data.0.movement_type','store_transfer_in')->assertJsonPath('data.0.running_balance','300.000');
    $this->getJson(stockReportUrl('index',['store_id'=>$destination]))->assertOk()->assertJsonPath('data.0.stock_value','102.00')->assertJsonCount(0,'pending_transfers');
    $card=$this->getJson(stockReportCard($f))->assertOk()->json('data.locations');
    $destinationLocation=collect($card)->firstWhere('store_id',$destination);
    expect($destinationLocation['current_balance'])->toBe('300.000')->and($destinationLocation['awaiting_dispatch_in'])->toBe('0.000')->and($destinationLocation['in_transit_in'])->toBe('0.000');
    expect(JournalEntry::count())->toBe($count)->and(InventoryMovement::count())->toBe($movements);
});

test('stock movement menu migrates existing grants in place without granting all groups and remains idempotent',function(){
    installStockCardLedger($this);
    $old=Submenu::where('route_name','procurement.inventory.index')->firstOrFail();
    $group=Group::create(['name'=>'Unassigned Reporting Group','is_active'=>true]);
    $this->seed(\Database\Seeders\StockMovementMenuSeeder::class);
    $this->seed(\Database\Seeders\StockMovementMenuSeeder::class);
    $this->seed(InventoryMenuSeeder::class);
    expect(Submenu::where('route_name','procurement.stock-movements.index')->sole()->id)->toBe($old->id)->and(Submenu::where('route_name','procurement.inventory.index')->count())->toBe(0)->and(Permission::where('group_id',$group->id)->count())->toBe(0);
    $user=User::create(['username'=>'no-stock-access','password'=>'password','group_id'=>$group->id,'is_active'=>true,'must_change_password'=>false]);$this->actingAs($user);
    $this->getJson(stockReportUrl())->assertForbidden();
    foreach(['card','transactions','print'] as $route){$this->getJson(stockReportUrl($route,['store'=>1,'item'=>1]))->assertForbidden();}
    $this->getJson(stockCardLegacyUrl('balances'))->assertForbidden();
});

test('stock card preserves existing departmental store restrictions on every report endpoint',function(){
    $f=stockReportFixture($this);$central=Store::find($f['store']);$central->update(['department_id'=>$this->department->id]);
    foreach(['job_types','job_functions','branches','designations'] as $table){DB::table($table)->insert($table==='job_types'?['name'=>'Store Officer']:['name'=>'Store Officer','code'=>'STR']);}
    $employee=Employee::create(['employee_no'=>'EMP-CARD-1','first_name'=>'Assigned','last_name'=>'Storekeeper','sex'=>'female','phone'=>'123','employment_status'=>'active','department_id'=>$this->department->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $group=Group::create(['name'=>'Stock Card Viewer','is_active'=>true]);
    Permission::create(['group_id'=>$group->id,'submenu_id'=>Submenu::where('route_name','procurement.stock-movements.index')->value('id'),'can_view'=>true]);
    $user=User::create(['employee_id'=>$employee->id,'username'=>'scoped-stock','password'=>'password','group_id'=>$group->id,'is_active'=>true,'must_change_password'=>false]);$this->actingAs($user);
    $this->getJson(stockReportUrl())->assertOk()->assertJsonCount(1,'data');
    $this->getJson(stockReportCard($f))->assertOk()->assertJsonCount(1,'data.locations')->assertJsonPath('data.locations.0.store_id',$f['store']);
    $other=Store::where('store_type','pharmacy')->value('id');
    $this->getJson(stockReportUrl('index',['store_id'=>$other]))->assertForbidden();
    foreach(['card','transactions','print'] as $action){$this->getJson(stockReportUrl($action,['store'=>$other,'item'=>$f['item']]))->assertForbidden();}
});

