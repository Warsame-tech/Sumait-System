<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;
use App\Services\PurchaseRequestNumbering;
use Carbon\CarbonImmutable;
use Database\Seeders\ProcurementMasterSeeder;
use Database\Seeders\PurchaseRequestApprovalMenuSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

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
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Laboratory', 'code' => 'LAB', 'department_type' => 'diagnostic', 'is_active' => true]);
    $this->category = ItemCategory::where('code', 'LAB')->firstOrFail();
    $this->itemPayload = ['name' => 'Synthetic Test Supply', 'item_category_id' => $this->category->id, 'item_type' => 'laboratory', 'unit' => 'piece', 'purchase_cost' => '2.3456', 'selling_price' => '4.1234', 'track_batch' => false, 'track_expiry' => false, 'is_stock_item' => true, 'is_active' => true];
    $this->item = Item::create([...$this->itemPayload, 'item_code' => 'TEST-001']);
    $this->item2 = Item::create([...$this->itemPayload, 'item_code' => 'TEST-002', 'name' => 'Second Test Supply']);
    $this->payload = ['request_date' => '2026-10-25', 'department_id' => $this->department->id, 'priority' => 'normal', 'required_date' => '2026-10-30', 'remarks' => 'Test request',
        'items' => [['item_id' => $this->item->id, 'quantity' => '100', 'estimated_unit_cost' => '2.3456'], ['item_id' => $this->item2->id, 'quantity' => '30', 'estimated_unit_cost' => '1.0000']]];
});

function procurementRoute(string $action, $id = null): string
{
    return route('procurement.purchase-requests.'.$action, $id);
}
function createProcurementDraft($test): PurchaseRequest
{
    $id = $test->postJson(procurementRoute('store'), $test->payload)->assertCreated()->json('data.id');

    return PurchaseRequest::findOrFail($id);
}

test('three directories render single modal pages and seeded menus remain idempotent', function () {
    $count = Permission::count();
    $this->seed(ProcurementMasterSeeder::class);
    expect(Permission::count())->toBe($count)->and(ItemCategory::count())->toBe(6);
    foreach (['items', 'item-categories', 'purchase-requests'] as $module) {
        $this->get(route('procurement.'.$module.'.index'))->assertOk()->assertSee('Procurement');
        $this->getJson(route('procurement.'.$module.'.index'))->assertOk()->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }
});

test('categories support create edit view status search and pagination', function () {
    $base = route('procurement.item-categories.index');
    $this->postJson($base, ['code' => 'NEW', 'name' => 'New Supply', 'is_active' => true])->assertCreated();
    $category = ItemCategory::where('code', 'NEW')->firstOrFail();
    $this->putJson($base.'/'.$category->id, ['code' => 'NEW', 'name' => 'Changed Supply', 'is_active' => true])->assertOk();
    $this->getJson($base.'/'.$category->id)->assertOk()->assertJsonPath('data.name', 'Changed Supply');
    $this->patchJson($base.'/'.$category->id.'/status')->assertOk();
    expect($category->fresh()->is_active)->toBeFalse();
    $this->getJson($base.'?search[value]=Changed&length=10')->assertJsonCount(1, 'data');
    $this->postJson($base, ['code' => 'NEW', 'name' => 'Duplicate', 'is_active' => true])->assertUnprocessable();
});

test('items preserve separate costs and support generated codes filters editing and deactivation', function () {
    $base = route('procurement.items.index');
    $this->postJson($base, $this->itemPayload)->assertCreated();
    $created = Item::latest('id')->first();
    expect($created->item_code)->toBe('ITM-00003')->and($created->purchase_cost)->toBe('2.3456')->and($created->selling_price)->toBe('4.1234');
    $this->putJson($base.'/'.$created->id, [...$this->itemPayload, 'item_code' => $created->item_code, 'name' => 'Changed Item'])->assertOk();
    $this->getJson($base.'/'.$created->id)->assertJsonPath('data.name', 'Changed Item');
    $this->getJson($base.'?item_type=equipment')->assertJsonCount(0, 'data');
    $this->getJson($base.'?search[value]=Changed')->assertJsonCount(1, 'data');
    $this->patchJson($base.'/'.$created->id.'/status')->assertOk();
    expect($created->fresh()->is_active)->toBeFalse();
    $this->postJson($base, [...$this->itemPayload, 'purchase_cost' => -1])->assertUnprocessable();
});

test('item search is active paginated permission protected and historical inactive lines still display', function () {
    for ($i = 3; $i <= 26; $i++) {
        Item::create([...$this->itemPayload, 'item_code' => 'TEST-'.$i]);
    }
    $options = route('procurement.purchase-requests.item-options');
    $this->getJson($options)->assertOk()->assertJsonCount(20, 'results')->assertJsonPath('pagination.more', true);
    $record = createProcurementDraft($this);
    $this->item->update(['is_active' => false]);
    $this->getJson($options.'?q=TEST-001')->assertJsonCount(0, 'results');
    $this->getJson(procurementRoute('show', $record))->assertJsonPath('data.items.0.item_code', 'TEST-001')->assertJsonPath('data.items.0.unit', 'piece');
    $this->putJson(procurementRoute('update', $record), $this->payload)->assertOk();
    $this->postJson(procurementRoute('submit', $record))->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.purchase-requests.index'))->update(['can_create' => false, 'can_edit' => false]);
    $this->getJson($options)->assertForbidden();
});

test('draft create edit submit and partial approval preserve requested quantities and item prices', function () {
    $record = createProcurementDraft($this);
    expect($record->request_no)->toBe('PR-202600001')->and($record->estimated_total)->toBe('264.5600')->and($record->items()->first()->estimated_total)->toBe('234.5600');
    $this->putJson(procurementRoute('update', $record), [...$this->payload, 'remarks' => 'Edited'])->assertOk();
    $this->getJson(procurementRoute('index').'?draw=1&length=10')->assertJsonCount(1, 'data')->assertJsonPath('data.0.items_count', 2);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $this->putJson(procurementRoute('update', $record), $this->payload)->assertUnprocessable();
    $lines = $record->items()->orderBy('id')->get();
    $decision = ['items' => [['id' => $lines[0]->id, 'approved_quantity' => 50, 'approval_remarks' => 'Available budget'], ['id' => $lines[1]->id, 'approved_quantity' => 30]]];
    $this->actingAs($this->approver)->postJson(procurementRoute('approve', $record), $decision)->assertOk()->assertJsonPath('status', 'partially_approved');
    expect($lines[0]->fresh()->quantity)->toBe('100.000')->and($lines[0]->fresh()->approved_quantity)->toBe('50.000')->and($record->fresh()->approved_by)->toBe($this->approver->id)->and($record->fresh()->approved_at)->not->toBeNull();
    $this->postJson(procurementRoute('approve', $record), $decision)->assertUnprocessable();
    expect($this->item->fresh()->purchase_cost)->toBe('2.3456')->and($this->item->fresh()->selling_price)->toBe('4.1234');
});

test('approval validates every line limits and reduction remarks atomically', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $lines = $record->items;
    $this->actingAs($this->approver);
    $this->postJson(procurementRoute('approve', $record), ['items' => [['id' => $lines[0]->id, 'approved_quantity' => 100]]])->assertUnprocessable();
    foreach ([[-1, 30], [101, 30], [50, 30], [100, 31]] as [$a,$b]) {
        $this->postJson(procurementRoute('approve', $record), ['items' => [['id' => $lines[0]->id, 'approved_quantity' => $a], ['id' => $lines[1]->id, 'approved_quantity' => $b]]])->assertUnprocessable();
        expect($lines[0]->fresh()->approved_quantity)->toBeNull()->and($record->fresh()->status)->toBe('submitted');
    }
    $this->postJson(procurementRoute('approve', $record), ['items' => [['id' => $lines[0]->id, 'approved_quantity' => 100], ['id' => $lines[1]->id, 'approved_quantity' => 30]]])->assertOk()->assertJsonPath('status', 'approved');
});

test('rejection and cancellation require reasons and enforce valid states', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $this->actingAs($this->approver)->postJson(procurementRoute('reject', $record), [])->assertUnprocessable();
    $this->postJson(procurementRoute('reject', $record), ['rejection_reason' => 'Not required'])->assertOk();
    expect($record->fresh()->status)->toBe('rejected')->and($record->items()->first()->approved_quantity)->toBe('0.000');
    $this->actingAs($this->user);
    $draft = createProcurementDraft($this);
    $this->postJson(procurementRoute('cancel', $draft), [])->assertUnprocessable();
    $this->postJson(procurementRoute('cancel', $draft), ['cancellation_reason' => 'Duplicate requirement'])->assertOk();
    $this->postJson(procurementRoute('submit', $draft))->assertUnprocessable();
    expect($draft->fresh()->cancellation_reason)->toBe('Duplicate requirement');
});

test('permissions ownership and nonviewable documents are enforced by server', function () {
    $record = createProcurementDraft($this);
    $this->actingAs($this->approver);
    $this->putJson(procurementRoute('update', $record), $this->payload)->assertForbidden();
    $this->postJson(procurementRoute('submit', $record))->assertForbidden();
    $this->postJson(procurementRoute('cancel', $record), ['cancellation_reason' => 'Other user'])->assertForbidden();
    Permission::whereHas('submenu', fn ($q) => $q->whereIn('route_name', ['procurement.purchase-requests.index', 'procurement.purchase-request-approvals.index']))->update(['can_approve' => false]);
    $this->getJson(procurementRoute('show', $record))->assertForbidden();
    $this->getJson(procurementRoute('index'))->assertJsonCount(0, 'data');
    $this->postJson(procurementRoute('approve', $record), [])->assertForbidden();
});

test('invalid draft data rolls back without documents and referenced items cannot be deleted or change unit', function () {
    foreach ([
        [...$this->payload, 'department_id' => null],
        [...$this->payload, 'items' => [['item_id' => $this->item->id, 'quantity' => 0]]],
        [...$this->payload, 'items' => [['item_id' => 999, 'quantity' => 1]]],
        [...$this->payload, 'items' => [$this->payload['items'][0], $this->payload['items'][0]]],
    ] as $payload) {
        $this->postJson(procurementRoute('store'), $payload)->assertUnprocessable();
    }
    expect(PurchaseRequest::count())->toBe(0);
    $record = createProcurementDraft($this);
    $this->putJson(route('procurement.items.update', $this->item->id), [...$this->itemPayload, 'item_code' => $this->item->item_code, 'unit' => 'box'])->assertUnprocessable();
    expect(fn () => $this->item->delete())->toThrow(DomainException::class);
    expect(fn () => DB::table('items')->where('id', $this->item->id)->delete())->toThrow(QueryException::class);
    expect($record->fresh())->not->toBeNull();
});

test('orphan foreign key migration stops without deleting historical records', function () {
    Schema::disableForeignKeyConstraints();
    $record = createProcurementDraft($this);
    $line = $record->items()->first();
    DB::table('purchase_request_items')->where('id', $line->id)->update(['item_id' => 99999]);
    expect(fn () => (require database_path('migrations/2026_10_25_120100_link_purchase_request_items.php'))->up())->toThrow(RuntimeException::class, 'Orphan purchase request line IDs');
    expect(DB::table('purchase_request_items')->where('id', $line->id)->value('item_id'))->toBe(99999);
    Schema::enableForeignKeyConstraints();
});

test('retrying the same draft submission returns the original document and rejects a changed payload', function () {
    $token = (string) Str::uuid();
    $payload = [...$this->payload, 'submission_token' => $token];
    $id = $this->postJson(procurementRoute('store'), $payload)->assertCreated()->json('data.id');
    $this->postJson(procurementRoute('store'), $payload)->assertOk()->assertJsonPath('data.id', $id);
    $this->postJson(procurementRoute('store'), [...$payload, 'remarks' => 'Different document'])->assertConflict();
    expect(PurchaseRequest::count())->toBe(1)->and(PurchaseRequestItem::count())->toBe(2);
});

test('all zero review decisions require explicit rejection and retain the rejection reason', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $this->actingAs($this->approver)->postJson(procurementRoute('approve', $record), [
        'items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => 0, 'approval_remarks' => 'Not needed'])->all(),
    ])->assertUnprocessable();
    expect($record->fresh()->status)->toBe('submitted')->and($record->items()->first()->approved_quantity)->toBeNull();
    $this->postJson(procurementRoute('reject', $record), ['rejection_reason' => 'Not needed'])->assertOk();
    expect($record->fresh()->rejected_by)->toBe($this->approver->id)->and($record->items()->first()->approval_remarks)->toBe('Not needed');
});

test('unexpected line persistence failure rolls back the header and every line safely', function () {
    PurchaseRequestItem::creating(function ($line) use (&$count) {
        $count = ($count ?? 0) + 1;
        if ($count === 2) {
            throw new RuntimeException('Synthetic database failure containing internal details');
        }
    });
    try {
        $this->postJson(procurementRoute('store'), $this->payload)->assertStatus(500)->assertDontSee('Synthetic database failure');
        expect(PurchaseRequest::count())->toBe(0)->and(PurchaseRequestItem::count())->toBe(0);
    } finally {
        PurchaseRequestItem::flushEventListeners();
    }
});

test('inactive categories cannot supply new requests and actions require view permission', function () {
    $this->category->update(['is_active' => false]);
    $this->postJson(procurementRoute('store'), $this->payload)->assertUnprocessable();
    $this->getJson(route('procurement.purchase-requests.item-options'))->assertJsonCount(0, 'results');
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.items.index'))->update(['can_view' => false]);
    $this->postJson(route('procurement.items.store'), $this->itemPayload)->assertForbidden();
});

test('annual numbering uses the request date and restarts for each calendar year', function () {
    $first = createProcurementDraft($this);
    $second = createProcurementDraft($this);
    expect($first->request_no)->toBe('PR-202600001')->and($second->request_no)->toBe('PR-202600002');
    $this->postJson(procurementRoute('store'), [...$this->payload, 'request_date' => '2027-01-01', 'required_date' => '2027-01-02'])
        ->assertCreated()->assertJsonPath('data.request_no', 'PR-202700001');
    $this->getJson(procurementRoute('index'))->assertJsonFragment(['request_no' => 'PR-202600001']);
    $this->getJson(procurementRoute('show', $first))->assertJsonPath('data.request_no', 'PR-202600001');
    $this->putJson(procurementRoute('update', $first), [...$this->payload, 'request_date' => '2027-01-01', 'required_date' => '2027-01-02'])->assertUnprocessable();
    expect($first->fresh()->request_no)->toBe('PR-202600001');
});

test('legacy correction is idempotent collision safe and preserves issued history and lines', function () {
    $draft = createProcurementDraft($this);
    $issued = createProcurementDraft($this);
    DB::table('purchase_requests')->where('id', $draft->id)->update(['request_no' => 'PR-00001']);
    $this->postJson(procurementRoute('submit', $issued))->assertOk();
    DB::table('purchase_requests')->where('id', $issued->id)->update(['request_no' => 'PR-00002']);
    $lines = DB::table('purchase_request_items')->orderBy('id')->get()->toJson();
    $snapshot = DB::table('purchase_requests')->where('id', $issued->id)->first();
    $service = app(PurchaseRequestNumbering::class);
    $result = $service->migrateLegacyDrafts();
    expect($draft->fresh()->request_no)->toBe('PR-202600001')->and($issued->fresh()->request_no)->toBe('PR-00002');
    expect(DB::table('purchase_requests')->where('id', $issued->id)->first())->toEqual($snapshot);
    expect(DB::table('purchase_request_items')->orderBy('id')->get()->toJson())->toBe($lines);
    expect($service->migrateLegacyDrafts()['changed'])->toBe([]);
    $collision = createProcurementDraft($this);
    DB::table('purchase_requests')->where('id', $collision->id)->update(['request_no' => 'PR-000001']);
    $service->migrateLegacyDrafts();
    expect($collision->fresh()->request_no)->toBe('PR-202600004');
});

test('annual numbers remain unique and high water marks prevent reuse after record deletion', function () {
    $first = createProcurementDraft($this);
    expect(fn () => DB::table('purchase_requests')->where('id', $first->id)->update(['request_no' => $first->request_no]))->not->toThrow(Throwable::class);
    $second = createProcurementDraft($this);
    expect(fn () => DB::table('purchase_requests')->where('id', $second->id)->update(['request_no' => $first->request_no]))->toThrow(QueryException::class);
    $second->items()->delete();
    DB::table('purchase_requests')->where('id', $second->id)->delete();
    expect(createProcurementDraft($this)->request_no)->toBe('PR-202600003');
    expect(fn () => app(PurchaseRequestNumbering::class)->next(2026))->toThrow(DomainException::class);
});

test('date validation prevents unauthorized backdating and numbering year mutations', function () {
    Permission::whereHas('submenu', fn ($q) => $q->whereIn('route_name', ['procurement.purchase-requests.index', 'procurement.purchase-request-approvals.index']))->update(['can_approve' => false]);
    $this->postJson(procurementRoute('store'), [...$this->payload, 'request_date' => '2026-10-24'])->assertUnprocessable();
    foreach (['bad-date', '2026-02-30', '026-01-01'] as $date) {
        $this->postJson(procurementRoute('store'), [...$this->payload, 'request_date' => $date])->assertUnprocessable();
    }
    $record = createProcurementDraft($this);
    expect(fn () => $record->update(['request_date' => '2027-01-01']))->toThrow(DomainException::class);
});

function approvalRoute(string $action, $id = null): string
{
    return route('procurement.purchase-request-approvals.'.$action, $id);
}

test('approval directory defaults to submitted and reports scoped summaries search filters sorting and pagination', function () {
    $records = [];
    for ($i = 0; $i < 12; $i++) {
        $record = createProcurementDraft($this);
        $this->postJson(procurementRoute('submit', $record))->assertOk();
        $records[] = $record;
    }
    $this->actingAs($this->approver);
    $this->get(approvalRoute('index'))->assertOk()->assertSee('Purchase Request Approvals')->assertSee('approvalModal')->assertSee('clipboard-check');
    $this->getJson(approvalRoute('index').'?length=10&order[0][column]=0&order[0][dir]=asc')
        ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('recordsTotal', 12)->assertJsonPath('summary.submitted', 12)->assertJsonPath('data.0.request_no', 'PR-202600001');
    $this->getJson(approvalRoute('index').'?length=10&start=10')->assertJsonCount(2, 'data');
    $this->getJson(approvalRoute('index').'?search[value]=PR-202600005')->assertJsonCount(1, 'data');
    $this->getJson(approvalRoute('index').'?priority=urgent')->assertJsonCount(0, 'data');
    $this->getJson(approvalRoute('index').'?date_from=2026-10-26')->assertJsonCount(0, 'data');
    $this->getJson(approvalRoute('index').'?date_to=2026-10-25')->assertOk()->assertJsonPath('recordsFiltered', 12);
    foreach (['date_from=invalid', 'date_from=2026-11-01&date_to=2026-10-01', 'status=draft', 'length=500', 'order[0][column]=99', 'priority=invalid'] as $filter) {
        $this->getJson(approvalRoute('index').'?'.$filter)->assertUnprocessable();
    }
    foreach ([2, 3, 5, 6] as $column) {
        $this->getJson(approvalRoute('index').'?order[0][column]='.$column.'&order[0][dir]=asc')->assertOk();
    }
});

test('new approval page supports complete partial and explicit rejection workflows using real master relationships', function () {
    $this->payload['items'][0]['quantity'] = 1000;
    $this->payload['items'][1]['quantity'] = 590;
    $partial = createProcurementDraft($this);
    $full = createProcurementDraft($this);
    $rejected = createProcurementDraft($this);
    foreach ([$partial, $full, $rejected] as $record) {
        $this->postJson(procurementRoute('submit', $record))->assertOk();
    }
    $this->actingAs($this->approver);
    $this->getJson(approvalRoute('show', $partial))->assertOk()->assertJsonPath('data.items.0.item.item_code', 'TEST-001')->assertJsonPath('can_review', true);
    $lines = $partial->items()->orderBy('id')->get();
    $this->postJson(approvalRoute('approve', $partial), ['items' => [
        ['id' => $lines[0]->id, 'approved_quantity' => 500, 'approval_remarks' => 'Budget limit'],
        ['id' => $lines[1]->id, 'approved_quantity' => 590],
    ]])->assertOk()->assertJsonPath('status', 'partially_approved');
    expect($lines[0]->fresh()->quantity)->toBe('1000.000')->and($lines[0]->fresh()->approved_quantity)->toBe('500.000')
        ->and($lines[1]->fresh()->quantity)->toBe('590.000')->and($lines[1]->fresh()->approved_quantity)->toBe('590.000')
        ->and($partial->fresh()->approved_by)->toBe($this->approver->id)->and($partial->fresh()->approved_at)->not->toBeNull();
    $this->postJson(approvalRoute('approve', $full), ['items' => $full->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])->assertOk()->assertJsonPath('status', 'approved');
    $this->postJson(approvalRoute('reject', $rejected), [])->assertUnprocessable();
    $this->postJson(approvalRoute('reject', $rejected), ['rejection_reason' => 'Not required'])->assertOk();
    expect($rejected->fresh()->rejected_by)->toBe($this->approver->id)->and($rejected->items()->first()->approved_quantity)->toBe('0.000');
    $this->item->update(['is_active' => false]);
    $this->getJson(approvalRoute('show', $partial))->assertJsonPath('data.items.0.item.name', 'Synthetic Test Supply')->assertJsonPath('data.approver.username', 'approver')->assertJsonPath('data.items.0.rejected_quantity', '500.000')->assertJsonPath('data.items.1.rejected_quantity', '0.000');
    $this->getJson(approvalRoute('index'))->assertJsonCount(0, 'data')->assertJsonPath('summary.approved', 1)->assertJsonPath('summary.partially_approved', 1)->assertJsonPath('summary.rejected', 1);
    $this->getJson(approvalRoute('index').'?status=partially_approved')->assertJsonCount(1, 'data');
    $this->postJson(approvalRoute('approve', $partial), ['items' => $lines->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])->assertUnprocessable();
    $this->get(route('procurement.purchase-requests.index'))->assertOk()->assertDontSee('Confirm Approval')->assertDontSee('approved-qty')->assertDontSee("button('approve'", false);
});

test('approval visibility and mutation permissions are independent and no view grant gives hospital wide access', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $decisions = ['items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()];
    $this->getJson(approvalRoute('index'))->assertJsonPath('data.0.can_review', true)->assertJsonPath('data.0.review_block_reason', null);
    $this->getJson(approvalRoute('show', $record))->assertJsonPath('data.items.0.rejected_quantity', null)->assertJsonPath('review_block_reason', null);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.purchase-request-approvals.index'))->update(['can_approve' => false]);
    $this->actingAs($this->approver)->getJson(approvalRoute('index'))->assertOk()->assertJsonPath('recordsTotal', 0)->assertJsonCount(0, 'data');
    $this->getJson(approvalRoute('show', $record))->assertNotFound();
    $this->postJson(approvalRoute('approve', $record), $decisions)->assertForbidden();
    $this->postJson(procurementRoute('approve', $record), $decisions)->assertForbidden();
    // A view-only employee can inspect their linked department, without receiving approval authority.
    $this->approver->setRelation('employee', new Employee(['department_id' => $this->department->id, 'employment_status' => 'active']));
    $this->getJson(approvalRoute('index'))->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.can_review', false);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.purchase-request-approvals.index'))->update(['can_view' => false]);
    $this->getJson(approvalRoute('index'))->assertForbidden();
});

test('approval service rolls back every line if persistence fails mid decision', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    PurchaseRequestItem::updating(function () use (&$count) {
        $count = ($count ?? 0) + 1;
        if ($count === 2) {
            throw new RuntimeException('Private approval persistence failure');
        }
    });
    try {
        $this->actingAs($this->approver)->postJson(approvalRoute('approve', $record), ['items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])
            ->assertStatus(500)->assertDontSee('Private approval persistence failure');
        expect($record->fresh()->status)->toBe('submitted')->and($record->items()->whereNotNull('approved_quantity')->count())->toBe(0);
    } finally {
        PurchaseRequestItem::flushEventListeners();
    }
});

test('partial rejection supports zero line approvals without changing requested quantities or prices', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $lines = $record->items()->orderBy('id')->get();
    $this->actingAs($this->approver);
    $this->postJson(approvalRoute('approve', $record), ['items' => [
        ['id' => $lines[0]->id, 'approved_quantity' => '50.125', 'approval_remarks' => 'Reduced quantity'],
        ['id' => $lines[1]->id, 'approved_quantity' => 0, 'approval_remarks' => 'Not authorized'],
    ]])->assertOk()->assertJsonPath('status', 'partially_approved');
    $this->getJson(approvalRoute('show', $record))->assertJsonPath('data.items.0.rejected_quantity', '49.875')->assertJsonPath('data.items.1.rejected_quantity', '30.000');
    expect($lines[0]->fresh()->quantity)->toBe('100.000')->and($lines[1]->fresh()->quantity)->toBe('30.000')->and($this->item->fresh()->purchase_cost)->toBe('2.3456');
    $this->postJson(approvalRoute('reject', $record), ['rejection_reason' => 'Repeat'])->assertUnprocessable();
});

test('rejected quantity uses exact thousandths and remains pending before a decision', function () {
    $line = new PurchaseRequestItem(['quantity' => '99999999999.999', 'approved_quantity' => null]);
    expect($line->rejected_quantity)->toBeNull();
    $line->approved_quantity = '99999999999.998';
    expect($line->rejected_quantity)->toBe('0.001')->and($line->unapproved_quantity)->toBe('0.001');
});

test('approval permission permits creator approval and rejection and revoking it blocks both', function () {
    $own = createProcurementDraft($this);
    $reject = createProcurementDraft($this);
    $blocked = createProcurementDraft($this);
    foreach ([$own, $reject, $blocked] as $record) {
        $this->postJson(procurementRoute('submit', $record))->assertOk();
    }
    $decisions = fn ($record) => ['items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()];
    $this->getJson(approvalRoute('show', $own))->assertJsonPath('can_review', true);
    $this->postJson(approvalRoute('approve', $own), $decisions($own))->assertOk()->assertJsonPath('status', 'approved');
    expect($own->fresh()->approved_by)->toBe($this->user->id);
    $this->postJson(approvalRoute('reject', $reject), ['rejection_reason' => 'Creator authorized by permission'])->assertOk();
    expect($reject->fresh()->rejected_by)->toBe($this->user->id);
    $this->postJson(approvalRoute('approve', $own), $decisions($own))->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.purchase-request-approvals.index'))->update(['can_approve' => false]);
    $this->getJson(approvalRoute('show', $blocked))->assertJsonPath('can_review', false);
    $this->postJson(approvalRoute('approve', $blocked), $decisions($blocked))->assertForbidden();
    $this->postJson(approvalRoute('reject', $blocked), ['rejection_reason' => 'No permission'])->assertForbidden();
    $this->postJson(procurementRoute('approve', $blocked), $decisions($blocked))->assertForbidden();
});

test('controlled renumbering preserves finalized decisions line history aliases and annual counter', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $lines = $record->items()->orderBy('id')->get();
    $this->postJson(approvalRoute('approve', $record), ['items' => [
        ['id' => $lines[0]->id, 'approved_quantity' => 90, 'approval_remarks' => 'Approved within budget'],
        ['id' => $lines[1]->id, 'approved_quantity' => 25, 'approval_remarks' => 'Reduced quantity'],
    ]])->assertOk();
    DB::table('purchase_requests')->where('id', $record->id)->update(['request_no' => 'PR-00001']);
    $before = (array) DB::table('purchase_requests')->where('id', $record->id)->first();
    $itemHistory = DB::table('purchase_request_items')->where('purchase_request_id', $record->id)->get()->toJson();
    $result = app(PurchaseRequestNumbering::class)->correctLegacyNumber($record->id, 'PR-00001');
    expect($result['number'])->toBe('PR-202600001')->and($result['changed'])->toBeTrue();
    $after = (array) DB::table('purchase_requests')->where('id', $record->id)->first();
    expect(collect($after)->except(['request_no', 'legacy_request_no'])->all())->toBe(collect($before)->except(['request_no', 'legacy_request_no'])->all());
    expect(DB::table('purchase_request_items')->where('purchase_request_id', $record->id)->get()->toJson())->toBe($itemHistory);
    expect(PurchaseRequest::forReference('PR-00001')->first()->id)->toBe($record->id)->and(PurchaseRequest::forReference('PR-202600001')->first()->id)->toBe($record->id);
    expect(app(PurchaseRequestNumbering::class)->correctLegacyNumber($record->id, 'PR-00001')['changed'])->toBeFalse();
    $this->getJson(approvalRoute('index').'?status=partially_approved&search[value]=PR-00001')->assertJsonPath('data.0.request_no', 'PR-202600001');
    $this->putJson(procurementRoute('update', $record), $this->payload)->assertUnprocessable();
    $this->postJson(approvalRoute('approve', $record), ['items' => $lines->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])->assertUnprocessable();
    expect(createProcurementDraft($this)->request_no)->toBe('PR-202600002');
});

test('legacy renumbering refuses conflicting annual references without changing either request', function () {
    $canonical = createProcurementDraft($this);
    $legacy = createProcurementDraft($this);
    DB::table('purchase_requests')->where('id', $legacy->id)->update(['request_no' => 'PR-00001']);
    expect(fn () => app(PurchaseRequestNumbering::class)->correctLegacyNumber($legacy->id, 'PR-00001'))->toThrow(DomainException::class);
    expect($legacy->fresh()->request_no)->toBe('PR-00001')->and($canonical->fresh()->request_no)->toBe('PR-202600001');
});

test('future purchase order eligibility uses only finalized approved quantities and excludes rejected cancelled and undecided lines', function () {
    $partial = createProcurementDraft($this);
    $pending = createProcurementDraft($this);
    $rejected = createProcurementDraft($this);
    $cancelled = createProcurementDraft($this);
    foreach ([$partial, $pending, $rejected, $cancelled] as $record) {
        $this->postJson(procurementRoute('submit', $record))->assertOk();
    }
    $lines = $partial->items()->orderBy('id')->get();
    $this->postJson(approvalRoute('approve', $partial), ['items' => [
        ['id' => $lines[0]->id, 'approved_quantity' => 50, 'approval_remarks' => 'Only fifty authorized'],
        ['id' => $lines[1]->id, 'approved_quantity' => 0, 'approval_remarks' => 'Not authorized'],
    ]])->assertOk();
    $this->postJson(approvalRoute('reject', $rejected), ['rejection_reason' => 'Not required'])->assertOk();
    $this->postJson(procurementRoute('cancel', $cancelled), ['cancellation_reason' => 'Cancelled'])->assertOk();
    $eligible = PurchaseRequestItem::eligibleForPurchaseOrder()->with('purchaseRequest')->get();
    expect($eligible->pluck('id')->all())->toBe([$lines[0]->id])->and($eligible[0]->orderable_quantity)->toBe('50.000');
    expect($lines[1]->fresh()->orderable_quantity)->toBe('0.000')->and($pending->items()->first()->orderable_quantity)->toBe('0.000')->and($rejected->items()->first()->orderable_quantity)->toBe('0.000')->and($cancelled->items()->first()->orderable_quantity)->toBe('0.000');
});

test('finalized request headers and lines reject ordinary mutations and deletions', function () {
    $record = createProcurementDraft($this);
    $this->postJson(procurementRoute('submit', $record))->assertOk();
    $this->postJson(approvalRoute('approve', $record), ['items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])->assertOk();
    expect(fn () => $record->fresh()->update(['remarks' => 'Rewrite history']))->toThrow(DomainException::class);
    expect(fn () => $record->items()->first()->update(['approved_quantity' => 1]))->toThrow(DomainException::class);
    expect(fn () => $record->fresh()->delete())->toThrow(DomainException::class);
    expect(fn () => $record->items()->first()->delete())->toThrow(DomainException::class);
    $this->putJson(procurementRoute('update', $record), $this->payload)->assertUnprocessable();
});

test('cancelled and rejected requests cannot receive another approval or rejection decision', function () {
    $cancelled = createProcurementDraft($this);
    $rejected = createProcurementDraft($this);
    $this->postJson(procurementRoute('cancel', $cancelled), ['cancellation_reason' => 'No longer required'])->assertOk();
    $this->postJson(procurementRoute('submit', $rejected))->assertOk();
    $this->postJson(approvalRoute('reject', $rejected), ['rejection_reason' => 'Not authorized'])->assertOk();
    foreach ([$cancelled, $rejected] as $record) {
        $this->postJson(approvalRoute('approve', $record), ['items' => $record->items->map(fn ($line) => ['id' => $line->id, 'approved_quantity' => $line->quantity])->all()])->assertUnprocessable();
        $this->postJson(approvalRoute('reject', $record), ['rejection_reason' => 'Second attempt'])->assertUnprocessable();
    }
});

test('five digit conversion retains every reference and restarts annually without resetting existing counters', function () {
    $record = createProcurementDraft($this);
    DB::table('purchase_requests')->where('id', $record->id)->update(['request_no' => 'PR-2026000001', 'legacy_request_no' => 'PR-00001']);
    $before = DB::table('purchase_request_items')->get()->toJson();
    $changes = app(PurchaseRequestNumbering::class)->convertToFiveDigitFormat();
    expect($changes[0]['number'])->toBe('PR-202600001')->and($record->fresh()->legacy_request_no)->toBe('PR-00001');
    foreach (['PR-00001', 'PR-2026000001', 'PR-202600001'] as $reference) {
        expect(PurchaseRequest::forReference($reference)->value('id'))->toBe($record->id);
    }
    expect(DB::table('purchase_request_items')->get()->toJson())->toBe($before);
    expect(app(PurchaseRequestNumbering::class)->convertToFiveDigitFormat())->toBe([]);
    expect(createProcurementDraft($this)->request_no)->toBe('PR-202600002');
    $this->postJson(procurementRoute('store'), [...$this->payload, 'request_date' => '2027-01-01', 'required_date' => '2027-01-02'])->assertCreated()->assertJsonPath('data.request_no', 'PR-202700001');
});
