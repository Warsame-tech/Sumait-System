<?php

use App\Models\AccountingAuditLog;
use App\Models\Currency;
use App\Models\Department;
use App\Models\Group;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Models\SupplierQuotation;
use App\Models\SupplierQuotationItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ProcurementMasterSeeder;
use Database\Seeders\QuotationMenuSeeder;
use Database\Seeders\RfqMenuSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Laboratory', 'code' => 'LAB', 'department_type' => 'diagnostic', 'is_active' => true]);
    $this->category = ItemCategory::where('code', 'LAB')->firstOrFail();
    $this->itemPayload = ['name' => 'Synthetic Test Supply', 'item_category_id' => $this->category->id, 'item_type' => 'laboratory', 'unit' => 'piece', 'purchase_cost' => '2.3456', 'selling_price' => '4.1234', 'track_batch' => false, 'track_expiry' => false, 'is_stock_item' => true, 'is_active' => true];
    $this->item = Item::create([...$this->itemPayload, 'item_code' => 'TEST-001']);
    $this->item2 = Item::create([...$this->itemPayload, 'item_code' => 'TEST-002', 'name' => 'Second Test Supply']);
    $this->payload = ['request_date' => '2026-10-25', 'department_id' => $this->department->id, 'priority' => 'normal', 'required_date' => '2026-10-30', 'remarks' => 'Test request',
        'items' => [['item_id' => $this->item->id, 'quantity' => '100', 'estimated_unit_cost' => '2.3456'], ['item_id' => $this->item2->id, 'quantity' => '30', 'estimated_unit_cost' => '1.0000']]];
});

function quotationRfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

function quoteFixture($test): array
{
    $f = quotationRfqFixture($test);
    $rfqId = $test->postJson(route('procurement.rfqs.store'), $f['payload'])->assertCreated()->json('data.id');
    $test->postJson(route('procurement.rfqs.issue', $rfqId))->assertOk();
    $rfq = Rfq::with('items', 'invitations')->findOrFail($rfqId);

    return [...$f, 'rfq' => $rfq, 'quote' => ['rfq_id' => $rfqId, 'supplier_id' => $rfq->invitations[0]->supplier_id, 'supplier_reference' => 'SYN-REF-01', 'quotation_date' => '2026-10-25', 'received_date' => '2026-10-25', 'valid_until' => '2026-12-31', 'currency_code' => 'USD', 'payment_terms_days' => 30, 'lead_time_days' => 2, 'delivery_terms' => 'Delivered to hospital', 'items' => [['rfq_item_id' => $rfq->items[0]->id, 'offered_quantity' => 30, 'unit_purchase_price' => '2.1234', 'discount' => '1.0000', 'tax' => '2.0000', 'availability' => 'available', 'lead_time_days' => 2, 'shelf_life_commitment' => 'Synthetic shelf life 12 months', 'remarks' => 'Test only']]]];
}
function quoteRoute($action, $id = null)
{
    return route('procurement.quotations.'.$action, $id);
}
function quotePost($test, $payload)
{
    return $test->postJson(quoteRoute('store'), $payload)->assertCreated()->json('data.id');
}
function quoteAct($test, $id, $action, $reason = 'Test justification')
{
    return $test->postJson(route('procurement.quotations.action', ['quotation' => $id, 'action' => $action]), ['reason' => $reason]);
}

test('quotation page directory numbering decimal calculations draft editing submission and finalized locks', function () {
    $f = quoteFixture($this);
    $this->get(quoteRoute('index'))->assertOk()->assertSee('Supplier Quotation Directory')->assertSee('quoteCompareModal');
    $id = quotePost($this, $f['quote']);
    $q = SupplierQuotation::findOrFail($id);
    expect($q->quotation_no)->toBe('QT-2026000001')->and($q->subtotal)->toBe('63.7020')->and($q->discount)->toBe('1.0000')->and($q->tax)->toBe('2.0000')->and($q->total)->toBe('64.7020');
    $this->putJson(quoteRoute('update', $id), [...$f['quote'], 'remarks' => 'Changed'])->assertOk();
    $this->getJson(quoteRoute('show', $id))->assertJsonPath('data.items.0.unit_purchase_price', '2.1234');
    $this->getJson(quoteRoute('index').'?search[value]=SYN-REF')->assertOk()->assertJsonCount(1, 'data');
    quoteAct($this, $id, 'submit')->assertOk()->assertJsonPath('status', 'submitted');
    $this->putJson(quoteRoute('update', $id), $f['quote'])->assertUnprocessable();
    expect(fn () => $q->fresh()->update(['total' => 1]))->toThrow(DomainException::class);
    expect(fn () => $q->items()->first()->update(['unit_purchase_price' => 1]))->toThrow(DomainException::class);
    quoteAct($this, $id, 'submit')->assertUnprocessable();
});

test('invited suppliers RFQ quantities prices unavailable and duplicate quotations validate', function () {
    $f = quoteFixture($this);
    $p = $f['quote'];
    $line = $p['items'][0];
    foreach ([['offered_quantity' => 31], ['offered_quantity' => -1], ['unit_purchase_price' => -1], ['discount' => 9999], ['availability' => 'unavailable'], ['tax' => '1.12345']] as $change) {
        $this->postJson(quoteRoute('store'), [...$p, 'items' => [[...$line, ...$change]]])->assertUnprocessable();
    }
    $stranger = Supplier::create(['name' => 'Not Invited', 'phone' => '+252610123490', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $this->postJson(quoteRoute('store'), [...$p, 'supplier_id' => $stranger->id])->assertUnprocessable();
    $id = quotePost($this, $p);
    $this->postJson(quoteRoute('store'), $p)->assertUnprocessable();
    $this->getJson(quoteRoute('rfq-details', $f['rfq']->id))->assertJsonCount(2, 'data.invitations');
    expect(SupplierQuotation::count())->toBe(1);
});

test('comparison evaluation one supplier award reversal and no award release preserve prices and audits', function () {
    $f = quoteFixture($this);
    $a = quotePost($this, $f['quote']);
    $b = quotePost($this, [...$f['quote'], 'supplier_id' => $f['rfq']->invitations[1]->supplier_id, 'supplier_reference' => 'SECOND', 'items' => [[...$f['quote']['items'][0], 'unit_purchase_price' => '3.0000']]]);
    foreach ([$a, $b] as $id) {
        quoteAct($this, $id, 'submit')->assertOk();
        quoteAct($this, $id, 'evaluate')->assertOk();
    }
    $this->getJson(quoteRoute('comparison', $f['rfq']->id))->assertOk()->assertJsonPath('currency_groups.0.lowest_comparable_total', '64.7020');
    quoteAct($this, $a, 'award')->assertUnprocessable();
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    quoteAct($this, $a, 'award', 'Best price and lead time')->assertOk()->assertJsonPath('status', 'awarded');
    quoteAct($this, $b, 'award')->assertUnprocessable();
    quoteAct($this, $a, 'award')->assertUnprocessable();
    $this->postJson(route('procurement.quotations.rfq-action', ['rfq' => $f['rfq']->id, 'action' => 'reopen']), ['reason' => 'Premature closure'])->assertUnprocessable();
    expect($this->item->fresh()->purchase_cost)->toBe('2.3456')->and(DB::table('journal_entries')->count())->toBe(0);
    quoteAct($this, $a, 'reverse', 'Award review')->assertOk();
    $this->postJson(route('procurement.quotations.rfq-action', ['rfq' => $f['rfq']->id, 'action' => 'no-award']), ['reason' => 'Procurement cancelled'])->assertOk();
    expect(Rfq::findOrFail($f['rfq']->id)->status)->toBe('cancelled')->and(AccountingAuditLog::where('action', 'quotation_award')->count())->toBe(1);
    $this->getJson(route('procurement.rfqs.approved-items', $f['pr']->id))->assertJsonPath('items.0.available_quantity', '50.000');
});

test('controlled reopening keeps original issuance closing history and is permission protected', function () {
    $f = quoteFixture($this);
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    $before = Rfq::findOrFail($f['rfq']->id);
    $url = route('procurement.quotations.rfq-action', ['rfq' => $f['rfq']->id, 'action' => 'reopen']);
    $this->postJson($url, ['reason' => ''])->assertUnprocessable();
    $this->postJson($url, ['reason' => 'Quotation not yet recorded'])->assertOk();
    $after = $before->fresh();
    expect($after->status)->toBe('issued')->and($after->issued_at->toISOString())->toBe($before->issued_at->toISOString())->and($after->closed_at->toISOString())->toBe($before->closed_at->toISOString())->and($after->items()->count())->toBe(1)->and($after->invitations()->count())->toBe(2);
    expect(AccountingAuditLog::where('action', 'rfq_reopen')->first()->after_data['reason'])->toBe('Quotation not yet recorded');
    quotePost($this, $f['quote']);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.quotations.index'))->update(['can_approve' => false]);
    $this->postJson($url, ['reason' => 'No permission'])->assertForbidden();
});

test('late entry expired award and different currencies are handled explicitly', function () {
    $f = quoteFixture($this);
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
    $p = [...$f['quote'], 'received_date' => '2026-12-01'];
    $this->postJson(quoteRoute('store'), $p)->assertUnprocessable();
    $id = quotePost($this, [...$p, 'late_entry_reason' => 'Recorded from supplier receipt with management authorization']);
    expect(SupplierQuotation::find($id)->late_authorized_by)->toBe($this->user->id);
    quoteAct($this, $id, 'submit')->assertOk();
    quoteAct($this, $id, 'evaluate')->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00:00'));
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    quoteAct($this, $id, 'award')->assertUnprocessable();
    $this->getJson(quoteRoute('comparison', $f['rfq']->id))->assertJsonPath('currency_groups.0.lowest_comparable_total', null);
});

test('supplier quotation permissions validation pagination filtering cancellation and no accounting writes', function () {
    $f = quoteFixture($this);
    $id = quotePost($this, $f['quote']);
    $this->getJson(quoteRoute('index').'?rfq_id='.$f['rfq']->id.'&status=draft&length=10')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('summary.draft', 1);
    $this->getJson(quoteRoute('index').'?length=500')->assertUnprocessable();
    quoteAct($this, $id, 'cancel', 'Wrong supplier reference')->assertOk();
    $this->getJson(quoteRoute('show', $id))->assertOk()->assertJsonPath('data.status', 'cancelled');
    quoteAct($this, $id, 'submit')->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.quotations.index'))->update(['can_create' => false, 'can_edit' => false, 'can_approve' => false]);
    $this->postJson(quoteRoute('store'), $f['quote'])->assertForbidden();
    quoteAct($this, $id, 'award')->assertForbidden();
    $this->getJson(quoteRoute('index'))->assertOk();
    expect(DB::table('journal_entries')->count())->toBe(0);
});

test('annual quote numbering restarts and different currency offers are never ranked together', function () {
    $f = quoteFixture($this);
    $first = quotePost($this, $f['quote']);
    Currency::create(['code' => 'EUR', 'name' => 'Euro', 'symbol' => 'EUR', 'decimal_places' => 2, 'is_active' => true]);
    $second = quotePost($this, [...$f['quote'], 'supplier_id' => $f['rfq']->invitations[1]->supplier_id, 'currency_code' => 'EUR', 'supplier_reference' => 'EUR-OFFER']);
    foreach ([$first, $second] as $id) {
        quoteAct($this, $id, 'submit')->assertOk();
    }
    $this->getJson(quoteRoute('comparison', $f['rfq']->id))->assertOk()->assertJsonCount(2, 'currency_groups');
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00:00'));
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    $this->postJson(route('procurement.quotations.rfq-action', ['rfq' => $f['rfq']->id, 'action' => 'no-award']), ['reason' => 'New sourcing cycle'])->assertOk();
    $newRfq = $this->postJson(route('procurement.rfqs.store'), [...$f['payload'], 'rfq_date' => '2027-01-01', 'quotation_deadline' => '2027-01-31'])->assertCreated()->json('data.id');
    $this->postJson(route('procurement.rfqs.issue', $newRfq))->assertOk();
    $line = Rfq::find($newRfq)->items()->first();
    $this->postJson(quoteRoute('store'), [...$f['quote'], 'rfq_id' => $newRfq, 'quotation_date' => '2027-01-01', 'received_date' => '2027-01-01', 'valid_until' => '2027-12-31', 'items' => [[...$f['quote']['items'][0], 'rfq_item_id' => $line->id]]])->assertCreated()->assertJsonPath('data.quotation_no', 'QT-2027000001');
});

test('full RFQ award excludes partial unavailable and expired offers and PO linkage blocks reversal', function () {
    $f = quoteFixture($this);
    $id = quotePost($this, [...$f['quote'], 'items' => [[...$f['quote']['items'][0], 'offered_quantity' => 20]]]);
    quoteAct($this, $id, 'submit')->assertOk();
    quoteAct($this, $id, 'evaluate')->assertOk();
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    quoteAct($this, $id, 'award')->assertUnprocessable();
    $this->postJson(route('procurement.quotations.rfq-action', ['rfq' => $f['rfq']->id, 'action' => 'reopen']), ['reason' => 'Complete offer collection'])->assertOk();
    $full = quotePost($this, [...$f['quote'], 'supplier_id' => $f['rfq']->invitations[1]->supplier_id]);
    quoteAct($this, $full, 'submit')->assertOk();
    quoteAct($this, $full, 'evaluate')->assertOk();
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    quoteAct($this, $full, 'award')->assertOk();
    Schema::create('purchase_orders', function ($t) {
        $t->id();
        $t->unsignedBigInteger('supplier_quotation_id');
    });
    DB::table('purchase_orders')->insert(['supplier_quotation_id' => $full]);
    quoteAct($this, $full, 'reverse', 'Downstream PO exists')->assertUnprocessable();
});

test('quotation draft failure rolls back header lines and audit atomically', function () {
    $f = quoteFixture($this);
    SupplierQuotationItem::creating(fn () => throw new RuntimeException('Synthetic internal failure'));
    try {
        $this->postJson(quoteRoute('store'), $f['quote'])->assertStatus(500)->assertDontSee('Synthetic internal failure');
        expect(SupplierQuotation::count())->toBe(0)->and(SupplierQuotationItem::count())->toBe(0)->and(AccountingAuditLog::where('action', 'quotation_draft_saved')->count())->toBe(0);
    } finally {
        SupplierQuotationItem::flushEventListeners();
    }
});

test('quotation RFQ lookup searches source documents departments and invited suppliers and loads real entry details', function () {
    $f = quoteFixture($this);
    $url = quoteRoute('index').'/rfqs';
    foreach ([$f['rfq']->rfq_no, $f['pr']->request_no, 'Laboratory', 'Synthetic RFQ Supplier'] as $term) {
        $result = $this->getJson($url.'?'.http_build_query(['q' => $term]))->assertOk()->assertJsonCount(1, 'results');
        expect($result->json('results.0.text'))->toContain($f['rfq']->rfq_no, $f['pr']->request_no, 'Laboratory', 'Synthetic RFQ Supplier', '1 Items', '2026-11-30');
    }
    $this->getJson($url.'?q=not-a-real-supplier')->assertOk()->assertJsonCount(0, 'results');
    $this->getJson($url.'/'.$f['rfq']->id)->assertOk()
        ->assertJsonPath('data.purchase_request.request_no', $f['pr']->request_no)
        ->assertJsonPath('data.purchase_request.department.name', 'Laboratory')
        ->assertJsonCount(2, 'data.invitations')->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.item_code', 'TEST-001');
    $id = quotePost($this, $f['quote']);
    $this->getJson(quoteRoute('show', $id))->assertOk()->assertJsonPath('data.total', '64.7020');
    $this->postJson(route('procurement.rfqs.close', $f['rfq']->id))->assertOk();
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'results');
    $this->getJson($url.'?mode=all')->assertOk()->assertJsonCount(1, 'results');
});
