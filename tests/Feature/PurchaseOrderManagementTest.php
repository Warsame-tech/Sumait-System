<?php

use App\Models\AccountingAuditLog;
use App\Models\Currency;
use App\Models\Department;
use App\Models\Group;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Permission;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Submenu;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Seeders\ProcurementMasterSeeder;
use Database\Seeders\PurchaseOrderMenuSeeder;
use Database\Seeders\QuotationMenuSeeder;
use Database\Seeders\RfqMenuSeeder;
use Illuminate\Database\QueryException;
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
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Laboratory', 'code' => 'LAB', 'department_type' => 'diagnostic', 'is_active' => true]);
    $this->category = ItemCategory::where('code', 'LAB')->firstOrFail();
    $this->itemPayload = ['name' => 'Synthetic Test Supply', 'item_category_id' => $this->category->id, 'item_type' => 'laboratory', 'unit' => 'piece', 'purchase_cost' => '2.3456', 'selling_price' => '4.1234', 'track_batch' => false, 'track_expiry' => false, 'is_stock_item' => true, 'is_active' => true];
    $this->item = Item::create([...$this->itemPayload, 'item_code' => 'TEST-001']);
    $this->item2 = Item::create([...$this->itemPayload, 'item_code' => 'TEST-002', 'name' => 'Second Test Supply']);
    $this->payload = ['request_date' => '2026-10-25', 'department_id' => $this->department->id, 'priority' => 'normal', 'required_date' => '2026-10-30', 'remarks' => 'Test request',
        'items' => [['item_id' => $this->item->id, 'quantity' => '100', 'estimated_unit_cost' => '2.3456'], ['item_id' => $this->item2->id, 'quantity' => '30', 'estimated_unit_cost' => '1.0000']]];
});

function poRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function poQuoteFixture($test): array
{
    $f = poRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function poQuoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function poQuotePost($test, $payload)
{
    return $test->postJson(poQuoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function poQuoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

function awardedPoFixture($test): array
{
    $f = poQuoteFixture($test);
    $id = poQuotePost($test, $f['quote']);
    poQuoteAct($test, $id, 'submit')->assertOk();
    poQuoteAct($test, $id, 'evaluate')->assertOk();
    $test->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    poQuoteAct($test, $id, 'award')->assertOk();
    $quote = SupplierQuotation::with('items')->findOrFail($id);

    return [...$f, 'awarded' => $quote, 'po' => ['supplier_quotation_id' => $id, 'po_date' => '2026-10-25', 'expected_delivery_date' => '2026-10-30', 'delivery_address' => 'Dr. Sumait Hospital, Receiving Store', 'remarks' => 'Deliver in sealed packaging', 'items' => [['supplier_quotation_item_id' => $quote->items[0]->id, 'quantity' => '10.000']]]];
}
function poUrl($action = 'index', $parameters = [])
{
    return route('procurement.purchase-orders.'.$action, $parameters);
}
function poSave($test, $data)
{
    return $test->postJson(poUrl('store'), $data)->assertCreated()->json('data.id');
}
function poDecision($test, $id, $action, $reason = 'Reviewed order')
{
    return $test->postJson(poUrl('action', ['purchaseOrder' => $id, 'action' => $action]), ['reason' => $reason]);
}

test('PO awarded source loads PR supplier approved quantities terms and remaining allocation', function () {
    $f = awardedPoFixture($this);
    $this->get(poUrl())->assertOk()->assertSee('Purchase Order Directory')->assertSee('images/sumait-logo.png')->assertSee('PURCHASE ORDER');
    $this->getJson(poUrl('quotations').'?q=Laboratory')->assertOk();
    $this->getJson(poUrl('quotations').'?q='.$f['awarded']->quotation_no)->assertOk()->assertJsonCount(1, 'results');
    $this->getJson(poUrl('quotation-details', $f['awarded']->id))->assertOk()
        ->assertJsonPath('data.rfq.purchase_request.request_no', 'PR-202600001')
        ->assertJsonPath('data.rfq.purchase_request.department.name', 'Laboratory')
        ->assertJsonPath('data.items.0.rfq_item.purchase_request_item.approved_quantity', '50.000')
        ->assertJsonPath('data.items.0.allocation.available_quantity', '30.000')
        ->assertJsonPath('data.payment_terms_days', 30)->assertJsonPath('data.items.0.unit_purchase_price', '2.1234');
    $id = poSave($this, $f['po']);
    $this->getJson(poUrl('quotation-details', $f['awarded']->id))->assertJsonPath('data.items.0.allocation.available_quantity', '20.000');
    $this->getJson(poUrl('quotation-details', $f['awarded']->id).'?purchase_order_id='.$id)->assertJsonPath('data.items.0.allocation.available_quantity', '30.000');
});

test('PO partial ordering preserves prices allocates discount and tax and prevents excess orders', function () {
    $f = awardedPoFixture($this);
    $sourceBefore = $f['awarded']->fresh('items')->toArray();
    $a = poSave($this, [...$f['po'], 'total' => 1, 'unit_purchase_price' => 0]);
    $first = PurchaseOrder::with('items')->findOrFail($a);
    expect($first->po_no)->toBe('PO-2026000001')->and($first->items[0]->unit_purchase_price)->toBe('2.1234')->and($first->discount)->toBe('0.3333')->and($first->tax)->toBe('0.6667')->and($first->total)->toBe('21.5674');
    $b = poSave($this, [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 20]]]);
    $second = PurchaseOrder::findOrFail($b);
    expect($second->po_no)->toBe('PO-2026000002')->and($second->discount)->toBe('0.6667')->and($second->tax)->toBe('1.3333');
    expect(BigDecimal::of($first->total)->plus($second->total)->__toString())->toBe('64.7020');
    $this->postJson(poUrl('store'), $f['po'])->assertUnprocessable();
    $this->getJson(poUrl('quotations'))->assertJsonCount(0, 'results');
    expect($f['awarded']->fresh('items')->toArray())->toBe($sourceBefore);
    expect(DB::table('journal_entries')->count())->toBe(0)->and($this->item->fresh()->purchase_cost)->toBe('2.3456');
    poQuoteAct($this, $f['awarded']->id, 'reverse')->assertUnprocessable();
});

test('PO edit submission approval duplicate decisions and cancellation are transaction safe', function () {
    $f = awardedPoFixture($this);
    $id = poSave($this, $f['po']);
    $this->putJson(poUrl('update', $id), [...$f['po'], 'items' => [[...$f['po']['items'][0], 'quantity' => 15]]])->assertOk();
    poDecision($this, $id, 'approve')->assertUnprocessable();
    poDecision($this, $id, 'submit')->assertOk()->assertJsonPath('status', 'submitted');
    poDecision($this, $id, 'submit')->assertUnprocessable();
    $this->putJson(poUrl('update', $id), $f['po'])->assertUnprocessable();
    poDecision($this, $id, 'approve')->assertOk()->assertJsonPath('status', 'approved');
    poDecision($this, $id, 'approve')->assertUnprocessable();
    $po = PurchaseOrder::with('items')->findOrFail($id);
    expect($po->approved_by)->toBe($this->user->id)->and($po->approved_by_name)->toBe($this->user->name)->and($po->approved_at)->not->toBeNull();
    expect(fn () => $po->update(['total' => 0]))->toThrow(DomainException::class);
    expect(fn () => $po->items[0]->update(['quantity' => 1]))->toThrow(DomainException::class);
    expect(fn () => $po->delete())->toThrow(DomainException::class);
    poDecision($this, $id, 'cancel', '')->assertUnprocessable();
    poDecision($this, $id, 'cancel', 'Supplier cannot deliver')->assertOk()->assertJsonPath('status', 'cancelled');
    poDecision($this, $id, 'cancel')->assertUnprocessable();
    $this->getJson(poUrl('quotation-details', $f['awarded']->id))->assertJsonPath('data.items.0.allocation.available_quantity', '30.000');
    expect(AccountingAuditLog::where('action', 'purchase_order_approve')->count())->toBe(1)->and(PurchaseOrderItem::count())->toBe(1);
});

test('PO validates award supplier quantities dates and numbering year with permission checks', function () {
    $f = awardedPoFixture($this);
    foreach ([['po_date' => '2026-10-24'], ['po_date' => '2026-10-26'], ['expected_delivery_date' => '2026-10-24'], ['delivery_address' => ''], ['status' => 'approved'], ['items' => [['supplier_quotation_item_id' => 999, 'quantity' => 1]]], ['items' => [[...$f['po']['items'][0], 'quantity' => '30.001']]], ['items' => [[...$f['po']['items'][0], 'quantity' => '1.0001']]], ['items' => [[...$f['po']['items'][0], 'quantity' => 0]]]] as $bad) {
        $this->postJson(poUrl('store'), [...$f['po'], ...$bad])->assertUnprocessable();
    }
    $id = poSave($this, $f['po']);
    $this->putJson(poUrl('update', $id), [...$f['po'], 'po_date' => '2027-01-01', 'expected_delivery_date' => '2027-01-02'])->assertUnprocessable();
    Permission::whereHas('submenu', fn ($s) => $s->where('route_name', 'procurement.purchase-orders.index'))->update(['can_approve' => false]);
    poDecision($this, $id, 'submit')->assertOk();
    poDecision($this, $id, 'approve')->assertForbidden();
    Permission::whereHas('submenu', fn ($s) => $s->where('route_name', 'procurement.purchase-orders.index'))->update(['can_view' => false, 'can_create' => false, 'can_edit' => false]);
    $this->getJson(poUrl())->assertForbidden();
    $this->getJson(poUrl('show', $id))->assertForbidden();
    $this->postJson(poUrl('store'), $f['po'])->assertForbidden();
});

test('PO supplier and source snapshots survive master changes and directory filters remain accurate', function () {
    $f = awardedPoFixture($this);
    $id = poSave($this, $f['po']);
    $f['supplier']->update(['name' => 'Changed supplier address book', 'address' => 'New address']);
    $this->getJson(poUrl('show', $id))->assertOk()->assertJsonPath('data.supplier_name', 'Synthetic RFQ Supplier')->assertJsonPath('data.pr_no', 'PR-202600001');
    $this->getJson(poUrl().'?status=draft&length=10&draw=3&search[value]=PR-202600001')->assertOk()->assertJsonPath('draw', 3)->assertJsonPath('recordsFiltered', 1)->assertJsonPath('summary.draft', 1);
    poDecision($this, $id, 'submit')->assertOk();
    poDecision($this, $id, 'approve')->assertOk();
    $this->getJson(poUrl().'?status=submitted')->assertJsonCount(0, 'data');
    $this->getJson(poUrl().'?status=approved')->assertJsonCount(1, 'data')->assertJsonPath('summary.approved', 1);
    $this->getJson(poUrl().'?order[0][column]=6&order[0][dir]=asc')->assertOk();
    $this->getJson(poUrl().'?length=-1')->assertUnprocessable();
});

test('PO annual numbers restart preserve cancelled numbers and enforce unique constraint', function () {
    $f = awardedPoFixture($this);
    $id = poSave($this, $f['po']);
    poDecision($this, $id, 'cancel')->assertOk();
    $next = poSave($this, $f['po']);
    expect(PurchaseOrder::findOrFail($next)->po_no)->toBe('PO-2026000002');
    $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00:00'));
    DB::table('supplier_quotations')->where('id', $f['awarded']->id)->update(['valid_until' => '2027-12-31']);
    $new = poSave($this, [...$f['po'], 'po_date' => '2027-01-01', 'expected_delivery_date' => '2027-01-06']);
    expect(PurchaseOrder::findOrFail($new)->po_no)->toBe('PO-2027000001');
    expect(fn () => DB::table('purchase_orders')->where('id', $new)->update(['po_no' => 'PO-2026000002']))->toThrow(QueryException::class);
});

test('PO receipt statuses cannot be forged and partially received orders cannot cancel', function () {
    $f = awardedPoFixture($this);
    $id = poSave($this, $f['po']);
    poDecision($this, $id, 'submit')->assertOk();
    poDecision($this, $id, 'approve')->assertOk();
    $this->postJson(poUrl('action', ['purchaseOrder' => $id, 'action' => 'received']))->assertNotFound();
    // Simulate a future GRN integration at the database boundary, not a PO creation action.
    DB::table('purchase_order_items')->where('purchase_order_id', $id)->update(['received_quantity' => 1]);
    DB::table('purchase_orders')->where('id', $id)->update(['status' => 'partially_received']);
    poDecision($this, $id, 'cancel')->assertUnprocessable();
    $this->getJson(poUrl().'?status=partially_received')->assertJsonCount(1, 'data');
    expect(DB::table('journal_entries')->count())->toBe(0);
});

test('PO failed audit rolls back header items and allocation atomically', function () {
    $f = awardedPoFixture($this);
    AccountingAuditLog::creating(function ($log) {
        if ($log->action === 'purchase_order_saved') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->postJson(poUrl('store'), $f['po'])->assertStatus(500)->assertJsonMissing(['message' => 'Synthetic audit failure']);
        expect(PurchaseOrder::count())->toBe(0)->and(PurchaseOrderItem::count())->toBe(0);
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
    $id = poSave($this, $f['po']);
    expect(PurchaseOrder::findOrFail($id)->po_no)->toBe('PO-2026000001');
});

test('PO enforces approved PR ceiling and inactive expired or reversed awards', function () {
    $f = awardedPoFixture($this);
    DB::table('purchase_request_items')->where('id', $f['line']->id)->update(['approved_quantity' => 5]);
    $this->postJson(poUrl('store'), $f['po'])->assertUnprocessable();
    DB::table('purchase_request_items')->where('id', $f['line']->id)->update(['approved_quantity' => 50]);
    $f['supplier']->update(['is_active' => false]);
    $this->postJson(poUrl('store'), $f['po'])->assertUnprocessable();
    $f['supplier']->update(['is_active' => true]);
    DB::table('supplier_quotations')->where('id', $f['awarded']->id)->update(['valid_until' => '2026-10-24']);
    $this->postJson(poUrl('store'), $f['po'])->assertUnprocessable();
    DB::table('supplier_quotations')->where('id', $f['awarded']->id)->update(['valid_until' => '2026-12-31']);
    $this->postJson(poUrl('store'), [...$f['po'], 'items' => [$f['po']['items'][0], $f['po']['items'][0]]])->assertUnprocessable();
    poQuoteAct($this, $f['awarded']->id, 'reverse')->assertOk();
    $this->postJson(poUrl('store'), $f['po'])->assertUnprocessable();
    expect(PurchaseOrder::count())->toBe(0);
    $this->seed(PurchaseOrderMenuSeeder::class);
    $this->seed(PurchaseOrderMenuSeeder::class);
    expect(Submenu::where('route_name', 'procurement.purchase-orders.index')->count())->toBe(1);
});


test('PO snapshots proposed selling prices without changing active item prices or accounting',function(){
    $f=awardedPoFixture($this);
    $this->getJson(poUrl('quotation-details',$f['awarded']->id))->assertOk()->assertJsonPath('data.items.0.default_selling_price','4.1234');
    $id=poSave($this,$f['po']);$po=PurchaseOrder::with('items')->find($id);
    expect($po->items[0]->proposed_selling_price)->toBe('4.1234')->and($po->items[0]->awarded_unit_purchase_price)->toBe('2.1234');
    $this->item->update(['selling_price'=>9,'purchase_cost'=>8]);
    $this->putJson(poUrl('update',$id),$f['po'])->assertOk();
    expect(PurchaseOrder::find($id)->items[0]->proposed_selling_price)->toBe('4.1234');
    $this->putJson(poUrl('update',$id),[...$f['po'],'items'=>[[...$f['po']['items'][0],'proposed_selling_price'=>'6.5000']]])->assertOk();
    poDecision($this,$id,'submit')->assertOk();poDecision($this,$id,'approve')->assertOk();
    expect(PurchaseOrder::find($id)->items[0]->proposed_selling_price)->toBe('6.5000')->and($this->item->fresh()->selling_price)->toBe('9.0000')->and(DB::table('journal_entries')->count())->toBe(0);
    $html=$this->get(poUrl())->assertOk()->getContent();
    $doc=new DOMDocument;@$doc->loadHTML($html);$xpath=new DOMXPath($doc);
    expect($xpath->query('//*[@id="poDocument"]//*[@id="poInternalPricing"]')->length)->toBe(0);
    $this->getJson(poUrl('show',$id))->assertJsonPath('data.items.0.proposed_selling_price','6.5000');
    Permission::whereHas('submenu',fn($q)=>$q->where('route_name','procurement.purchase-orders.index'))->update(['can_create'=>false,'can_edit'=>false,'can_approve'=>false]);
    $this->getJson(poUrl('show',$id))->assertOk()->assertJsonMissingPath('data.items.0.proposed_selling_price');
    $this->getJson(poUrl('quotation-details',$f['awarded']->id))->assertOk()->assertJsonMissingPath('data.items.0.default_selling_price');
});

test('PO negotiated cost amendments require permission documented reason and explicit PO approval',function(){
    $f=awardedPoFixture($this);$source=$f['awarded']->fresh('items')->toArray();
    $amend=[...$f['po'],'items'=>[[...$f['po']['items'][0],'unit_purchase_price'=>'3.0000','proposed_selling_price'=>'5.0000']]];
    $this->postJson(poUrl('store'),$amend)->assertUnprocessable();
    $amend['items'][0]['price_amendment_reason']='Supplier confirmed revised delivery cost, reference AM-01';
    Permission::whereHas('submenu',fn($q)=>$q->where('route_name','procurement.purchase-orders.index'))->update(['can_approve'=>false]);
    $this->postJson(poUrl('store'),$amend)->assertForbidden();
    Permission::whereHas('submenu',fn($q)=>$q->where('route_name','procurement.purchase-orders.index'))->update(['can_approve'=>true]);
    $id=poSave($this,$amend);$po=PurchaseOrder::with('items')->find($id);
    expect($po->subtotal)->toBe('30.0000')->and($po->total)->toBe('30.3334')->and($po->items[0]->unit_purchase_price)->toBe('3.0000')->and($po->items[0]->awarded_unit_purchase_price)->toBe('2.1234')->and($po->items[0]->price_amendment_approved_at)->toBeNull();
    poDecision($this,$id,'submit')->assertOk();
    poDecision($this,$id,'approve','')->assertUnprocessable();
    poDecision($this,$id,'approve','Approved supplier amendment AM-01')->assertOk();
    $line=PurchaseOrder::find($id)->items[0];
    expect($line->price_amendment_approved_by)->toBe($this->user->id)->and($line->price_amendment_approved_at)->not->toBeNull()->and($f['awarded']->fresh('items')->toArray())->toBe($source)->and(DB::table('journal_entries')->count())->toBe(0);
    $this->putJson(poUrl('update',$id),$amend)->assertUnprocessable();
});

test('PO pricing rejects invalid proposed prices forged approval and discount overrides',function(){
    $f=awardedPoFixture($this);
    foreach([['proposed_selling_price'=>-1],['proposed_selling_price'=>'1.12345'],['unit_purchase_price'=>-1],['price_amendment_approved_by'=>$this->user->id],['discount'=>0],['tax'=>0]] as $bad){
        $this->postJson(poUrl('store'),[...$f['po'],'items'=>[[...$f['po']['items'][0],...$bad]]])->assertUnprocessable();
    }
});
