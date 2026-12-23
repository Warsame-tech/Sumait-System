<?php

use App\Models\Currency;
use App\Models\Department;
use App\Models\Group;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ProcurementMasterSeeder;
use Database\Seeders\RfqMenuSeeder;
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
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Laboratory', 'code' => 'LAB', 'department_type' => 'diagnostic', 'is_active' => true]);
    $this->category = ItemCategory::where('code', 'LAB')->firstOrFail();
    $this->itemPayload = ['name' => 'Synthetic Test Supply', 'item_category_id' => $this->category->id, 'item_type' => 'laboratory', 'unit' => 'piece', 'purchase_cost' => '2.3456', 'selling_price' => '4.1234', 'track_batch' => false, 'track_expiry' => false, 'is_stock_item' => true, 'is_active' => true];
    $this->item = Item::create([...$this->itemPayload, 'item_code' => 'TEST-001']);
    $this->item2 = Item::create([...$this->itemPayload, 'item_code' => 'TEST-002', 'name' => 'Second Test Supply']);
    $this->payload = ['request_date' => '2026-10-25', 'department_id' => $this->department->id, 'priority' => 'normal', 'required_date' => '2026-10-30', 'remarks' => 'Test request',
        'items' => [['item_id' => $this->item->id, 'quantity' => '100', 'estimated_unit_cost' => '2.3456'], ['item_id' => $this->item2->id, 'quantity' => '30', 'estimated_unit_cost' => '1.0000']]];
});

function rfqFixture($test): array
{
    $pr = PurchaseRequest::create(['request_no' => 'PR-202600001', 'request_date' => '2026-10-25', 'department_id' => $test->department->id, 'requested_by' => $test->user->id, 'status' => 'partially_approved', 'approved_by' => $test->approver->id, 'approved_at' => now()]);
    $line = $pr->items()->create(['item_id' => $test->item->id, 'quantity' => 100, 'approved_quantity' => 50, 'estimated_unit_cost' => 2]);
    $supplier = Supplier::create(['name' => 'Synthetic RFQ Supplier', 'phone' => '+252610123456', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);
    $second = Supplier::create(['name' => 'Second RFQ Supplier', 'phone' => '+252610123457', 'payment_terms_days' => 0, 'currency_code' => 'USD', 'is_active' => true]);

    return ['pr' => $pr, 'line' => $line, 'supplier' => $supplier, 'payload' => ['rfq_date' => '2026-10-25', 'quotation_deadline' => '2026-11-30', 'purchase_request_id' => $pr->id, 'supplier_ids' => [$supplier->id, $second->id], 'items' => [['purchase_request_item_id' => $line->id, 'quantity' => 30]]]];
}

test('RFQ CRUD numbering supplier invitations allocations issue close cancel and directory work', function () {
    $f = rfqFixture($this);
    $base = route('procurement.rfqs.index');
    $this->get($base)->assertOk()->assertSee('RFQ Directory')->assertSee('rfqEditModal');
    $this->getJson(route('procurement.rfqs.purchase-requests'))->assertOk()->assertJsonCount(1, 'results');
    $this->getJson(route('procurement.rfqs.suppliers'))->assertOk()->assertJsonCount(2, 'results');
    $id = $this->postJson($base, $f['payload'])->assertCreated()->assertJsonPath('data.rfq_no', 'RFQ-2026000001')->json('data.id');
    $this->getJson($base.'/'.$id)->assertOk()->assertJsonCount(2, 'data.invitations')->assertJsonPath('data.items.0.quantity', '30.000');
    $this->getJson(route('procurement.rfqs.approved-items', $f['pr']->id))->assertOk()->assertJsonPath('items.0.available_quantity', '20.000');
    $this->postJson($base, [...$f['payload'], 'items' => [['purchase_request_item_id' => $f['line']->id, 'quantity' => 21]]])->assertUnprocessable();
    $this->putJson($base.'/'.$id, [...$f['payload'], 'items' => [['purchase_request_item_id' => $f['line']->id, 'quantity' => 25]]])->assertOk();
    $this->getJson($base.'?status=draft&search[value]=RFQ-2026000001')->assertOk()->assertJsonCount(1, 'data');
    $this->postJson($base.'/'.$id.'/issue')->assertOk()->assertJsonPath('status', 'issued');
    $this->postJson($base.'/'.$id.'/issue')->assertUnprocessable();
    $this->putJson($base.'/'.$id, $f['payload'])->assertUnprocessable();
    $this->postJson($base.'/'.$id.'/close')->assertOk()->assertJsonPath('status', 'closed');
    $this->postJson($base.'/'.$id.'/cancel', ['reason' => 'Cancel closed'])->assertUnprocessable();
    $next = $this->postJson($base, [...$f['payload'], 'items' => [['purchase_request_item_id' => $f['line']->id, 'quantity' => 25]]])->assertCreated()->json('data.id');
    $this->postJson($base.'/'.$next.'/cancel', [])->assertUnprocessable();
    $this->postJson($base.'/'.$next.'/cancel', ['reason' => 'Duplicate sourcing'])->assertOk();
    $this->getJson(route('procurement.rfqs.approved-items', $f['pr']->id))->assertJsonPath('items.0.available_quantity', '25.000');
    $this->postJson($base, [...$f['payload'], 'rfq_date' => '2027-01-01', 'quotation_deadline' => '2027-01-31', 'items' => [['purchase_request_item_id' => $f['line']->id, 'quantity' => 25]]])->assertCreated()->assertJsonPath('data.rfq_no', 'RFQ-2027000001');
});

test('RFQ validation permissions inactive suppliers and approved quantity limits are enforced', function () {
    $f = rfqFixture($this);
    $base = route('procurement.rfqs.index');
    foreach ([0, -1, 51, '1.1234'] as $q) {
        $this->postJson($base, [...$f['payload'], 'items' => [['purchase_request_item_id' => $f['line']->id, 'quantity' => $q]]])->assertUnprocessable();
    }
    $this->postJson($base, [...$f['payload'], 'quotation_deadline' => '2026-10-01'])->assertUnprocessable();
    $f['supplier']->update(['is_active' => false]);
    $this->postJson($base, $f['payload'])->assertUnprocessable();
    $f['supplier']->update(['is_active' => true]);
    $id = $this->postJson($base, $f['payload'])->assertCreated()->json('data.id');
    $f['supplier']->update(['is_active' => false]);
    $this->postJson($base.'/'.$id.'/issue')->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.rfqs.index'))->update(['can_approve' => false, 'can_edit' => false, 'can_create' => false]);
    $this->postJson($base, $f['payload'])->assertForbidden();
    $this->postJson($base.'/'.$id.'/issue')->assertForbidden();
    $this->postJson($base.'/'.$id.'/cancel', ['reason' => 'No access'])->assertForbidden();
    $this->getJson($base.'/'.$id)->assertOk();
    expect(Rfq::count())->toBe(1)->and($f['line']->fresh()->approved_quantity)->toBe('50.000');
});
