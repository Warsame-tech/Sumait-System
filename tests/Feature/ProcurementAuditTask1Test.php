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

function auditQapaymentQaGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function auditQapaymentQaGrnQuoteFixture($test): array
{
    $f = auditQapaymentQaGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function auditQapaymentQaGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function auditQapaymentQaGrnQuotePost($test, $payload)
{
    return $test->postJson(auditQapaymentQaGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function auditQapaymentQaGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function auditQapaymentQaGrnAwardFixture($test): array
{
    $f = auditQapaymentQaGrnQuoteFixture($test);
    $id = auditQapaymentQaGrnQuotePost($test, $f['quote']);
    auditQapaymentQaGrnQuoteAct($test, $id, 'submit')->assertOk();
    auditQapaymentQaGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    auditQapaymentQaGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function auditQapaymentQaGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function auditQapaymentQaGrnPoSave($test, $data)
{
    return $test->postJson(auditQapaymentQaGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function auditQapaymentQaGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(auditQapaymentQaGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function auditQapaymentQaGrnFixture($test)
{
    $f = auditQapaymentQaGrnAwardFixture($test);
    $poId = auditQapaymentQaGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    auditQapaymentQaGrnPoDecision($test, $poId, 'submit')->assertOk();
    auditQapaymentQaGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function auditQapaymentQaGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function auditQapaymentQaGrnSave($test, $data)
{
    return $test->postJson(auditQapaymentQaGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function auditQapaymentQaGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(auditQapaymentQaGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function auditQapaymentQaInvoiceFixture($test,int $quantity=700,string $cost='0.3400'): array
{
    $f=auditQapaymentQaGrnFixture($test);$order=$f['order'];$line=$order->items[0];
    DB::table('purchase_order_items')->where('id',$line->id)->update(['quantity'=>$quantity,'unit_purchase_price'=>$cost,'discount'=>0,'tax'=>0,'line_total'=>(string)\Brick\Math\BigDecimal::of($cost)->multipliedBy($quantity)->toScale(4)]);
    $receipt=[...$f['receipt'],'items'=>[[...$f['receipt']['items'][0],'received_quantity'=>$quantity,'accepted_quantity'=>$quantity,'rejected_quantity'=>0,'actual_unit_cost'=>$cost,'batch_no'=>'INVOICE-QA','expiry_date'=>'2028-10-26']]];
    $grn=auditQapaymentQaGrnSave($test,$receipt);auditQapaymentQaGrnAct($test,$grn,'verify')->assertOk();auditQapaymentQaGrnAct($test,$grn,'post')->assertOk();
    $source=GoodsReceipt::find($grn)->items[0];
    return [...$f,'grn'=>$grn,'receipt_item'=>$source,'invoice'=>['supplier_id'=>$order->supplier_id,'purchase_order_id'=>$order->id,'supplier_invoice_no'=>'SUP-QA-001','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'remarks'=>'Synthetic invoice only','items'=>[['goods_receipt_item_id'=>$source->id,'quantity'=>$quantity,'unit_invoice_cost'=>$cost,'discount'=>'0.00','tax'=>'0.00']]]];
}
function auditQapaymentQaInvoiceUrl($action='index',$params=[]){return route('procurement.supplier-invoices.'.$action,$params);}
function auditQapaymentQaInvoiceSave($test,$data){return $test->postJson(auditQapaymentQaInvoiceUrl('store'),$data)->assertCreated()->json('data.id');}
function auditQapaymentQaInvoiceAct($test,$id,$action,$extra=[]){return $test->postJson(auditQapaymentQaInvoiceUrl('action',['supplierInvoice'=>$id,'action'=>$action]),['date'=>'2026-10-25','reason'=>'Authorized matching resolution',...$extra]);}

beforeEach(function(){
 (require database_path('migrations/2026_11_03_120000_create_supplier_payments.php'))->up();$this->seed(\Database\Seeders\SupplierPaymentMenuSeeder::class);
 Permission::create(['group_id'=>$this->group->id,'submenu_id'=>Submenu::where('route_name','procurement.supplier-payments.index')->value('id'),'can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_verify'=>true,'can_post'=>true,'can_reverse'=>true]);
 $this->cash=\App\Models\Account::where('account_code','110104')->firstOrFail();
 AccountingSetting::create(['setting_group'=>'payments','setting_key'=>'payment_account','service_area'=>'general','account_id'=>$this->cash->id,'is_active'=>true,'is_default'=>true]);
});
function auditQapaymentFixture($t){$f=auditQapaymentQaInvoiceFixture($t);$id=auditQapaymentQaInvoiceSave($t,$f['invoice']);auditQapaymentQaInvoiceAct($t,$id,'verify')->assertOk();auditQapaymentQaInvoiceAct($t,$id,'post')->assertOk();return [...$f,'invoice_id'=>$id,'payment'=>['supplier_id'=>$f['order']->supplier_id,'payment_date'=>'2026-10-25','payment_method'=>'bank_transfer','payment_account_id'=>$t->cash->id,'payment_reference'=>'BANK-QA-100','remarks'=>'QA supplier payment','allocations'=>[['supplier_invoice_id'=>$id,'amount'=>'238.00']]]];}
function auditQapaymentUrl($action='index',$params=[]){return route('procurement.supplier-payments.'.$action,$params);}
function auditQapaymentSave($t,$data){return $t->postJson(auditQapaymentUrl('store'),$data)->assertCreated()->json('data.id');}
function auditQapaymentAct($t,$id,$action,$extra=[]){return $t->postJson(auditQapaymentUrl($action,['supplierPayment'=>$id]),['date'=>'2026-10-25','reason'=>'QA authorized action',...$extra]);}
test('task 1 item master price edits preserve posted purchasing inventory and journal snapshots',function(){
 $f=auditQapaymentFixture($this);$item=Item::find($f['receipt_item']->item_id);$before=[];foreach(['purchase_order_items','goods_receipts','goods_receipt_items','supplier_quotations','supplier_quotation_items','supplier_invoices','supplier_invoice_items','journal_entries','journal_entry_lines','inventory_movements'] as $table)$before[$table]=DB::table($table)->orderBy('id')->get()->toArray();
 $payload=$item->only(['item_code','name','item_category_id','item_type','unit','description','purchase_cost','selling_price','track_batch','track_expiry','is_stock_item','is_active']);$payload['purchase_cost']='88.1234';$payload['selling_price']='99.5678';
 $this->putJson(route('procurement.items.update',$item->id),$payload)->assertOk();expect($item->fresh()->purchase_cost)->toBe('88.1234')->and($item->fresh()->selling_price)->toBe('99.5678');
 foreach($before as $table=>$rows)expect(DB::table($table)->orderBy('id')->get()->toArray())->toEqual($rows);
});
test('task 1 item directory sorts actual price unit category and status columns and validates filters',function(){
 $this->item->update(['purchase_cost'=>'9.0000','selling_price'=>'12.0000','unit'=>'vial']);$this->item2->update(['purchase_cost'=>'1.0000','selling_price'=>'3.0000','unit'=>'capsule']);
 foreach([4,5,6] as $column)$this->getJson(route('procurement.items.index',['order'=>[['column'=>$column,'dir'=>'asc']]]))->assertOk()->assertJsonPath('data.0.id',$this->item2->id);
 $first=ItemCategory::create(['code'=>'AUDIT-FIRST','name'=>'AAA Audit Category','is_active'=>true]);$this->item2->update(['item_category_id'=>$first->id,'is_active'=>false]);
 foreach([3,7] as $column)$this->getJson(route('procurement.items.index',['order'=>[['column'=>$column,'dir'=>'asc']]]))->assertOk()->assertJsonPath('data.0.id',$this->item2->id);
 $this->getJson(route('procurement.items.index',['search'=>['value'=>['invalid']]]))->assertUnprocessable()->assertJsonValidationErrors('search.value');
 $this->getJson(route('procurement.items.index',['is_active'=>'not-valid']))->assertUnprocessable();
 $this->patchJson(route('procurement.items.status',999999))->assertNotFound()->assertDontSee('SQLSTATE');
 $this->patchJson(route('procurement.item-categories.status',999999))->assertNotFound();
});
