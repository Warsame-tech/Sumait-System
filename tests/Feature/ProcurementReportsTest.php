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
    (require database_path('migrations/2026_10_26_220000_create_inventory_ledger.php'))->up();
    (require database_path('migrations/2026_10_28_100000_create_supplier_invoice_management.php'))->up();
    $this->seed(\Database\Seeders\SupplierInvoiceMenuSeeder::class);
    // Explicit, isolated test authorization and accounting configuration.
    Permission::create(['group_id'=>$this->group->id,'submenu_id'=>Submenu::where('route_name','procurement.supplier-invoices.index')->value('id'),'can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_verify'=>true,'can_approve'=>true,'can_post'=>true,'can_reverse'=>true]);
    foreach(['payable_account'=>'210101','purchase_price_variance_account'=>'510107'] as $key=>$code){AccountingSetting::create(['setting_group'=>'procurement','setting_key'=>$key,'service_area'=>'general','account_id'=>\App\Models\Account::where('account_code',$code)->value('id'),'is_active'=>true,'is_default'=>true]);}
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

function reportQapaymentQaGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function reportQapaymentQaGrnQuoteFixture($test): array
{
    $f = reportQapaymentQaGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function reportQapaymentQaGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function reportQapaymentQaGrnQuotePost($test, $payload)
{
    return $test->postJson(reportQapaymentQaGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function reportQapaymentQaGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function reportQapaymentQaGrnAwardFixture($test): array
{
    $f = reportQapaymentQaGrnQuoteFixture($test);
    $id = reportQapaymentQaGrnQuotePost($test, $f['quote']);
    reportQapaymentQaGrnQuoteAct($test, $id, 'submit')->assertOk();
    reportQapaymentQaGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    reportQapaymentQaGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function reportQapaymentQaGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function reportQapaymentQaGrnPoSave($test, $data)
{
    return $test->postJson(reportQapaymentQaGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function reportQapaymentQaGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(reportQapaymentQaGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function reportQapaymentQaGrnFixture($test)
{
    $f = reportQapaymentQaGrnAwardFixture($test);
    $poId = reportQapaymentQaGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    reportQapaymentQaGrnPoDecision($test, $poId, 'submit')->assertOk();
    reportQapaymentQaGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function reportQapaymentQaGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function reportQapaymentQaGrnSave($test, $data)
{
    return $test->postJson(reportQapaymentQaGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function reportQapaymentQaGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(reportQapaymentQaGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function reportQapaymentQaInvoiceFixture($test,int $quantity=700,string $cost='0.3400'): array
{
    $f=reportQapaymentQaGrnFixture($test);$order=$f['order'];$line=$order->items[0];
    DB::table('purchase_order_items')->where('id',$line->id)->update(['quantity'=>$quantity,'unit_purchase_price'=>$cost,'discount'=>0,'tax'=>0,'line_total'=>(string)\Brick\Math\BigDecimal::of($cost)->multipliedBy($quantity)->toScale(4)]);
    $receipt=[...$f['receipt'],'items'=>[[...$f['receipt']['items'][0],'received_quantity'=>$quantity,'accepted_quantity'=>$quantity,'rejected_quantity'=>0,'actual_unit_cost'=>$cost,'batch_no'=>'INVOICE-QA','expiry_date'=>'2028-10-26']]];
    $grn=reportQapaymentQaGrnSave($test,$receipt);reportQapaymentQaGrnAct($test,$grn,'verify')->assertOk();reportQapaymentQaGrnAct($test,$grn,'post')->assertOk();
    $source=GoodsReceipt::find($grn)->items[0];
    return [...$f,'grn'=>$grn,'receipt_item'=>$source,'invoice'=>['supplier_id'=>$order->supplier_id,'purchase_order_id'=>$order->id,'supplier_invoice_no'=>'SUP-QA-001','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'remarks'=>'Synthetic invoice only','items'=>[['goods_receipt_item_id'=>$source->id,'quantity'=>$quantity,'unit_invoice_cost'=>$cost,'discount'=>'0.00','tax'=>'0.00']]]];
}
function reportQapaymentQaInvoiceUrl($action='index',$params=[]){return route('procurement.supplier-invoices.'.$action,$params);}
function reportQapaymentQaInvoiceSave($test,$data){return $test->postJson(reportQapaymentQaInvoiceUrl('store'),$data)->assertCreated()->json('data.id');}
function reportQapaymentQaInvoiceAct($test,$id,$action,$extra=[]){return $test->postJson(reportQapaymentQaInvoiceUrl('action',['supplierInvoice'=>$id,'action'=>$action]),['date'=>'2026-10-25','reason'=>'Authorized matching resolution',...$extra]);}

beforeEach(function(){
 (require database_path('migrations/2026_11_03_120000_create_supplier_payments.php'))->up();$this->seed(\Database\Seeders\SupplierPaymentMenuSeeder::class);
 Permission::create(['group_id'=>$this->group->id,'submenu_id'=>Submenu::where('route_name','procurement.supplier-payments.index')->value('id'),'can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_verify'=>true,'can_post'=>true,'can_reverse'=>true]);
 $this->cash=\App\Models\Account::where('account_code','110104')->firstOrFail();
 AccountingSetting::create(['setting_group'=>'payments','setting_key'=>'payment_account','service_area'=>'general','account_id'=>$this->cash->id,'is_active'=>true,'is_default'=>true]);
});
function reportQapaymentFixture($t){$f=reportQapaymentQaInvoiceFixture($t);$id=reportQapaymentQaInvoiceSave($t,$f['invoice']);reportQapaymentQaInvoiceAct($t,$id,'verify')->assertOk();reportQapaymentQaInvoiceAct($t,$id,'post')->assertOk();$t->travelTo(CarbonImmutable::parse('2026-10-26 12:00:00'));return [...$f,'invoice_id'=>$id,'payment'=>['supplier_id'=>$f['order']->supplier_id,'payment_date'=>'2026-10-25','payment_method'=>'bank_transfer','payment_account_id'=>$t->cash->id,'payment_reference'=>'BANK-QA-100','remarks'=>'QA supplier payment','allocations'=>[['supplier_invoice_id'=>$id,'amount'=>'238.00']]]];}
function reportQapaymentUrl($action='index',$params=[]){return route('procurement.supplier-payments.'.$action,$params);}
function reportQapaymentSave($t,$data){return $t->postJson(reportQapaymentUrl('store'),$data)->assertCreated()->json('data.id');}
function reportQapaymentAct($t,$id,$action,$extra=[]){return $t->postJson(reportQapaymentUrl($action,['supplierPayment'=>$id]),['date'=>'2026-10-25','reason'=>'QA authorized action',...$extra]);}
beforeEach(function(){
 (require database_path('migrations/2026_10_27_080000_create_store_transfers.php'))->up();
 $this->seed(\Database\Seeders\ProcurementReportsMenuSeeder::class);
});
function procurementReportUrl(array $params=[]){return route('reports.procurement.index',['date_from'=>'2026-01-01','date_to'=>'2026-10-26',...$params]);}
test('reports menu registration is dynamic idempotent and view only',function(){
 $this->travelTo(CarbonImmutable::parse('2026-10-26 12:00:00'));
 $menu=\App\Models\Menu::where('name','Reports')->firstOrFail();$submenu=Submenu::where('route_name','reports.procurement.index')->firstOrFail();$count=Permission::count();$sort=$menu->sort_order;
 $this->seed(\Database\Seeders\ProcurementReportsMenuSeeder::class);
 expect(\App\Models\Menu::where('name','Reports')->count())->toBe(1)->and(Submenu::where('route_name','reports.procurement.index')->count())->toBe(1)->and($menu->fresh()->sort_order)->toBe($sort)->and($menu->icon)->toBe('chart-column')->and($submenu->icon)->toBe('clipboard-list')->and($submenu->menu_id)->toBe($menu->id)->and(Permission::count())->toBe($count);
 $p=Permission::where('submenu_id',$submenu->id)->firstOrFail();expect($p->can_view)->toBeTrue()->and($p->can_create)->toBeFalse()->and($p->can_post)->toBeFalse();
 $this->get(procurementReportUrl())->assertOk()->assertSee('Procurement Reports &amp; Reconciliation',false)->assertSee('Export Excel')->assertSee('Export PDF')->assertSee('data-hospital-logo',false);
});
test('all six reports load real source records and reconcile posted balances without writes',function(){
 $f=reportQapaymentFixture($this);$input=$f['payment'];$input['allocations'][0]['amount']='100.00';$id=reportQapaymentSave($this,$input);reportQapaymentAct($this,$id,'verify')->assertOk();reportQapaymentAct($this,$id,'post')->assertOk();
 $before=[];foreach(['supplier_invoices','supplier_payments','journal_entries','journal_entry_lines','inventory_movements','accounting_audit_logs'] as $table)$before[$table]=DB::table($table)->get()->toArray();
 foreach(['purchases','statement','aging','grni','payments','summary'] as $report){$r=$this->getJson(procurementReportUrl(['report'=>$report,'draw'=>1,'start'=>0,'length'=>10]))->assertOk()->assertJsonPath('draw',1);expect($r->json('recordsFiltered'))->toBeGreaterThan(0);foreach($r->json('reconciliation') as $row)expect($row['status'])->toBe('Matched');}
 $this->getJson(procurementReportUrl(['report'=>'aging']))->assertOk()->assertJsonPath('data.0.outstanding','138.00')->assertJsonPath('totals.current','138.00');
 $this->getJson(procurementReportUrl(['report'=>'grni']))->assertOk()->assertJsonPath('totals.received_value','238.00')->assertJsonPath('totals.invoiced_value','238.00')->assertJsonPath('totals.outstanding','0.00');
 foreach($before as $table=>$rows)expect(DB::table($table)->get()->toArray())->toEqual($rows);
});
test('statement opening running balance survives search and pagination',function(){
 $f=reportQapaymentFixture($this);$input=$f['payment'];$input['allocations'][0]['amount']='100.00';$id=reportQapaymentSave($this,$input);reportQapaymentAct($this,$id,'verify')->assertOk();reportQapaymentAct($this,$id,'post')->assertOk();
 $r=$this->getJson(procurementReportUrl(['report'=>'statement','search'=>['value'=>'Payment']]))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.balance','138.00');
 $this->getJson(procurementReportUrl(['report'=>'statement','start'=>1,'length'=>10]))->assertOk()->assertJsonPath('data.0.balance','138.00');
});
test('historical cutoff includes obligations until reversal dates and displays reversal history',function(){
 $f=reportQapaymentFixture($this);$id=reportQapaymentSave($this,$f['payment']);reportQapaymentAct($this,$id,'verify')->assertOk();reportQapaymentAct($this,$id,'post')->assertOk();
 $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00'));reportQapaymentAct($this,$id,'reverse',['date'=>'2026-11-05'])->assertOk();
 $this->getJson(procurementReportUrl(['report'=>'aging','date_to'=>'2026-10-31']))->assertOk()->assertJsonCount(0,'data');
 $this->getJson(procurementReportUrl(['report'=>'payments','status'=>'posted','date_to'=>'2026-10-31']))->assertOk()->assertJsonPath('data.0.status','posted')->assertJsonPath('data.0.net_paid','238.00');
 $this->getJson(procurementReportUrl(['report'=>'aging','date_to'=>'2026-11-06']))->assertOk()->assertJsonPath('data.0.outstanding','238.00');
 reportQapaymentQaInvoiceAct($this,$f['invoice_id'],'reverse',['date'=>'2026-11-07'])->assertOk();
 $this->getJson(procurementReportUrl(['report'=>'aging','date_to'=>'2026-11-06']))->assertOk()->assertJsonPath('data.0.outstanding','238.00');
 $r=$this->getJson(procurementReportUrl(['report'=>'statement','date_to'=>'2026-11-10']))->assertOk()->assertJsonCount(4,'data');expect($r->json('data.3.balance'))->toBe('0.00');
 $this->getJson(procurementReportUrl(['report'=>'aging','date_to'=>'2026-11-10']))->assertOk()->assertJsonCount(0,'data');
 $this->getJson(procurementReportUrl(['report'=>'grni','date_to'=>'2026-11-10']))->assertOk()->assertJsonPath('totals.outstanding','238.00');
});
test('aging uses chosen cutoff and exact day bucket boundaries',function(){
 $f=reportQapaymentFixture($this);$this->travelTo(CarbonImmutable::parse('2027-04-10'));
 foreach([0=>'current',1=>'days_1_30',30=>'days_1_30',31=>'days_31_60',60=>'days_31_60',61=>'days_61_90',90=>'days_61_90',91=>'days_over_90'] as $days=>$bucket){$cutoff=CarbonImmutable::parse('2026-11-24')->addDays($days)->toDateString();$this->getJson(procurementReportUrl(['report'=>'aging','date_to'=>$cutoff]))->assertOk()->assertJsonPath('data.0.'.$bucket,'238.00');}
});
test('supplier store status search and pagination filters agree with export totals',function(){
 $f=reportQapaymentFixture($this);
 $r=$this->getJson(procurementReportUrl(['report'=>'purchases','supplier_id'=>$f['order']->supplier_id,'store_id'=>GoodsReceipt::find($f['grn'])->store_id,'search'=>['value'=>$f['receipt_item']->item_name]]))->assertOk()->assertJsonCount(1,'data');
 $this->getJson(procurementReportUrl(['report'=>'purchases','start'=>10,'length'=>10]))->assertOk()->assertJsonCount(0,'data');
 $this->getJson(procurementReportUrl(['report'=>'purchases','status'=>'cancelled']))->assertOk()->assertJsonCount(0,'data');
 $this->getJson(procurementReportUrl(['report'=>'aging','store_id'=>GoodsReceipt::find($f['grn'])->store_id]))->assertUnprocessable();
 $this->getJson(procurementReportUrl(['report'=>'aging','status'=>'draft']))->assertUnprocessable();
 $this->getJson(procurementReportUrl(['date_from'=>'2026-10-26','date_to'=>'2026-10-25']))->assertUnprocessable();
 $filtered=$this->getJson(procurementReportUrl(['report'=>'grni','supplier_id'=>$f['order']->supplier_id]))->assertOk();expect($filtered->json('reconciliation.0.status'))->toBe('Not comparable');
});
test('xlsx export is a genuine workbook with exact filtered rows totals and dynamic hospital logo',function(){
 $f=reportQapaymentFixture($this);$query=['report'=>'aging','supplier_id'=>$f['order']->supplier_id];$json=$this->getJson(procurementReportUrl([...$query,'export'=>'data']))->assertOk()->json();
 $response=$this->get(procurementReportUrl([...$query,'export'=>'excel']))->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');$bytes=$response->getContent();expect(substr($bytes,0,2))->toBe('PK');
 $file=tempnam(sys_get_temp_dir(),'report-test-');file_put_contents($file,$bytes);$zip=new ZipArchive;expect($zip->open($file))->toBeTrue();$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');expect($sheet)->toContain($json['totals']['outstanding'],$json['data'][0]['reference'],'DR. SUMAIT HOSPITAL');expect($zip->getFromName('xl/media/logo.png'))->not->toBeFalse();foreach(['[Content_Types].xml','xl/workbook.xml','xl/worksheets/sheet1.xml','xl/styles.xml','xl/drawings/drawing1.xml'] as $part)expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();$zip->close();unlink($file);
});
test('reports deny unauthorized users and enforce store visibility on every endpoint',function(){
 $f=reportQapaymentFixture($this);$submenu=Submenu::where('route_name','reports.procurement.index')->first();Permission::where('submenu_id',$submenu->id)->update(['can_view'=>false]);
 foreach([[],['export'=>'excel'],['export'=>'data']] as $params)$this->getJson(procurementReportUrl($params))->assertForbidden();
 Permission::where('submenu_id',$submenu->id)->update(['can_view'=>true]);$this->group->update(['name'=>'Restricted Reporting']);$this->user->unsetRelation('group');
 $this->getJson(procurementReportUrl(['report'=>'grni']))->assertOk()->assertJsonCount(0,'data')->assertJsonPath('reconciliation.0.status','Not comparable');
 $this->getJson(procurementReportUrl(['report'=>'grni','store_id'=>GoodsReceipt::find($f['grn'])->store_id]))->assertForbidden();
 $this->getJson(procurementReportUrl(['report'=>'aging']))->assertOk()->assertJsonCount(0,'data');
});
