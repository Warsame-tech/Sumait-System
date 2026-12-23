<?php

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Store;
use App\Models\Submenu;
use App\Models\User;
use App\Services\Procurement\StoreManagementService;
use Database\Seeders\AccountTypeSeeder;
use Database\Seeders\HospitalChartOfAccountsSeeder;
use Database\Seeders\StoreManagementSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) {
        (require $path)->up();
    }
    (require database_path('migrations/2026_10_26_180000_create_stores_master.php'))->up();
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    Menu::create(['name' => 'Procurement', 'is_active' => true]);
    $this->seed(AccountTypeSeeder::class);
    $this->seed(HospitalChartOfAccountsSeeder::class);
    $this->seed(StoreManagementSeeder::class);
    $this->user = User::create(['username' => 'store-test', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    $this->department = Department::create(['name' => 'Synthetic Store Department', 'code' => 'TST', 'department_type' => 'support', 'is_active' => true]);
    $this->account = Account::where('account_code', '110303')->firstOrFail();
    $this->payload = ['name' => 'Additional Storage', 'store_type' => 'general', 'department_id' => $this->department->id, 'responsible_employee_id' => null, 'location' => 'Ground floor', 'description' => 'Secure storage', 'inventory_account_id' => $this->account->id, 'is_default_receiving' => false, 'is_active' => true];
});
function storeUrl($action = 'index', $id = null)
{
    return route('procurement.stores.'.$action, $id);
}
function saveTestStore($test, $data = [])
{
    $id = $test->postJson(storeUrl('store'), [...$test->payload, ...$data])->assertCreated()->json('data.id');

    return Store::findOrFail($id);
}

test('stores seed verified inventory accounts one default and restrictive idempotent submenu', function () {
    expect(Store::count())->toBe(3)->and(Store::where('is_default_receiving', true)->count())->toBe(1);
    $service = app(StoreManagementService::class);
    $central = $service->defaultReceivingStore();
    expect($central->name)->toBe('Central Store')->and($central->store_code)->toBe('STR-000001')->and($service->resolveInventoryAccount($central)->account_code)->toBe('110303');
    foreach (['Pharmacy Store' => '110301', 'Medical Supplies Store' => '110302'] as $name => $code) {
        expect($service->resolveInventoryAccount(Store::where('name', $name)->firstOrFail())->account_code)->toBe($code);
    }
    $group = Group::create(['name' => 'Unprivileged', 'is_active' => true]);
    $count = Permission::count();
    $this->seed(StoreManagementSeeder::class);
    expect(Store::count())->toBe(3)->and(Permission::count())->toBe($count)->and(Permission::where('group_id', $group->id)->count())->toBe(0);
    $this->get(storeUrl())->assertOk()->assertSee('Store Management')->assertSee('Store Directory')->assertSee('storeModal');
});

test('store CRUD normalizes names keeps permanent codes and maintains account assignment in existing settings', function () {
    $s = saveTestStore($this);
    expect($s->store_code)->toBe('STR-000004')->and($s->created_by)->toBe($this->user->id);
    $this->getJson(storeUrl('show', $s->id))->assertOk()->assertJsonPath('data.department.name', 'Synthetic Store Department')->assertJsonPath('data.inventory_account_id', $this->account->id)->assertJsonMissingPath('data.name_key');
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'location' => 'First floor', 'name' => '  Additional   Storage  '])->assertOk();
    expect($s->fresh()->location)->toBe('First floor')->and($s->fresh()->name)->toBe('Additional Storage');
    $this->postJson(storeUrl('store'), [...$this->payload, 'name' => 'additional storage'])->assertUnprocessable();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'store_code' => 'STR-999999'])->assertUnprocessable();
    expect(fn () => $s->update(['store_code' => 'STR-000020']))->toThrow(DomainException::class);
    expect(fn () => $s->delete())->toThrow(DomainException::class);
    $this->deleteJson(storeUrl('show', $s->id))->assertMethodNotAllowed();
    expect(AccountingSetting::mapping('store', $s->fresh()->store_code)->count())->toBe(1)->and(DB::table('journal_entries')->count())->toBe(0);
});

test('store mappings reject headings inactive noninventory and contra accounts and resolve strictly', function () {
    foreach (['110300', '110305', '110101', '410101'] as $code) {
        $account = Account::where('account_code', $code)->first();
        if ($account) {
            $this->postJson(storeUrl('store'), [...$this->payload, 'inventory_account_id' => $account->id])->assertUnprocessable();
        }
    }
    $this->account->update(['is_active' => false]);
    $this->postJson(storeUrl('store'), $this->payload)->assertUnprocessable();
    $this->account->update(['is_active' => true]);
    $s = saveTestStore($this);
    $resolver = app(StoreManagementService::class);
    $mapping = $s->inventoryMapping;
    $mapping->update(['is_active' => false]);
    expect(fn () => $resolver->resolveInventoryAccount($s))->toThrow(DomainException::class);
    $mapping->update(['is_active' => true]);
    $other = Account::where('account_code', '110302')->firstOrFail();
    AccountingSetting::create(['setting_group' => 'store', 'setting_key' => $s->store_code, 'service_area' => 'general', 'account_id' => $other->id, 'is_active' => true, 'is_default' => true]);
    expect(fn () => $resolver->resolveInventoryAccount($s))->toThrow(DomainException::class);
    $this->getJson(route('procurement.stores.lookups', 'accounts').'?q=110300')->assertOk()->assertJsonCount(0, 'results');
});

test('store account changes require reason audit future assignment and preserve journal history', function () {
    $s = saveTestStore($this);
    $next = Account::where('account_code', '110302')->firstOrFail();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'inventory_account_id' => $next->id])->assertUnprocessable();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'inventory_account_id' => $next->id, 'mapping_change_reason' => 'Future medical supplies receiving'])->assertOk();
    expect(app(StoreManagementService::class)->resolveInventoryAccount($s)->id)->toBe($next->id)->and(AccountingSetting::mapping('store', $s->store_code)->count())->toBe(1);
    $audit = AccountingAuditLog::where('record_id', $s->id)->where('action', 'store_saved')->orderByDesc('id')->first();
    expect($audit->after_data['previous_inventory_account_id'])->toBe($this->account->id)->and($audit->after_data['inventory_account_id'])->toBe($next->id)->and($audit->after_data['mapping_effect'])->toBe('Future postings only')->and(DB::table('journal_entries')->count())->toBe(0);
});

test('store default transfer deactivation and reactivation preserve exactly one active default', function () {
    $central = Store::where('store_type', 'central')->firstOrFail();
    $s = saveTestStore($this);
    $this->patchJson(storeUrl('status', $central->id), ['is_active' => false])->assertUnprocessable();
    $this->putJson(storeUrl('update', $central->id), [...$this->payload, 'name' => $central->name, 'store_type' => 'central', 'is_default_receiving' => false])->assertUnprocessable();
    $this->patchJson(storeUrl('default', $s->id))->assertOk();
    expect($central->fresh()->is_default_receiving)->toBeFalse()->and(Store::where('is_default_receiving', true)->count())->toBe(1);
    $this->patchJson(storeUrl('status', $central->id), ['is_active' => false])->assertOk();
    $this->patchJson(storeUrl('status', $central->id), ['is_active' => false])->assertOk();
    expect(fn () => app(StoreManagementService::class)->resolveInventoryAccount($central))->toThrow(DomainException::class);
    $this->patchJson(storeUrl('default', $central->id))->assertUnprocessable();
    $this->patchJson(storeUrl('status', $central->id), ['is_active' => true])->assertOk();
    $this->patchJson(storeUrl('default', $central->id))->assertOk();
    expect(fn () => DB::table('stores')->where('id', $s->id)->update(['is_default_receiving' => true]))->toThrow(QueryException::class);
});

test('store operational references block unsafe deactivation and type changes', function () {
    $s = saveTestStore($this);
    Schema::create('synthetic_stock_links', function ($t) {
        $t->id();
        $t->foreignId('store_id')->constrained()->restrictOnDelete();
    });
    DB::table('synthetic_stock_links')->insert(['store_id' => $s->id]);
    $this->patchJson(storeUrl('status', $s->id), ['is_active' => false])->assertUnprocessable();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'store_type' => 'pharmacy'])->assertUnprocessable();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'location' => 'Changed signboard location'])->assertOk();
    expect($s->fresh()->is_active)->toBeTrue();
});

test('store directory filters searches sorts paginates and exposes actual counts', function () {
    for ($i = 0; $i < 12; $i++) {
        saveTestStore($this, ['name' => 'General Location '.str_pad($i, 2, '0', STR_PAD_LEFT), 'is_active' => $i !== 0]);
    }
    $this->getJson(storeUrl().'?draw=7&length=10')->assertOk()->assertJsonPath('draw', 7)->assertJsonPath('recordsTotal', 15)->assertJsonCount(10, 'data')->assertJsonPath('summary.active', 14)->assertJsonPath('summary.inactive', 1);
    $this->getJson(storeUrl().'?start=10&length=10')->assertJsonCount(5, 'data');
    $this->getJson(storeUrl().'?store_type=pharmacy')->assertJsonCount(1, 'data');
    $this->getJson(storeUrl().'?is_active=0')->assertJsonCount(1, 'data');
    $this->getJson(storeUrl().'?department_id='.$this->department->id)->assertJsonCount(10, 'data')->assertJsonPath('recordsFiltered', 12);
    $this->getJson(storeUrl().'?search[value]=110301')->assertJsonCount(1, 'data');
    foreach (range(0, 7) as $sort) {
        $this->getJson(storeUrl().'?order[0][column]='.$sort.'&order[0][dir]=desc')->assertOk();
    }
    $this->getJson(storeUrl().'?length=-1')->assertUnprocessable();
});

test('store permission checks apply on all endpoints and protected accounting mappings reject generic editing', function () {
    $s = saveTestStore($this);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.stores.index'))->update(['can_create' => false, 'can_edit' => false]);
    $this->getJson(storeUrl())->assertOk();
    $this->postJson(storeUrl('store'), $this->payload)->assertForbidden();
    $this->putJson(storeUrl('update', $s->id), $this->payload)->assertForbidden();
    $this->patchJson(storeUrl('status', $s->id), ['is_active' => false])->assertForbidden();
    $this->patchJson(storeUrl('default', $s->id))->assertForbidden();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.stores.index'))->update(['can_view' => false]);
    $this->getJson(storeUrl())->assertForbidden();
    $this->getJson(storeUrl('show', $s->id))->assertForbidden();
    $this->getJson(route('procurement.stores.lookups', 'accounts'))->assertForbidden();
});

test('store default switches and mapping writes roll back on audit failure', function () {
    $central = app(StoreManagementService::class)->defaultReceivingStore();
    $s = saveTestStore($this);
    AccountingAuditLog::creating(function ($log) {
        if ($log->action === 'store_default_changed') {
            throw new RuntimeException('Synthetic failure');
        }
    });
    try {
        $this->patchJson(storeUrl('default', $s->id))->assertStatus(500)->assertJsonMissing(['message' => 'Synthetic failure']);
        expect(app(StoreManagementService::class)->defaultReceivingStore()->id)->toBe($central->id);
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
});

test('store department and employee selectors validate active references and retain unchanged historical assignments', function () {
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Store Officer'] : ['name' => 'Store Officer', 'code' => 'STR']);
    }
    $employee = Employee::create(['employee_no' => 'EMP-QA-1', 'first_name' => 'Amina', 'last_name' => 'Storekeeper', 'sex' => 'female', 'phone' => '123', 'employment_status' => 'active', 'department_id' => $this->department->id, 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1]);
    $s = saveTestStore($this, ['responsible_employee_id' => $employee->id]);
    $this->getJson(storeUrl('show', $s->id))->assertJsonPath('data.responsible_employee_name', 'Amina Storekeeper');
    $this->getJson(route('procurement.stores.lookups', 'employees').'?q=Amina')->assertOk()->assertJsonCount(1, 'results');
    $employee->update(['employment_status' => 'terminated']);
    $this->department->update(['is_active' => false]);
    $this->postJson(storeUrl('store'), [...$this->payload, 'name' => 'Blocked inactive department'])->assertUnprocessable();
    $this->postJson(storeUrl('store'), [...$this->payload, 'name' => 'Blocked employee', 'department_id' => null, 'responsible_employee_id' => $employee->id])->assertUnprocessable();
    $this->putJson(storeUrl('update', $s->id), [...$this->payload, 'responsible_employee_id' => $employee->id])->assertOk();
    $this->getJson(route('procurement.stores.lookups', 'employees'))->assertJsonCount(0, 'results');
});

test('generic accounting settings preserves global mappings and cannot overwrite store-managed assignments', function () {
    $sub = Submenu::create(['menu_id' => Menu::where('name', 'Procurement')->value('id'), 'name' => 'Accounting settings test', 'route_name' => 'accounting.settings.index', 'is_active' => true]);
    Permission::create(['group_id' => $this->group->id, 'submenu_id' => $sub->id, 'can_view' => true, 'can_create' => true, 'can_edit' => true]);
    $s = saveTestStore($this);
    $managed = $s->inventoryMapping;
    $payload = ['setting_group' => 'store', 'setting_key' => 'inventory_account', 'service_area' => 'general', 'account_id' => $this->account->id, 'is_active' => true, 'is_default' => true];
    $this->putJson(route('accounting.settings.update', $managed->id), $payload)->assertUnprocessable();
    $this->postJson(route('accounting.settings.store'), $payload)->assertCreated();
    $this->getJson(route('accounting.settings.index'))->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.setting_key', 'inventory_account');
    expect($managed->fresh()->setting_key)->toBe($s->store_code)->and(app(StoreManagementService::class)->resolveInventoryAccount($s)->id)->toBe($this->account->id);
});
