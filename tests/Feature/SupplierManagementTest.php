<?php

use App\Models\City;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\State;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\SupplierMenuSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) {
        (require $path)->up();
    }
    (require database_path('migrations/2026_10_26_080000_create_suppliers_table.php'))->up();
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    Menu::create(['name' => 'Procurement', 'is_active' => true]);
    $this->seed(SupplierMenuSeeder::class);
    $this->user = User::create(['username' => 'supplier-test', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_base' => true, 'is_active' => true]);
    Currency::create(['code' => 'EUR', 'name' => 'Euro', 'symbol' => '€', 'decimal_places' => 2, 'is_active' => true]);
    Currency::create(['code' => 'CAD', 'name' => 'Canadian Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => false]);
    $this->country = Country::create(['name' => 'Synthetic Country', 'iso2' => 'ZZ', 'iso3' => 'ZZZ', 'nationality' => 'Synthetic', 'phone_code' => '+999', 'is_active' => true]);
    $this->state = State::create(['name' => 'Synthetic State', 'code' => 'SYN', 'is_active' => true]);
    $this->city = City::create(['name' => 'Synthetic City', 'code' => 'SYNC', 'state_id' => $this->state->id, 'is_active' => true]);
    $this->payload = ['name' => 'Synthetic Medical Supplies', 'supplier_type' => 'laboratory', 'phone' => '+252 610 123456', 'alternate_phone' => '+252 610 654321', 'contact_person' => 'Synthetic Contact', 'email' => 'supplier@example.test', 'address' => 'Synthetic address',
        'country_id' => $this->country->id, 'state_id' => $this->state->id, 'city_id' => $this->city->id, 'tax_registration_no' => 'TEST-ONLY', 'payment_terms_days' => 30, 'currency_code' => 'USD', 'notes' => 'Test fixture only', 'is_active' => true];
});

function supplierRoute(string $action, $id = null): string
{
    return route('procurement.suppliers.'.$action, $id);
}
function createTestSupplier($test, array $extra = []): Supplier
{
    $id = $test->postJson(supplierRoute('store'), [...$test->payload, ...$extra])->assertCreated()->json('data.id');

    return Supplier::findOrFail($id);
}

test('supplier page matches hospital design and menu registration is idempotent and restrictive', function () {
    $this->get(supplierRoute('index'))->assertOk()->assertSee('Supplier Management')->assertSee('Supplier Directory')->assertSee('supplierModal')->assertSee('Suppliers');
    $this->getJson(supplierRoute('index'))->assertOk()->assertJsonPath('summary.total', 0)->assertJsonCount(0, 'data');
    $count = Permission::count();
    $this->seed(SupplierMenuSeeder::class);
    expect(Permission::count())->toBe($count);
    $ordinary = Group::create(['name' => 'Unprivileged', 'is_active' => true]);
    $this->seed(SupplierMenuSeeder::class);
    expect(Permission::where('group_id', $ordinary->id)->count())->toBe(0);
});

test('complete supplier creation edit view and status preserve permanent code and audit identity', function () {
    $record = createTestSupplier($this);
    expect($record->supplier_code)->toBe('SUP-000001')->and($record->created_by)->toBe($this->user->id);
    $this->getJson(supplierRoute('show', $record->id))->assertJsonPath('data.country.name', 'Synthetic Country')->assertJsonPath('data.city.name', 'Synthetic City')->assertJsonPath('data.currency.code', 'USD')->assertJsonMissingPath('data.identity_hash');
    $this->putJson(supplierRoute('update', $record->id), [...$this->payload, 'contact_person' => 'Changed Contact', 'payment_terms_days' => 45])->assertOk();
    expect($record->fresh()->contact_person)->toBe('Changed Contact')->and($record->fresh()->supplier_code)->toBe('SUP-000001')->and($record->fresh()->updated_by)->toBe($this->user->id);
    $this->patchJson(supplierRoute('status', $record->id), ['is_active' => false])->assertOk();
    $this->patchJson(supplierRoute('status', $record->id), ['is_active' => false])->assertOk();
    expect($record->fresh()->is_active)->toBeFalse()->and(Supplier::active()->count())->toBe(0);
    $this->getJson(supplierRoute('show', $record->id))->assertOk()->assertJsonPath('data.is_active', false);
    $this->patchJson(supplierRoute('status', $record->id), ['is_active' => true])->assertOk();
    expect(fn () => $record->delete())->toThrow(DomainException::class);
    $this->deleteJson(supplierRoute('show', $record->id))->assertMethodNotAllowed();
    $this->putJson(supplierRoute('update', $record->id), [...$this->payload, 'supplier_code' => 'SUP-999999'])->assertUnprocessable();
});

test('directory has server pagination search sort filters and real summary counts', function () {
    for ($i = 0; $i < 12; $i++) {
        createTestSupplier($this, ['name' => 'Synthetic Supplier '.$i, 'is_active' => $i !== 0]);
    }
    $this->getJson(supplierRoute('index').'?length=10')->assertJsonCount(10, 'data')->assertJsonPath('recordsFiltered', 12)->assertJsonPath('summary.active', 11)->assertJsonPath('summary.inactive', 1);
    $this->getJson(supplierRoute('index').'?length=10&start=10')->assertJsonCount(2, 'data');
    $this->getJson(supplierRoute('index').'?search[value]=SUP-000003')->assertJsonCount(1, 'data');
    $this->getJson(supplierRoute('index').'?search[value]=supplier@example.test')->assertJsonCount(10, 'data')->assertJsonPath('recordsFiltered', 12);
    $this->getJson(supplierRoute('index').'?is_active=0')->assertJsonCount(1, 'data');
    $this->getJson(supplierRoute('index').'?supplier_type=equipment')->assertJsonCount(0, 'data');
    $this->getJson(supplierRoute('index').'?order[0][column]=0&order[0][dir]=desc')->assertJsonPath('data.0.supplier_code', 'SUP-000012');
    $this->getJson(supplierRoute('index').'?length=10000')->assertUnprocessable();
});

test('duplicate identity rejects only the same normalized legal name and phone with database race protection', function () {
    $first = createTestSupplier($this);
    $this->postJson(supplierRoute('store'), [...$this->payload, 'name' => '  SYNTHETIC   MEDICAL SUPPLIES ', 'phone' => '00252610123456'])->assertUnprocessable()->assertJsonValidationErrors('name');
    createTestSupplier($this, ['name' => 'Synthetic Medical Supplies Branch']);
    createTestSupplier($this, ['phone' => '+252 610 999999']);
    expect(fn () => DB::table('suppliers')->insert([...$first->getAttributes(), 'id' => 100, 'supplier_code' => 'SUP-000100']))->toThrow(QueryException::class);
    expect(Supplier::count())->toBe(3);
});

test('validation protects required fields currency location hierarchy and creator fields', function () {
    $other = State::create(['name' => 'Other State', 'code' => 'OTHER', 'is_active' => true]);
    foreach ([
        ['name' => ''], ['phone' => 'abc'], ['email' => 'invalid'], ['payment_terms_days' => -1], ['payment_terms_days' => 366], ['currency_code' => 'CAD'], ['currency_code' => 'XYZ'], ['country_id' => 9999], ['state_id' => $other->id], ['city_id' => 9999], ['created_by' => 999],
    ] as $change) {
        $this->postJson(supplierRoute('store'), [...$this->payload, ...$change])->assertUnprocessable();
    }
    expect(Supplier::count())->toBe(0);
    $record = createTestSupplier($this);
    $this->country->update(['is_active' => false]);
    Currency::where('code', 'USD')->update(['is_active' => false]);
    $this->putJson(supplierRoute('update', $record->id), [...$this->payload, 'notes' => 'Historical defaults retained'])->assertOk();
    $this->postJson(supplierRoute('store'), [...$this->payload, 'name' => 'New Record'])->assertUnprocessable();
});

test('lookups use current master data and filter cities by state without assuming country state links', function () {
    foreach (['countries', 'states', 'currencies'] as $kind) {
        $this->getJson(route('procurement.suppliers.lookups', $kind))->assertOk()->assertJsonStructure(['results', 'pagination']);
    }
    $this->getJson(route('procurement.suppliers.lookups', 'cities').'?state_id='.$this->state->id)->assertJsonPath('results.0.text', 'Synthetic City');
    $this->getJson(route('procurement.suppliers.lookups', 'cities'))->assertJsonCount(0, 'results');
    $this->getJson(route('procurement.suppliers.lookups', 'currencies'))->assertJsonCount(2, 'results');
    $this->getJson(route('procurement.suppliers.lookups', 'unknown'))->assertNotFound();
});

test('all supplier actions require active users and the correct group permissions', function () {
    $record = createTestSupplier($this);
    Permission::query()->update(['can_create' => false, 'can_edit' => false]);
    $this->postJson(supplierRoute('store'), $this->payload)->assertForbidden();
    $this->putJson(supplierRoute('update', $record->id), $this->payload)->assertForbidden();
    $this->patchJson(supplierRoute('status', $record->id), ['is_active' => false])->assertForbidden();
    $this->getJson(supplierRoute('show', $record->id))->assertOk();
    Permission::query()->update(['can_view' => false]);
    $this->getJson(supplierRoute('index'))->assertForbidden();
    $this->getJson(route('procurement.suppliers.lookups', 'countries'))->assertForbidden();
});

test('supplier writes do not create journals or rewrite financial records and missing records fail safely', function () {
    $before = DB::table('journal_entries')->count();
    $record = createTestSupplier($this);
    $this->putJson(supplierRoute('update', $record->id), [...$this->payload, 'payment_terms_days' => 60, 'currency_code' => 'EUR'])->assertOk();
    expect(DB::table('journal_entries')->count())->toBe($before);
    $this->getJson(supplierRoute('show', 999))->assertNotFound()->assertDontSee('exception');
    $this->putJson(supplierRoute('update', 999), $this->payload)->assertNotFound();
    $this->patchJson(supplierRoute('status', 999), ['is_active' => false])->assertNotFound();
});
