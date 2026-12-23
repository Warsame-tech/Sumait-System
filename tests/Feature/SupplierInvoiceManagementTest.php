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

function invoiceGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function invoiceGrnQuoteFixture($test): array
{
    $f = invoiceGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function invoiceGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function invoiceGrnQuotePost($test, $payload)
{
    return $test->postJson(invoiceGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function invoiceGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function invoiceGrnAwardFixture($test): array
{
    $f = invoiceGrnQuoteFixture($test);
    $id = invoiceGrnQuotePost($test, $f['quote']);
    invoiceGrnQuoteAct($test, $id, 'submit')->assertOk();
    invoiceGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    invoiceGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function invoiceGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function invoiceGrnPoSave($test, $data)
{
    return $test->postJson(invoiceGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function invoiceGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(invoiceGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function invoiceGrnFixture($test)
{
    $f = invoiceGrnAwardFixture($test);
    $poId = invoiceGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    invoiceGrnPoDecision($test, $poId, 'submit')->assertOk();
    invoiceGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function invoiceGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function invoiceGrnSave($test, $data)
{
    return $test->postJson(invoiceGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function invoiceGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(invoiceGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function supplierInvoiceFixture($test,int $quantity=700,string $cost='0.3400'): array
{
    $f=invoiceGrnFixture($test);$order=$f['order'];$line=$order->items[0];
    DB::table('purchase_order_items')->where('id',$line->id)->update(['quantity'=>$quantity,'unit_purchase_price'=>$cost,'discount'=>0,'tax'=>0,'line_total'=>(string)\Brick\Math\BigDecimal::of($cost)->multipliedBy($quantity)->toScale(4)]);
    $receipt=[...$f['receipt'],'items'=>[[...$f['receipt']['items'][0],'received_quantity'=>$quantity,'accepted_quantity'=>$quantity,'rejected_quantity'=>0,'actual_unit_cost'=>$cost,'batch_no'=>'INVOICE-QA','expiry_date'=>'2028-10-26']]];
    $grn=invoiceGrnSave($test,$receipt);invoiceGrnAct($test,$grn,'verify')->assertOk();invoiceGrnAct($test,$grn,'post')->assertOk();
    $source=GoodsReceipt::find($grn)->items[0];
    return [...$f,'grn'=>$grn,'receipt_item'=>$source,'invoice'=>['supplier_id'=>$order->supplier_id,'purchase_order_id'=>$order->id,'supplier_invoice_no'=>'SUP-QA-001','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'remarks'=>'Synthetic invoice only','items'=>[['goods_receipt_item_id'=>$source->id,'quantity'=>$quantity,'unit_invoice_cost'=>$cost,'discount'=>'0.00','tax'=>'0.00']]]];
}
function supplierInvoiceUrl($action='index',$params=[]){return route('procurement.supplier-invoices.'.$action,$params);}
function supplierInvoiceSave($test,$data){return $test->postJson(supplierInvoiceUrl('store'),$data)->assertCreated()->json('data.id');}
function supplierInvoiceAct($test,$id,$action,$extra=[]){return $test->postJson(supplierInvoiceUrl('action',['supplierInvoice'=>$id,'action'=>$action]),['date'=>'2026-10-25','reason'=>'Authorized matching resolution',...$extra]);}

test('supplier invoice 238 clears actual GRNI and recognizes trade payable without duplicating stock',function(){
    $f=supplierInvoiceFixture($this);$stock=DB::table('inventory_movements')->get()->toArray();$grn=GoodsReceipt::with('items')->find($f['grn'])->toArray();
    $id=supplierInvoiceSave($this,$f['invoice']);$invoice=\App\Models\SupplierInvoice::find($id);
    expect($invoice->invoice_no)->toBe('SIN-2026000001')->and($invoice->total)->toBe('238.00')->and($invoice->grni_value)->toBe('238.00')->and($invoice->remaining_balance)->toBe('0.00')->and(JournalEntry::count())->toBe(1);
    supplierInvoiceAct($this,$id,'post')->assertUnprocessable();supplierInvoiceAct($this,$id,'verify',['reason'=>''])->assertOk();
    expect(JournalEntry::count())->toBe(1);
    supplierInvoiceAct($this,$id,'post')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();
    $invoice->refresh();$j=$invoice->journal;
    expect($invoice->remaining_balance)->toBe('238.00')->and($invoice->payment_status)->toBe('unpaid')->and($invoice->amount_paid)->toBe('0.00')->and($j->status)->toBe('posted')->and($j->source_type)->toBe('supplier_invoice')->and($j->total_debit)->toBe('238.00')->and($j->total_credit)->toBe('238.00')->and($j->lines)->toHaveCount(2);
    $grni=\App\Models\Account::where('account_code','210108')->value('id');$ap=\App\Models\Account::where('account_code','210101')->value('id');
    expect($j->lines->firstWhere('account_id',$grni)->debit)->toBe('238.00')->and($j->lines->firstWhere('account_id',$ap)->credit)->toBe('238.00')->and(JournalEntry::count())->toBe(2);
    expect(DB::table('inventory_movements')->get()->toArray())->toEqual($stock)->and(GoodsReceipt::with('items')->find($f['grn'])->toArray())->toEqual($grn);
    $this->getJson(supplierInvoiceUrl('show',$id))->assertOk()->assertJsonPath('supplier_outstanding','238.00');
    invoiceGrnAct($this,$f['grn'],'reverse',['reversal_date'=>'2026-10-25'])->assertUnprocessable();
    $this->putJson(supplierInvoiceUrl('update',$id),$f['invoice'])->assertUnprocessable();
});

test('partial invoices reserve quantities across drafts verified posted and release cancelled or reversed quantities',function(){
    $f=supplierInvoiceFixture($this);$first=[...$f['invoice'],'items'=>[[...$f['invoice']['items'][0],'quantity'=>300]]];
    $a=supplierInvoiceSave($this,$first);
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(1,'results');
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$f['order']->id,'supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonPath('data.0.available_quantity','400.000');
    $this->postJson(supplierInvoiceUrl('store'),[...$f['invoice'],'supplier_invoice_no'=>'OVER'])->assertUnprocessable();
    $b=supplierInvoiceSave($this,[...$f['invoice'],'supplier_invoice_no'=>'SUP-QA-002','items'=>[[...$f['invoice']['items'][0],'quantity'=>400]]]);
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(0,'results');
    foreach([$a,$b] as $id){supplierInvoiceAct($this,$id,'verify')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();}
    expect(app(\App\Services\Procurement\SupplierInvoiceWorkflowService::class)->outstanding($f['order']->supplier_id))->toBe('238.00');
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$f['order']->id,'supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(0,'data');
    supplierInvoiceAct($this,$a,'reverse')->assertOk();supplierInvoiceAct($this,$a,'reverse')->assertOk();
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(1,'results');
    expect(app(\App\Services\Procurement\SupplierInvoiceWorkflowService::class)->outstanding($f['order']->supplier_id))->toBe('136.00');
    $c=supplierInvoiceSave($this,[...$first,'supplier_invoice_no'=>'SUP-QA-003']);supplierInvoiceAct($this,$c,'cancel')->assertOk();
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(1,'results');
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$f['order']->id,'supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonPath('data.0.available_quantity','300.000');
    expect(\App\Models\InventoryMovement::count())->toBe(1);
});

test('supplier invoice duplicate numbers normalized per supplier and invalid matching cannot bypass validation',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);
    $this->postJson(supplierInvoiceUrl('store'),[...$f['invoice'],'supplier_invoice_no'=>'  sup-qa-001  '])->assertUnprocessable();
    $this->putJson(supplierInvoiceUrl('update',$id),[...$f['invoice'],'remarks'=>'Draft corrected'])->assertOk();
    foreach([['items'=>[[...$f['invoice']['items'][0],'quantity'=>701]]],['items'=>[[...$f['invoice']['items'][0],'discount'=>999]]],['amount_paid'=>1],['status'=>'posted'],['supplier_invoice_no'=>' '],['due_date'=>'2026-10-24']] as $bad){$this->postJson(supplierInvoiceUrl('store'),[...$f['invoice'],'supplier_invoice_no'=>'INVALID',...$bad])->assertUnprocessable();}
    supplierInvoiceAct($this,$id,'cancel')->assertOk();
    $this->postJson(supplierInvoiceUrl('store'),$f['invoice'])->assertUnprocessable();
    $other=Supplier::create(['name'=>'Wrong Supplier','phone'=>'123456','payment_terms_days'=>0,'currency_code'=>'USD','is_active'=>true]);
    $this->postJson(supplierInvoiceUrl('store'),[...$f['invoice'],'supplier_id'=>$other->id])->assertUnprocessable();
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$f['order']->id,'supplier_id'=>$other->id]))->assertUnprocessable();
});

test('positive and negative invoice price variances use authorized expense treatment without changing inventory',function(){
    $f=supplierInvoiceFixture($this);$stock=DB::table('inventory_movements')->get()->toArray();
    foreach(['0.3500'=>'7.00','0.3300'=>'-7.00'] as $cost=>$variance){
        $id=supplierInvoiceSave($this,[...$f['invoice'],'supplier_invoice_no'=>'VAR-'.$cost,'items'=>[[...$f['invoice']['items'][0],'unit_invoice_cost'=>$cost]]]);
        supplierInvoiceAct($this,$id,'verify',['reason'=>''])->assertUnprocessable();
        supplierInvoiceAct($this,$id,'verify')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();
        $i=\App\Models\SupplierInvoice::find($id);expect($i->variance)->toBe($variance)->and($i->journal->lines)->toHaveCount(3);
        $line=$i->journal->lines->firstWhere('account_id',\App\Models\Account::where('account_code','510107')->value('id'));
        expect($variance==='7.00'?$line->debit:$line->credit)->toBe('7.00');supplierInvoiceAct($this,$id,'reverse')->assertOk();
    }
    expect(DB::table('inventory_movements')->get()->toArray())->toEqual($stock);
});

test('missing variance mapping payable mapping closed period and failed posting leave matching and journal atomic',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,[...$f['invoice'],'items'=>[[...$f['invoice']['items'][0],'unit_invoice_cost'=>'0.3500']]]);
    $variance=AccountingSetting::mapping('procurement','purchase_price_variance_account')->firstOrFail();$variance->update(['is_active'=>false]);supplierInvoiceAct($this,$id,'verify')->assertUnprocessable();
    $variance->update(['is_active'=>true]);supplierInvoiceAct($this,$id,'verify')->assertOk();
    $payable=AccountingSetting::mapping('procurement','payable_account')->firstOrFail();$payable->update(['is_active'=>false]);supplierInvoiceAct($this,$id,'post')->assertUnprocessable();$payable->update(['is_active'=>true]);
    $this->period->update(['status'=>'closed']);supplierInvoiceAct($this,$id,'post')->assertUnprocessable();
    expect(\App\Models\SupplierInvoice::find($id)->status)->toBe('verified')->and(JournalEntry::count())->toBe(1)->and(\App\Models\InventoryMovement::count())->toBe(1);
    $this->period->update(['status'=>'open']);supplierInvoiceAct($this,$id,'post')->assertOk();
});

test('supplier invoice permissions govern every workflow and variance authorization',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);
    $p=Permission::where('group_id',$this->group->id)->where('submenu_id',Submenu::where('route_name',\App\Services\Procurement\SupplierInvoiceWorkflowService::ROUTE)->value('id'))->firstOrFail();
    $p->update(['can_create'=>false]);$this->postJson(supplierInvoiceUrl('store'),$f['invoice'])->assertForbidden();
    $p->update(['can_edit'=>false]);$this->putJson(supplierInvoiceUrl('update',$id),$f['invoice'])->assertForbidden();
    $p->update(['can_verify'=>false]);supplierInvoiceAct($this,$id,'verify')->assertForbidden();
    $p->update(['can_verify'=>true]);supplierInvoiceAct($this,$id,'verify')->assertOk();
    $p->update(['can_post'=>false]);supplierInvoiceAct($this,$id,'post')->assertForbidden();$p->update(['can_post'=>true]);supplierInvoiceAct($this,$id,'post')->assertOk();
    $p->update(['can_reverse'=>false]);supplierInvoiceAct($this,$id,'reverse')->assertForbidden();
    $p->update(['can_view'=>false]);$this->getJson(supplierInvoiceUrl())->assertForbidden();$this->getJson(supplierInvoiceUrl('show',$id))->assertForbidden();
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertForbidden();
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$f['order']->id,'supplier_id'=>$f['order']->supplier_id]))->assertForbidden();
});

test('invoice directory lookup A4 voucher search filters pagination and supplier balance are read only',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);
    $this->get(supplierInvoiceUrl())->assertOk()->assertSee('SUPPLIER INVOICE RECORD')->assertSee('Invoice Verification Voucher')->assertSee('ISBITAALKA DR. SUMAIT')->assertSee('Signature:')->assertSee('not a supplier-issued tax invoice');
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$f['order']->supplier_id]))->assertOk()->assertJsonCount(0,'results');
    $this->getJson(supplierInvoiceUrl('index',['search'=>['value'=>'SUP-QA-001'],'status'=>'draft']))->assertOk()->assertJsonPath('recordsFiltered',1)->assertJsonPath('data.0.grn_references.0','GRN-2026000001');
    foreach(range(0,8) as $col){$this->getJson(supplierInvoiceUrl('index',['order'=>[['column'=>$col,'dir'=>'asc']]]))->assertOk();}
    $this->getJson(supplierInvoiceUrl('index',['start'=>10,'length'=>10]))->assertOk()->assertJsonCount(0,'data');
    $this->getJson(supplierInvoiceUrl('index',['length'=>-1]))->assertUnprocessable();
    $this->getJson(supplierInvoiceUrl('index',['date_from'=>'2026-10-26','date_to'=>'2026-10-25']))->assertUnprocessable();
    $this->getJson(supplierInvoiceUrl('show',$id))->assertOk()->assertJsonPath('supplier_outstanding','0.00');
    expect(glob(resource_path('views/procurement/supplier-invoices/*.blade.php')))->toHaveCount(1)->and(JournalEntry::count())->toBe(1);
    $this->seed(\Database\Seeders\SupplierInvoiceMenuSeeder::class);expect(Submenu::where('route_name',\App\Services\Procurement\SupplierInvoiceWorkflowService::ROUTE)->count())->toBe(1);
});



test('multiple posted GRNs on one PO preserve item identities and independently clear receipt allocations',function(){
    $f=invoiceGrnFixture($this);$receiptLine=[...$f['receipt']['items'][0],'received_quantity'=>10,'accepted_quantity'=>10,'rejected_quantity'=>0];
    $sources=[];
    foreach(['BATCH-ONE','BATCH-TWO'] as $batch){$grn=invoiceGrnSave($this,[...$f['receipt'],'delivery_reference'=>$batch,'items'=>[[...$receiptLine,'batch_no'=>$batch]]]);invoiceGrnAct($this,$grn,'verify')->assertOk();invoiceGrnAct($this,$grn,'post')->assertOk();$sources[]=GoodsReceipt::find($grn)->items[0];}
    $payload=['supplier_id'=>$f['order']->supplier_id,'purchase_order_id'=>$f['order']->id,'supplier_invoice_no'=>'MULTI-GRN','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'items'=>array_map(fn($l)=>['goods_receipt_item_id'=>$l->id,'quantity'=>10,'unit_invoice_cost'=>'2.1234','discount'=>'0.33','tax'=>'0.67'],$sources)];
    $id=supplierInvoiceSave($this,$payload);
    $this->getJson(supplierInvoiceUrl('show',$id))->assertOk()->assertJsonCount(2,'data.grn_references')->assertJsonCount(2,'data.items');
    // Differences from the GRN actual cost are reviewed explicitly, not overwritten.
    supplierInvoiceAct($this,$id,'verify')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();
    expect(\App\Models\SupplierInvoice::find($id)->total)->toBe('43.14')->and(\App\Models\SupplierInvoice::find($id)->grni_value)->toBe('43.14')->and(\App\Models\InventoryMovement::count())->toBe(2);
});

test('partial invoice rounding clears exact remaining GRNI cents and cannot strand original liability',function(){
    $f=supplierInvoiceFixture($this,3,'0.3333');$ids=[];
    foreach(range(1,3) as $n){$ids[]=supplierInvoiceSave($this,[...$f['invoice'],'supplier_invoice_no'=>'ROUND-'.$n,'items'=>[[...$f['invoice']['items'][0],'quantity'=>1]]]);}
    expect(\App\Models\SupplierInvoice::find($ids[0])->grni_value)->toBe('0.33')->and(\App\Models\SupplierInvoice::find($ids[1])->grni_value)->toBe('0.33')->and(\App\Models\SupplierInvoice::find($ids[2])->grni_value)->toBe('0.34');
    foreach($ids as $id){supplierInvoiceAct($this,$id,'verify')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();}
    $grni=\App\Models\Account::where('account_code','210108')->value('id');
    $net=DB::table('journal_entry_lines')->where('account_id',$grni)->selectRaw('SUM(credit)-SUM(debit) AS balance')->first();
    expect((float)$net->balance)->toBe(0.0)->and(\App\Models\InventoryMovement::count())->toBe(1);
});

test('invoice variance resolution requires approval ability beyond verify and tax differences cannot offset silently',function(){
    $f=supplierInvoiceFixture($this);
    $id=supplierInvoiceSave($this,[...$f['invoice'],'items'=>[[...$f['invoice']['items'][0],'discount'=>'1.00','tax'=>'1.00']]]);
    $this->getJson(supplierInvoiceUrl('show',$id))->assertOk()->assertJsonPath('data.items.0.po_expected_discount','0.00')->assertJsonPath('data.items.0.discount','1.00')->assertJsonPath('data.items.0.po_expected_tax','0.00')->assertJsonPath('data.items.0.tax','1.00');
    $p=Permission::where('group_id',$this->group->id)->where('submenu_id',Submenu::where('route_name',\App\Services\Procurement\SupplierInvoiceWorkflowService::ROUTE)->value('id'))->firstOrFail();
    $p->update(['can_approve'=>false]);supplierInvoiceAct($this,$id,'verify')->assertForbidden();
    $p->update(['can_approve'=>true]);supplierInvoiceAct($this,$id,'verify',['reason'=>''])->assertUnprocessable();supplierInvoiceAct($this,$id,'verify')->assertOk();
    expect(\App\Models\SupplierInvoice::find($id)->variance_authorized_by)->toBe($this->user->id);
});

test('draft and verified GRNs cannot be invoiced and linked invoices block original GRN reversal',function(){
    $f=invoiceGrnFixture($this);$grn=invoiceGrnSave($this,$f['receipt']);$source=GoodsReceipt::find($grn)->items[0];
    $payload=['supplier_id'=>$f['order']->supplier_id,'purchase_order_id'=>$f['order']->id,'supplier_invoice_no'=>'UNPOSTED','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'items'=>[['goods_receipt_item_id'=>$source->id,'quantity'=>10,'unit_invoice_cost'=>'2.1567','discount'=>0,'tax'=>0]]];
    $this->postJson(supplierInvoiceUrl('store'),$payload)->assertUnprocessable();invoiceGrnAct($this,$grn,'verify')->assertOk();$this->postJson(supplierInvoiceUrl('store'),$payload)->assertUnprocessable();invoiceGrnAct($this,$grn,'post')->assertOk();
    $id=supplierInvoiceSave($this,$payload);invoiceGrnAct($this,$grn,'reverse',['reversal_date'=>'2026-10-25'])->assertUnprocessable();
    supplierInvoiceAct($this,$id,'cancel')->assertOk();invoiceGrnAct($this,$grn,'reverse',['reversal_date'=>'2026-10-25'])->assertOk();
});

test('journal creation failure rolls invoice and payable recognition back atomically',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);supplierInvoiceAct($this,$id,'verify')->assertOk();
    JournalEntry::creating(fn()=>throw new RuntimeException('Synthetic accounting failure'));
    try{supplierInvoiceAct($this,$id,'post')->assertStatus(500);expect(\App\Models\SupplierInvoice::find($id)->status)->toBe('verified')->and(JournalEntry::count())->toBe(1)->and(app(\App\Services\Procurement\SupplierInvoiceWorkflowService::class)->outstanding($f['order']->supplier_id))->toBe('0.00');}
    finally{JournalEntry::flushEventListeners();}
});

test('controlled invoice reversal restores GRNI preserves the original journal and enforces reasons and dates',function(){
    $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);supplierInvoiceAct($this,$id,'verify')->assertOk();supplierInvoiceAct($this,$id,'post')->assertOk();
    $invoice=\App\Models\SupplierInvoice::find($id);$original=$invoice->journal->toArray();
    supplierInvoiceAct($this,$id,'cancel')->assertUnprocessable();supplierInvoiceAct($this,$id,'reverse',['reason'=>''])->assertUnprocessable();supplierInvoiceAct($this,$id,'reverse',['date'=>'2026-10-24'])->assertUnprocessable();
    supplierInvoiceAct($this,$id,'reverse')->assertOk();supplierInvoiceAct($this,$id,'reverse')->assertOk();$invoice->refresh();
    expect($invoice->journal->toArray())->toEqual($original)->and($invoice->reversalJournal->reversal_of_id)->toBe($invoice->journal_entry_id)->and($invoice->reversalJournal->total_debit)->toBe('238.00')->and($invoice->remaining_balance)->toBe('0.00')->and(JournalEntry::count())->toBe(3);
    expect(fn()=>$invoice->items[0]->update(['quantity'=>1]))->toThrow(DomainException::class);
    expect(fn()=>$invoice->delete())->toThrow(DomainException::class);
    invoiceGrnAct($this,$f['grn'],'reverse',['reversal_date'=>'2026-10-25'])->assertOk();
});




test('supplier invoice menu seeding never grants permissions or changes financial mappings automatically',function(){
    $id=Submenu::where('route_name',\App\Services\Procurement\SupplierInvoiceWorkflowService::ROUTE)->value('id');
    Permission::where('submenu_id',$id)->delete();
    AccountingSetting::mapping('procurement','payable_account')->delete();AccountingSetting::mapping('procurement','purchase_price_variance_account')->delete();
    $before=AccountingSetting::orderBy('id')->get()->toArray();
    $this->seed(\Database\Seeders\SupplierInvoiceMenuSeeder::class);
    expect(Permission::where('submenu_id',$id)->count())->toBe(0)->and(AccountingSetting::orderBy('id')->get()->toArray())->toBe($before)->and(Submenu::where('route_name',\App\Services\Procurement\SupplierInvoiceWorkflowService::ROUTE)->count())->toBe(1);
});

test('informative PO lookup searches department supplier and actual received items with allocation summaries',function(){
    $f=supplierInvoiceFixture($this);$po=$f['order']->refresh();$item=$f['receipt_item'];
    foreach([$po->po_no,$po->supplier_name,$po->department_name,$item->item_code,$item->item_name] as $term){
        $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$po->supplier_id,'q'=>$term]))->assertOk()->assertJsonCount(1,'results')->assertJsonPath('results.0.po_no',$po->po_no)->assertJsonPath('results.0.department_name',$po->department_name)->assertJsonPath('results.0.item_names.0',$item->item_name)->assertJsonPath('results.0.uninvoiced_amount','238.00');
    }
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$po->supplier_id,'q'=>'not-a-real-item']))->assertOk()->assertJsonCount(0,'results');
    $url=supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$po->id,'supplier_id'=>$po->supplier_id]);
    $this->getJson($url)->assertOk()->assertJsonPath('po.accepted_received_value','238.00')->assertJsonPath('po.previously_invoiced_value','0.00')->assertJsonPath('po.remaining_uninvoiced_value','238.00')->assertJsonPath('po.grn_references.0',GoodsReceipt::find($f['grn'])->grn_no)->assertJsonPath('data.0.already_invoiced_quantity','0.000');
    $input=$f['invoice'];$input['items'][0]['quantity']='200.000';$id=supplierInvoiceSave($this,$input);
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.already_invoiced_quantity','200.000')->assertJsonPath('data.0.available_quantity','500.000')->assertJsonPath('po.previously_invoiced_value','68.00')->assertJsonPath('po.allocated_received_value','68.00')->assertJsonPath('po.remaining_uninvoiced_value','170.00');
    $this->getJson($url.'&invoice_id='.$id)->assertOk()->assertJsonPath('data.0.available_quantity','700.000')->assertJsonPath('po.remaining_uninvoiced_value','238.00');
    supplierInvoiceAct($this,$id,'cancel')->assertOk();
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.already_invoiced_quantity','0.000')->assertJsonPath('po.remaining_uninvoiced_value','238.00');
});

test('PO summary keeps multiple posted GRNs and batches separate with supplier and page filtering',function(){
    $f=supplierInvoiceFixture($this);$po=$f['order']->refresh();
    DB::table('purchase_order_items')->where('id',$po->items[0]->id)->update(['quantity'=>1400,'line_total'=>'476.0000']);
    $po->update(['status'=>'partially_received']);
    $input=$f['receipt'];$input['items']=[[...$input['items'][0],'received_quantity'=>700,'accepted_quantity'=>700,'rejected_quantity'=>0,'actual_unit_cost'=>'0.3400','batch_no'=>'SECOND-BATCH','expiry_date'=>'2028-10-26']];
    $second=invoiceGrnSave($this,$input);invoiceGrnAct($this,$second,'verify')->assertOk();invoiceGrnAct($this,$second,'post')->assertOk();
    $this->getJson(supplierInvoiceUrl('eligible-items',['purchaseOrder'=>$po->id,'supplier_id'=>$po->supplier_id]))->assertOk()->assertJsonCount(2,'data')->assertJsonCount(2,'po.grn_references')->assertJsonPath('po.accepted_received_value','476.00')->assertJsonPath('po.remaining_uninvoiced_value','476.00')->assertJsonPath('data.1.batch_no','SECOND-BATCH');
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$po->supplier_id,'page'=>2]))->assertOk()->assertJsonCount(0,'results')->assertJsonPath('pagination.more',false);
    $other=Supplier::create(['name'=>'Other Supplier','phone'=>'+252610998877','payment_terms_days'=>0,'currency_code'=>'USD','is_active'=>true]);
    $this->getJson(supplierInvoiceUrl('purchase-orders',['supplier_id'=>$other->id,'q'=>$po->po_no]))->assertOk()->assertJsonCount(0,'results');
});

test('repairing a nondefault existing payable mapping allows invoice posting without duplicate mappings',function(){
 $f=supplierInvoiceFixture($this);$id=supplierInvoiceSave($this,$f['invoice']);supplierInvoiceAct($this,$id,'verify')->assertOk();
 $mapping=AccountingSetting::mapping('procurement','payable_account')->where('service_area','general')->firstOrFail();$mapping->update(['is_default'=>false]);$before=JournalEntry::count();
 supplierInvoiceAct($this,$id,'post')->assertUnprocessable();expect(JournalEntry::count())->toBe($before);
 $mapping->update(['is_default'=>true]);supplierInvoiceAct($this,$id,'post')->assertOk();
 expect(AccountingSetting::mapping('procurement','payable_account')->where('service_area','general')->count())->toBe(1);
 expect(\App\Models\SupplierInvoice::find($id)->payable_account_id)->toBe($mapping->account_id);
 expect(JournalEntry::count())->toBe($before+1);
});
