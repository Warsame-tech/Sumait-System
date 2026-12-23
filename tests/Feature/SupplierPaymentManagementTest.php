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

function paymentQaGrnRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function paymentQaGrnQuoteFixture($test): array
{
    $f = paymentQaGrnRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function paymentQaGrnQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function paymentQaGrnQuotePost($test, $payload)
{
    return $test->postJson(paymentQaGrnQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function paymentQaGrnQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function paymentQaGrnAwardFixture($test): array
{
    $f = paymentQaGrnQuoteFixture($test);
    $id = paymentQaGrnQuotePost($test, $f['quote']);
    paymentQaGrnQuoteAct($test, $id, 'submit')->assertOk();
    paymentQaGrnQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    paymentQaGrnQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function paymentQaGrnPoUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function paymentQaGrnPoSave($test, $data)
{
    return $test->postJson(paymentQaGrnPoUrl('store'), $data)->assertCreated()->json('data.id');
}
function paymentQaGrnPoDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(paymentQaGrnPoUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

function paymentQaGrnFixture($test)
{
    $f = paymentQaGrnAwardFixture($test);
    $poId = paymentQaGrnPoSave($test, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 30]]]);
    paymentQaGrnPoDecision($test, $poId, 'submit')->assertOk();
    paymentQaGrnPoDecision($test, $poId, 'approve')->assertOk();
    $po = PurchaseOrder::with('items')->findOrFail($poId);

    return [...$f, 'order' => $po, 'receipt' => ['purchase_order_id' => $poId, 'store_id' => Store::where('store_type', 'central')->value('id'), 'receipt_date' => '2026-10-25', 'delivery_reference' => 'DELIVERY-QA-1', 'items' => [['purchase_order_item_id' => $po->items[0]->id, 'received_quantity' => 12, 'accepted_quantity' => 10, 'rejected_quantity' => 2, 'actual_unit_cost' => '2.1567', 'rejection_reason' => 'Damaged packaging']]]];
}
function paymentQaGrnUrl($action = 'index', $params = [])
{
    return route('procurement.goods-receipts.'.$action, $params);
}
function paymentQaGrnSave($test, $data)
{
    return $test->postJson(paymentQaGrnUrl('store'), $data)->assertCreated()->json('data.id');
}
function paymentQaGrnAct($test, $id, $action, $extra = [])
{
    return $test->postJson(paymentQaGrnUrl('action', ['goodsReceipt' => $id, 'action' => $action]), ['reason' => 'QA review', ...$extra]);
}

function paymentQaInvoiceFixture($test,int $quantity=700,string $cost='0.3400'): array
{
    $f=paymentQaGrnFixture($test);$order=$f['order'];$line=$order->items[0];
    DB::table('purchase_order_items')->where('id',$line->id)->update(['quantity'=>$quantity,'unit_purchase_price'=>$cost,'discount'=>0,'tax'=>0,'line_total'=>(string)\Brick\Math\BigDecimal::of($cost)->multipliedBy($quantity)->toScale(4)]);
    $receipt=[...$f['receipt'],'items'=>[[...$f['receipt']['items'][0],'received_quantity'=>$quantity,'accepted_quantity'=>$quantity,'rejected_quantity'=>0,'actual_unit_cost'=>$cost,'batch_no'=>'INVOICE-QA','expiry_date'=>'2028-10-26']]];
    $grn=paymentQaGrnSave($test,$receipt);paymentQaGrnAct($test,$grn,'verify')->assertOk();paymentQaGrnAct($test,$grn,'post')->assertOk();
    $source=GoodsReceipt::find($grn)->items[0];
    return [...$f,'grn'=>$grn,'receipt_item'=>$source,'invoice'=>['supplier_id'=>$order->supplier_id,'purchase_order_id'=>$order->id,'supplier_invoice_no'=>'SUP-QA-001','invoice_date'=>'2026-10-25','received_date'=>'2026-10-25','due_date'=>'2026-11-24','payment_terms_days'=>30,'remarks'=>'Synthetic invoice only','items'=>[['goods_receipt_item_id'=>$source->id,'quantity'=>$quantity,'unit_invoice_cost'=>$cost,'discount'=>'0.00','tax'=>'0.00']]]];
}
function paymentQaInvoiceUrl($action='index',$params=[]){return route('procurement.supplier-invoices.'.$action,$params);}
function paymentQaInvoiceSave($test,$data){return $test->postJson(paymentQaInvoiceUrl('store'),$data)->assertCreated()->json('data.id');}
function paymentQaInvoiceAct($test,$id,$action,$extra=[]){return $test->postJson(paymentQaInvoiceUrl('action',['supplierInvoice'=>$id,'action'=>$action]),['date'=>'2026-10-25','reason'=>'Authorized matching resolution',...$extra]);}

beforeEach(function(){
 (require database_path('migrations/2026_11_03_120000_create_supplier_payments.php'))->up();$this->seed(\Database\Seeders\SupplierPaymentMenuSeeder::class);
 Permission::create(['group_id'=>$this->group->id,'submenu_id'=>Submenu::where('route_name','procurement.supplier-payments.index')->value('id'),'can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_verify'=>true,'can_post'=>true,'can_reverse'=>true]);
 $this->cash=\App\Models\Account::where('account_code','110104')->firstOrFail();
 AccountingSetting::create(['setting_group'=>'payments','setting_key'=>'payment_account','service_area'=>'general','account_id'=>$this->cash->id,'is_active'=>true,'is_default'=>true]);
});
function paymentFixture($t){$f=paymentQaInvoiceFixture($t);$id=paymentQaInvoiceSave($t,$f['invoice']);paymentQaInvoiceAct($t,$id,'verify')->assertOk();paymentQaInvoiceAct($t,$id,'post')->assertOk();return [...$f,'invoice_id'=>$id,'payment'=>['supplier_id'=>$f['order']->supplier_id,'payment_date'=>'2026-10-25','payment_method'=>'bank_transfer','payment_account_id'=>$t->cash->id,'payment_reference'=>'BANK-QA-100','remarks'=>'QA supplier payment','allocations'=>[['supplier_invoice_id'=>$id,'amount'=>'238.00']]]];}
function paymentUrl($action='index',$params=[]){return route('procurement.supplier-payments.'.$action,$params);}
function paymentSave($t,$data){return $t->postJson(paymentUrl('store'),$data)->assertCreated()->json('data.id');}
function paymentAct($t,$id,$action,$extra=[]){return $t->postJson(paymentUrl($action,['supplierPayment'=>$id]),['date'=>'2026-10-25','reason'=>'QA authorized action',...$extra]);}
test('full supplier payment creates one balanced payable cash journal with no inventory changes',function(){
 $f=paymentFixture($this);$movements=DB::table('inventory_movements')->get()->toArray();$before=JournalEntry::count();
 $id=paymentSave($this,$f['payment']);expect(JournalEntry::count())->toBe($before);paymentAct($this,$id,'post')->assertUnprocessable();paymentAct($this,$id,'verify')->assertOk();expect(JournalEntry::count())->toBe($before);paymentAct($this,$id,'post')->assertOk();paymentAct($this,$id,'post')->assertOk();
 $p=\App\Models\SupplierPayment::find($id);$i=\App\Models\SupplierInvoice::find($f['invoice_id']);expect($p->payment_no)->toBe('SP-2026000001')->and($i->amount_paid)->toBe('238.00')->and($i->remaining_balance)->toBe('0.00')->and($i->payment_status)->toBe('paid')->and(JournalEntry::count())->toBe($before+1);
 $j=$p->journal;expect($j->status)->toBe('posted')->and($j->total_debit)->toBe('238.00')->and($j->total_credit)->toBe('238.00')->and($j->source_type)->toBe('supplier_payment');expect($j->lines->firstWhere('account_id',$i->payable_account_id)->debit)->toBe('238.00')->and($j->lines->firstWhere('account_id',$this->cash->id)->credit)->toBe('238.00');expect(DB::table('inventory_movements')->get()->toArray())->toEqual($movements);
 $financial=app(\App\Services\AdministrationDashboardService::class)->financials(2026,10);
 expect($financial['health']['Outstanding Supplier Invoices'])->toBe(0);
});
test('partial payments reserve drafts prevent overpayment and reduce balances only on posting',function(){
 $f=paymentFixture($this);$input=$f['payment'];$input['allocations'][0]['amount']='100.00';$id=paymentSave($this,$input);
 $i=\App\Models\SupplierInvoice::find($f['invoice_id']);expect($i->amount_paid)->toBe('0.00')->and($i->remaining_balance)->toBe('238.00');
 $this->postJson(paymentUrl('store'),$f['payment'])->assertUnprocessable();$this->getJson(paymentUrl('invoices',['supplier_id'=>$i->supplier_id]))->assertOk()->assertJsonPath('data.0.available','138.00');
 paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();expect($i->fresh()->remaining_balance)->toBe('138.00')->and($i->fresh()->payment_status)->toBe('partially_paid');
 expect(app(\App\Services\AdministrationDashboardService::class)->financials(2026,10)['health']['Outstanding Supplier Invoices'])->toBe(13800);
 $input['allocations'][0]['amount']='138.00';$second=paymentSave($this,$input);paymentAct($this,$second,'verify')->assertOk();paymentAct($this,$second,'post')->assertOk();expect($i->fresh()->remaining_balance)->toBe('0.00');
 $this->getJson(paymentUrl('invoices',['supplier_id'=>$i->supplier_id]))->assertOk()->assertJsonCount(0,'data');
});
test('controlled payment reversal restores balances and does not delete journals',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();$count=JournalEntry::count();paymentAct($this,$id,'reverse',['reason'=>''])->assertUnprocessable();paymentAct($this,$id,'reverse')->assertOk();paymentAct($this,$id,'reverse')->assertOk();expect(JournalEntry::count())->toBe($count+1);$p=\App\Models\SupplierPayment::find($id);expect($p->reversalJournal->reversal_of_id)->toBe($p->journal_entry_id);expect(\App\Models\SupplierInvoice::find($f['invoice_id'])->remaining_balance)->toBe('238.00');
});
test('draft edits cancellations and duplicate allocation validation preserve history',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);$data=$f['payment'];$data['allocations'][0]['amount']='50.00';$this->putJson(paymentUrl('update',$id),$data)->assertOk()->assertJsonPath('data.total','50.00');
 $this->getJson(paymentUrl('invoices',['supplier_id'=>$f['order']->supplier_id,'payment_id'=>$id]))->assertOk()->assertJsonPath('data.0.available','238.00');
 $duplicate=$data;$duplicate['allocations'][]=$data['allocations'][0];$this->postJson(paymentUrl('store'),$duplicate)->assertUnprocessable();paymentAct($this,$id,'verify')->assertOk();$this->putJson(paymentUrl('update',$id),$data)->assertUnprocessable();paymentAct($this,$id,'cancel',['reason'=>''])->assertUnprocessable();paymentAct($this,$id,'cancel')->assertOk();expect(app(\App\Services\Procurement\SupplierPaymentWorkflowService::class)->amounts(\App\Models\SupplierInvoice::find($f['invoice_id']))['available'])->toBe('238.00');
});
test('missing mappings closed periods and inactive cash accounts block posting',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);paymentAct($this,$id,'verify')->assertOk();$count=JournalEntry::count();$this->period->update(['status'=>'closed']);paymentAct($this,$id,'post')->assertUnprocessable();expect(JournalEntry::count())->toBe($count);$this->period->update(['status'=>'open']);AccountingSetting::where('setting_group','payments')->update(['is_active'=>false]);paymentAct($this,$id,'post')->assertUnprocessable();$this->cash->update(['is_active'=>false]);$this->postJson(paymentUrl('store'),$f['payment'])->assertUnprocessable();
});
test('payments block invoice reversal while draft reserved or posted and allow after cancellation',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);paymentQaInvoiceAct($this,$f['invoice_id'],'reverse')->assertUnprocessable();paymentAct($this,$id,'cancel')->assertOk();paymentQaInvoiceAct($this,$f['invoice_id'],'reverse')->assertOk();$this->postJson(paymentUrl('store'),$f['payment'])->assertUnprocessable();
});
test('permissions are enforced server side and directory voucher uses dynamic branding',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);$this->get(paymentUrl())->assertOk()->assertSee('SUPPLIER PAYMENT VOUCHER')->assertSee('data-hospital-logo',false)->assertSee('Authorized By',false);
 $this->getJson(paymentUrl('index',['draw'=>1,'start'=>0,'length'=>10,'search'=>['value'=>'SP-2026']]))->assertOk()->assertJsonPath('recordsFiltered',1);$this->getJson(paymentUrl('show',$id))->assertOk()->assertJsonCount(1,'audit');
 Permission::where('submenu_id',Submenu::where('route_name','procurement.supplier-payments.index')->value('id'))->update(['can_verify'=>false,'can_post'=>false,'can_reverse'=>false]);paymentAct($this,$id,'verify')->assertForbidden();paymentAct($this,$id,'post')->assertForbidden();paymentAct($this,$id,'reverse')->assertForbidden();
 Permission::where('submenu_id',Submenu::where('route_name','procurement.supplier-payments.index')->value('id'))->update(['can_view'=>false]);$this->getJson(paymentUrl())->assertForbidden();$this->getJson(paymentUrl('invoices',['supplier_id'=>$f['order']->supplier_id]))->assertForbidden();
});

test('one payment allocates to multiple posted invoices and reconciles each balance',function(){
 $f=paymentFixture($this);$original=\App\Models\SupplierInvoice::find($f['invoice_id']);
 // A second independently posted payable from the same supplier, using the actual invoice workflow.
 $source=$f['invoice'];$first=$source;$first['supplier_invoice_no']='PART-A';$first['items'][0]['quantity']='200.000';
 // Release the original matched invoice by its controlled reversal before dividing the receipt.
 paymentQaInvoiceAct($this,$f['invoice_id'],'reverse')->assertOk();
 $a=paymentQaInvoiceSave($this,$first);paymentQaInvoiceAct($this,$a,'verify')->assertOk();paymentQaInvoiceAct($this,$a,'post')->assertOk();
 $second=$source;$second['supplier_invoice_no']='PART-B';$second['items'][0]['quantity']='500.000';$b=paymentQaInvoiceSave($this,$second);paymentQaInvoiceAct($this,$b,'verify')->assertOk();paymentQaInvoiceAct($this,$b,'post')->assertOk();
 $payment=$f['payment'];$payment['allocations']=[['supplier_invoice_id'=>$a,'amount'=>'68.00'],['supplier_invoice_id'=>$b,'amount'=>'170.00']];$id=paymentSave($this,$payment);paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();
 expect(\App\Models\SupplierPayment::find($id)->allocations)->toHaveCount(2);expect(\App\Models\SupplierInvoice::find($a)->remaining_balance)->toBe('0.00')->and(\App\Models\SupplierInvoice::find($b)->remaining_balance)->toBe('0.00');
 expect(app(\App\Services\Procurement\SupplierInvoiceWorkflowService::class)->outstanding($original->supplier_id))->toBe('0.00');
});
test('annual payment numbers reset safely and cancelled numbers remain permanent',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);paymentAct($this,$id,'cancel')->assertOk();$second=paymentSave($this,$f['payment']);expect(\App\Models\SupplierPayment::find($second)->payment_no)->toBe('SP-2026000002');paymentAct($this,$second,'cancel')->assertOk();$this->travelTo(CarbonImmutable::parse('2027-01-04 12:00:00'));$input=$f['payment'];$input['payment_date']='2027-01-04';$next=paymentSave($this,$input);expect(\App\Models\SupplierPayment::find($next)->payment_no)->toBe('SP-2027000001');
});
test('closed original period prevents reversal and missing payable mapping blocks verification',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);AccountingSetting::where('setting_group','procurement')->where('setting_key','payable_account')->update(['is_active'=>false]);paymentAct($this,$id,'verify')->assertUnprocessable();AccountingSetting::where('setting_group','procurement')->where('setting_key','payable_account')->update(['is_active'=>true]);paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();$this->period->update(['status'=>'closed']);$count=JournalEntry::count();paymentAct($this,$id,'reverse')->assertUnprocessable();expect(JournalEntry::count())->toBe($count);expect(\App\Models\SupplierInvoice::find($f['invoice_id'])->remaining_balance)->toBe('0.00');
});
test('unrelated supplier nonposted invoices negative and excessive amounts are rejected',function(){
 $f=paymentFixture($this);$input=$f['payment'];foreach(['-1.00','0.00','238.01'] as $amount){$input['allocations'][0]['amount']=$amount;$this->postJson(paymentUrl('store'),$input)->assertUnprocessable();}
 $other=Supplier::create(['name'=>'Unrelated payment supplier','phone'=>'1122334455','currency_code'=>'USD','payment_terms_days'=>0,'is_active'=>true]);$input=$f['payment'];$input['supplier_id']=$other->id;$this->postJson(paymentUrl('store'),$input)->assertUnprocessable();
 $this->getJson(paymentUrl('invoices',['supplier_id'=>$other->id]))->assertOk()->assertJsonCount(0,'data');
 $this->group->update(['is_active'=>false]);$this->user->unsetRelation('group');$this->postJson(paymentUrl('store'),$f['payment'])->assertForbidden();
});

test('posted payment headers and allocations remain immutable and the submenu seed is idempotent',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();$p=\App\Models\SupplierPayment::find($id);
 expect(fn()=>$p->update(['total'=>'1.00']))->toThrow(\DomainException::class);
 expect(fn()=>$p->allocations()->first()->update(['amount'=>'1.00']))->toThrow(\DomainException::class);
 expect(fn()=>$p->delete())->toThrow(\DomainException::class);
 $submenu=Submenu::where('route_name','procurement.supplier-payments.index')->first();$sort=$submenu->sort_order;$permissionCount=Permission::count();$this->seed(\Database\Seeders\SupplierPaymentMenuSeeder::class);expect($submenu->fresh()->sort_order)->toBe($sort)->and(Submenu::where('route_name','procurement.supplier-payments.index')->count())->toBe(1)->and(Permission::count())->toBe($permissionCount);
 $this->getJson(paymentQaInvoiceUrl('index',['draw'=>1,'start'=>0,'length'=>10]))->assertOk()->assertJsonPath('outstanding_total','0.00');
});

test('bulk payment balances match posted and reserved allocations with edit exclusion',function(){
 $f=paymentFixture($this);$invoice=\App\Models\SupplierInvoice::find($f['invoice_id']);$input=$f['payment'];$input['allocations'][0]['amount']='100.00';$posted=paymentSave($this,$input);paymentAct($this,$posted,'verify')->assertOk();paymentAct($this,$posted,'post')->assertOk();$input['allocations'][0]['amount']='50.00';$draft=paymentSave($this,$input);
 $service=app(\App\Services\Procurement\SupplierPaymentWorkflowService::class);$batch=$service->amountsForInvoices(collect([$invoice]));
 expect($batch[$invoice->id])->toBe(['paid'=>'100.00','outstanding'=>'138.00','available'=>'88.00']);
 expect($service->amountsForInvoices(collect([$invoice]),$draft)[$invoice->id])->toBe(['paid'=>'100.00','outstanding'=>'138.00','available'=>'138.00']);
 $this->getJson(paymentUrl('invoices',['supplier_id'=>$invoice->supplier_id]))->assertOk()->assertJsonPath('data.0.paid','100.00')->assertJsonPath('data.0.available','88.00');
 paymentAct($this,$draft,'cancel')->assertOk();paymentAct($this,$posted,'reverse')->assertOk();expect($service->amountsForInvoices(collect([$invoice]))[$invoice->id])->toBe(['paid'=>'0.00','outstanding'=>'238.00','available'=>'238.00']);
});
test('payment directory filters search sorting and pagination preserve accurate counts',function(){
 $f=paymentFixture($this);$id=paymentSave($this,$f['payment']);
 foreach(['bank','Bank Transfer','USD','draft'] as $term)$this->getJson(paymentUrl('index',['draw'=>3,'start'=>0,'length'=>10,'search'=>['value'=>$term]]))->assertOk()->assertJsonPath('draw',3)->assertJsonPath('recordsFiltered',1)->assertJsonCount(1,'data');
 $this->getJson(paymentUrl('index',['draw'=>1,'start'=>10,'length'=>10]))->assertOk()->assertJsonPath('recordsTotal',1)->assertJsonCount(0,'data');
 $this->getJson(paymentUrl('index',['status'=>'posted']))->assertOk()->assertJsonPath('recordsFiltered',0);
 $this->getJson(paymentUrl('index',['date_from'=>'2026-10-26']))->assertOk()->assertJsonCount(0,'data');
 $this->getJson(paymentUrl('index',['date_from'=>'2026-10-26','date_to'=>'2026-10-25']))->assertUnprocessable();
 $this->getJson(paymentUrl('index',['order'=>[['column'=>5,'dir'=>'asc']]]))->assertOk()->assertJsonPath('data.0.id',$id);
});

test('supplier payment uses configured ledger options without cash or cheque selection',function(){
 $f=paymentFixture($this);$input=$f['payment'];unset($input['payment_method']);$id=paymentSave($this,$input);
 $p=\App\Models\SupplierPayment::find($id);expect($p->payment_method)->toBe('account_payment')->and($p->payment_account_id)->toBe($this->cash->id);
 paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();
 expect($p->fresh()->journal->lines->firstWhere('account_id',$this->cash->id)->credit)->toBe('238.00');
 $this->get(paymentUrl())->assertOk()->assertSee('Payment Option')->assertDontSee('id="paymentMethod"',false);
 AccountingSetting::where('setting_group','payments')->where('setting_key','payment_account')->update(['is_active'=>false]);
 $this->postJson(paymentUrl('store'),$input)->assertUnprocessable();
});

test('payment requires the invoices own balanced posted payable journal at creation and posting',function(){
 $f=paymentFixture($this);$invoice=\App\Models\SupplierInvoice::find($f['invoice_id']);$journalId=$invoice->journal_entry_id;
 DB::table('supplier_invoices')->where('id',$invoice->id)->update(['journal_entry_id'=>null]);$this->postJson(paymentUrl('store'),$f['payment'])->assertUnprocessable();
 DB::table('supplier_invoices')->where('id',$invoice->id)->update(['journal_entry_id'=>$journalId]);$id=paymentSave($this,$f['payment']);paymentAct($this,$id,'verify')->assertOk();
 $line=JournalEntry::find($journalId)->lines()->where('account_id',$invoice->payable_account_id)->firstOrFail();$credit=$line->credit;
 DB::table('journal_entry_lines')->where('id',$line->id)->update(['credit'=>'237.00']);$count=JournalEntry::count();paymentAct($this,$id,'post')->assertUnprocessable();expect(JournalEntry::count())->toBe($count)->and(\App\Models\SupplierPayment::find($id)->status)->toBe('verified');
 DB::table('journal_entry_lines')->where('id',$line->id)->update(['credit'=>$credit]);paymentAct($this,$id,'post')->assertOk();expect(\App\Models\SupplierInvoice::find($invoice->id)->remaining_balance)->toBe('0.00');
});
test('payment clears original invoice payable even after the default mapping changes',function(){
 $f=paymentFixture($this);$invoice=\App\Models\SupplierInvoice::find($f['invoice_id']);$original=$invoice->payable_account_id;
 $new=\App\Models\Account::create(['account_code'=>'210199','account_name'=>'New Supplier Payables','account_type_id'=>\App\Models\Account::find($original)->account_type_id,'normal_balance'=>'credit','is_contra'=>false,'is_postable'=>true,'is_control_account'=>true,'allow_manual_posting'=>false,'is_active'=>true]);
 AccountingSetting::mapping('procurement','payable_account')->where('service_area','general')->update(['account_id'=>$new->id]);
 $id=paymentSave($this,$f['payment']);paymentAct($this,$id,'verify')->assertOk();paymentAct($this,$id,'post')->assertOk();$journal=\App\Models\SupplierPayment::find($id)->journal;
 expect($journal->lines->firstWhere('account_id',$original)->debit)->toBe('238.00')->and($journal->lines->firstWhere('account_id',$new->id))->toBeNull();
});
