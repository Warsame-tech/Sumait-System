<?php

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingPeriod;
use App\Models\AccountingSetting;
use App\Models\AccountType;
use App\Models\ClinicalOrder;
use App\Models\Consultation;
use App\Models\Currency;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\FiscalYear;
use App\Models\Group;
use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\JournalEntry;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\PharmacySale;
use App\Models\Store;
use App\Models\Submenu;
use App\Models\User;
use App\Services\Accounting\AccountingReportService;
use App\Services\Pharmacy\Dispensing;
use App\Services\Pharmacy\Reconciliation;
use App\Services\Reports\PatientOutstandingService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Seeders\PharmacyAccountingSeeder;
use Database\Seeders\PharmacyMenuSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS', fn ($separator, ...$parts) => implode($separator, array_filter($parts, fn ($v) => $v !== null)));
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT', fn (...$parts) => implode('', $parts));
    DB::connection()->getPdo()->sqliteCreateFunction('LPAD', fn ($value, $length, $padding) => str_pad((string) $value, $length, $padding, STR_PAD_LEFT));
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) {
        (require $path)->up();
    }
    foreach (['2026_10_25_120000_create_shared_item_master.php', '2026_10_26_180000_create_stores_master.php', '2026_10_26_200000_create_goods_receipt_management.php', '2026_10_26_220000_create_inventory_ledger.php', '2026_11_04_140000_create_clinical_workspace.php', '2026_11_06_120000_create_opd_bills.php', '2026_11_06_130000_add_discount_to_opd_bill_lines.php', '2026_12_08_150000_create_pharmacy_sales.php'] as $file) {
        (require database_path('migrations/'.$file))->up();
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00', 'Africa/Mogadishu'));
    $group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->user = User::create(['username' => 'pharmacy-test', 'password' => 'password', 'group_id' => $group->id, 'is_active' => true]);
    $this->seed(PharmacyMenuSeeder::class);
    $menu = Menu::firstOrCreate(['name' => 'Procurement'], ['is_active' => true]);
    $sub = Submenu::create(['menu_id' => $menu->id, 'name' => 'Inventory', 'route_name' => 'procurement.inventory.index', 'is_active' => true]);
    Permission::create(['group_id' => $group->id, 'submenu_id' => $sub->id, 'can_view' => true]);
    $this->store = Store::create(['store_code' => 'PH-TEST', 'name' => 'Test Pharmacy', 'store_type' => 'pharmacy', 'is_active' => true]);
    $category = ItemCategory::create(['name' => 'Test Medicines', 'code' => 'TEST-MED', 'is_active' => true]);
    $this->item = Item::create(['item_code' => 'TEST-MED-001', 'name' => 'Synthetic medicine', 'item_type' => 'medicine', 'unit' => 'Tablet', 'item_category_id' => $category->id, 'selling_price' => '0.6000', 'is_active' => true, 'is_stock_item' => true, 'track_batch' => true, 'track_expiry' => true, 'requires_prescription' => false]);
    $this->accounts = [];
    foreach (['asset', 'revenue', 'expense'] as $category) {
        $type = AccountType::create(['code' => strtoupper(substr($category, 0, 3)), 'name' => $category, 'category' => $category, 'normal_balance' => $category === 'revenue' ? 'credit' : 'debit']);
        foreach (($category === 'asset' ? ['cash', 'inventory', 'receivable'] : ($category === 'revenue' ? ['revenue', 'discount'] : ['cogs'])) as $key) {
            $this->accounts[$key] = Account::create(['account_code' => 'PH-'.$key, 'account_name' => $key, 'account_type_id' => $type->id, 'normal_balance' => $key === 'revenue' ? 'credit' : 'debit', 'is_contra' => $key === 'discount', 'is_active' => true, 'is_postable' => true]);
        }
    }
    foreach (['revenue', 'inventory', 'cogs', 'discount'] as $key) {
        AccountingSetting::create(['setting_group' => 'pharmacy', 'setting_key' => $key.'_account', 'service_area' => $key === 'discount' ? 'pharmacy' : 'general', 'account_id' => $this->accounts[$key]->id, 'is_active' => true, 'is_default' => true]);
    }
    AccountingSetting::create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'pharmacy', 'account_id' => $this->accounts['cash']->id, 'is_active' => true, 'is_default' => true]);
    AccountingSetting::create(['setting_group' => 'store', 'setting_key' => $this->store->store_code, 'service_area' => 'general', 'account_id' => $this->accounts['inventory']->id, 'is_active' => true, 'is_default' => true]);
    AccountingSetting::create(['setting_group' => 'billing', 'setting_key' => 'receivable_account', 'service_area' => 'general', 'account_id' => $this->accounts['receivable']->id, 'is_active' => true, 'is_default' => true]);
    Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'is_active' => true, 'decimal_places' => 2]);
    $year = FiscalYear::create(['code' => '2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    $this->period = AccountingPeriod::create(['fiscal_year_id' => $year->id, 'period_number' => 12, 'code' => 'PH-DEC', 'name' => 'December', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open']);
    $this->batch = pharmacyStock($this, 'A', '20.000', '0.4500', '2026-12-20');
    $this->engine = app(Dispensing::class);
    $this->actingAs($this->user);
});

function pharmacyStock($test, $number, $qty, $cost, $expiry): InventoryBatch
{
    $b = InventoryBatch::create(['store_id' => $test->store->id, 'item_id' => $test->item->id, 'batch_no' => $number, 'expiry_date' => $expiry, 'identity_key' => hash('sha256', $number)]);
    InventoryMovement::create(['inventory_batch_id' => $b->id, 'store_id' => $test->store->id, 'item_id' => $test->item->id, 'item_code' => $test->item->item_code, 'item_name' => $test->item->name, 'unit' => $test->item->unit, 'movement_type' => 'stock_adjustment_in', 'movement_date' => '2026-12-01', 'quantity' => $qty, 'unit_acquisition_cost' => $cost, 'total_value' => (string) BigDecimal::of($qty)->multipliedBy($cost)->toScale(2, RoundingMode::HALF_UP), 'currency_code' => 'USD', 'source_type' => 'synthetic_fixture', 'source_id' => $b->id, 'source_line_id' => $b->id, 'reference_no' => 'SYNTHETIC', 'posted_at' => now(), 'created_at' => now()]);

    return $b;
}
function pharmacyPayload($test, array $override = []): array
{
    return array_replace_recursive(['request_key' => (string) Str::uuid(), 'source' => 'walk_in', 'store_id' => $test->store->id, 'paid_amount' => '6.00', 'payment_account_id' => $test->accounts['cash']->id, 'items' => [['item_id' => $test->item->id, 'quantity' => '10', 'discount' => '0.00']]], $override);
}

function pharmacyExistingReceiptSetup($test): Account
{
    AccountingSetting::where('setting_group', 'pharmacy')->where('setting_key', '!=', 'discount_account')->delete();
    AccountingSetting::mapping('receipts', 'receipt_account')->where('service_area', 'pharmacy')->delete();
    foreach (['revenue' => ['430101', 'Pharmacy Sales Revenue'], 'inventory' => ['110301', 'Pharmacy Inventory'], 'cogs' => ['510104', 'Pharmacy Cost of Goods Sold'], 'cash' => ['110104', 'Merchant 301090']] as $key => [$code, $name]) {
        $test->accounts[$key]->update(['account_code' => $code, 'account_name' => $name]);
    }
    $second = $test->accounts['cash']->replicate();
    $second->fill(['account_code' => '110101', 'account_name' => 'Pharmacy Merchant 3010991'])->save();
    foreach ([$test->accounts['cash'], $second] as $index => $account) {
        AccountingSetting::create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'general', 'account_id' => $account->id, 'is_active' => true, 'is_default' => $index === 0]);
    }

    return $second;
}
function pharmacyPrescription($test): ClinicalOrder
{
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Test'] : ['name' => 'Test', 'code' => 'PH']);
    }
    $dept = Department::create(['code' => 'PH', 'name' => 'Pharmacy', 'department_type' => 'clinical', 'is_active' => true]);
    $e = Employee::create(['employee_no' => 'PH-DOC', 'first_name' => 'Test', 'sex' => 'female', 'phone' => '0', 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'department_id' => $dept->id, 'designation_id' => 1, 'employment_status' => 'active']);
    $doctor = Doctor::create(['employee_id' => $e->id, 'consultation_fee' => '10', 'is_active' => true]);
    $patient = Patient::create(['uhid' => 'PH-PAT', 'first_name' => 'Test', 'gender' => 'female', 'mobile_number' => '0', 'is_active' => true]);
    $consult = Consultation::create(['consultation_no' => 'PH-CON', 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'consultation_date' => now(), 'visit_type' => 'first_visit', 'consultation_fee' => '10', 'discount_amount' => '0', 'status' => 'waiting', 'registered_by' => $test->user->id]);

    return ClinicalOrder::create(['consultation_id' => $consult->id, 'patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'kind' => 'prescription', 'reference' => 'PRE-TEST', 'selection_key' => (string) $test->item->id, 'details' => ['text' => $test->item->name, 'id' => $test->item->id, 'quantity' => 11, 'quantity_basis' => 'administrations', 'instructions' => 'Recorded doctor instruction', 'store_id' => $test->store->id, 'store' => $test->store->name], 'status' => 'pending', 'submitted_by' => $test->user->id]);
}

test('admission prescriptions without outpatient consultations retain stock accounting receipts and patient debt reporting', function () {
    foreach (['2026_12_08_180000_create_inpatient_foundation.php','2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php','2026_12_21_140000_allow_direct_inpatient_admission.php',
        '2026_12_21_150000_add_inpatient_intake_details.php','2026_12_21_160000_add_inpatient_admission_deposit.php','2026_12_22_140000_link_service_orders_to_admissions.php','2026_12_22_160000_create_nursing_workspace.php'] as $file) (require database_path('migrations/'.$file))->up();
    $old=pharmacyPrescription($this);$original=$old->fresh()->getRawOriginal();
    $a=\App\Models\InpatientAdmission::create(['request_key'=>(string)Str::uuid(),'admission_number'=>'ADM-PH-TEST','patient_id'=>$old->patient_id,'active_patient_id'=>$old->patient_id,
        'department_id'=>Doctor::find($old->doctor_id)->employee->department_id,'attending_doctor_id'=>$old->doctor_id,'admission_date'=>now()->subHour(),'admission_type'=>'direct','admission_reason'=>'Existing inpatient stay','priority'=>'routine','status'=>'active','admitted_by'=>$this->user->id,'created_by'=>$this->user->id,'updated_by'=>$this->user->id]);
    $order=ClinicalOrder::create(['consultation_id'=>null,'inpatient_admission_id'=>$a->id,'patient_id'=>$old->patient_id,'doctor_id'=>$old->doctor_id,'kind'=>'prescription','reference'=>'IPD-PRE-TEST','selection_key'=>(string)$this->item->id,
        'details'=>array_replace($old->details,['quantity'=>2,'quantity_basis'=>'dispensing_units']),'status'=>'pending','submitted_by'=>$this->user->id]);
    $this->get(route('pharmacy.requests.index'))->assertOk()->assertSee('ADM-PH-TEST')->assertSee('PH-CON');
    $this->get(route('pharmacy.sales.create',['order_id'=>$order->id,'store_id'=>$this->store->id]))->assertOk()->assertSee('ADM-PH-TEST');
    $sale=$this->engine->complete($this->user,pharmacyPayload($this,['source'=>'prescription','paid_amount'=>'0.20','items'=>[['item_id'=>$this->item->id,'order_id'=>$order->id,'quantity'=>2,'discount'=>'0.00']]]));
    expect($sale->consultation_id)->toBeNull()->and($sale->net_amount)->toBe('1.20')->and($sale->outstanding_amount)->toBe('1.00')
        ->and(JournalEntry::count())->toBe(1)->and($this->batch->movements()->sum('quantity'))->toEqual(18)->and(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
    $debt=app(PatientOutstandingService::class)->debts(['cutoff'=>'2026-12-08','service'=>'pharmacy'],null)->first();
    expect($debt->patient_id)->toBe($old->patient_id)->and((int)$debt->net_cents-(int)$debt->paid_cents)->toBe(100)->and($old->fresh()->getRawOriginal())->toBe($original);
    $this->get(route('pharmacy.reports.index',['from'=>'2026-12-01','to'=>'2026-12-08','doctor_id'=>$order->doctor_id]))->assertOk()->assertSee('Test')->assertSee('1.20');
    $this->engine->collect($this->user,$sale,['request_key'=>(string)Str::uuid(),'account_id'=>$this->accounts['cash']->id,'amount'=>'1.00']);
    expect(app(PatientOutstandingService::class)->debts(['cutoff'=>'2026-12-08','service'=>'pharmacy'],null)->count())->toBe(0);
});

test('requested medicines group ten lines into one patient visit row and details stay within the selected day', function () {
    $order = pharmacyPrescription($this);
    for ($i = 2; $i <= 11; $i++) {
        $item = $this->item->replicate();
        $item->item_code = 'GROUP-'.$i;
        $item->name = 'Grouped medicine '.$i;
        $item->save();
        $line = $order->replicate();
        $line->reference = 'PRE-GROUP-'.$i;
        $line->selection_key = (string) $item->id;
        $line->details = [...$order->details, 'id' => $item->id, 'text' => $item->name];
        if ($i === 11) {
            $line->created_at = now()->subDay();
            $line->updated_at = now()->subDay();
        }
        $line->save();
    }
    $response = $this->get(route('pharmacy.requests.index', ['per_page' => 10]))->assertOk()->assertViewHas('requests', fn ($groups) => $groups->total() === 2 && $groups->items()[0]->medicine_count === 10);
    $response->assertSee(route('pharmacy.sales.create', ['consultation_id' => $order->consultation_id, 'store_id' => $this->store->id, 'request_date' => today()->toDateString()]));
    expect($response->viewData('requests')->items()[1]->medicine_count)->toBe(1);
    $this->get(route('pharmacy.requests.show', $order))->assertOk()->assertViewHas('orders', fn ($lines) => $lines->count() === 10)->assertSee('Grouped medicine 10')->assertDontSee('Grouped medicine 11');
    $this->get(route('pharmacy.sales.create', ['consultation_id' => $order->consultation_id, 'store_id' => $this->store->id, 'request_date' => today()->toDateString()]))->assertOk()->assertViewHas('orders', fn ($lines) => $lines->count() === 10)->assertDontSee('Grouped medicine 11')->assertSee('css/pharmacy-sale.css')->assertSee('js/pharmacy-sale.js')->assertSee('Payment Summary')->assertDontSee('<th>Confirmed units</th>', false)->assertDontSee('Confirmation reason');
    // A medicine search selects its group; the count/details still include its other medicines.
    $this->get(route('pharmacy.requests.index', ['medicine_id' => $this->item->id]))->assertOk()->assertViewHas('requests', fn ($groups) => $groups->total() === 1 && $groups->items()[0]->medicine_count === 10);
    expect(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1)->and(PharmacySale::count())->toBe(0);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'pharmacy.sales.index'))->update(['can_create' => false]);
    $this->get(route('pharmacy.requests.show', $order))->assertOk()->assertDontSee('Open Dispensing');
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'procurement.inventory.index'))->update(['can_view' => false]);
    $this->get(route('pharmacy.requests.show', $order))->assertForbidden();
});

test('cash sale posts actual acquisition cost and one journal idempotently', function () {
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(0);
    $sale = $this->engine->finalize($this->user, $sale);
    $this->engine->finalize($this->user, $sale);
    expect($sale->cost_total)->toBe('4.50')->and($sale->net_amount)->toBe('6.00')->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::count())->toBe(2);
    $j = JournalEntry::first();
    expect($j->total_debit)->toBe('10.50')->and($j->total_credit)->toBe('10.50');
    expect($sale->items->first()->batches->first()->unit_purchase_cost)->toBe('0.4500');
    expect(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
    expect(app(Reconciliation::class)->trialBalance()['balanced'])->toBeTrue();
    $this->get(route('pharmacy.sales.show', [$sale, 'print' => 1]))->assertOk()->assertSee('Pharmacy Receipt')->assertDontSee('COGS')->assertDontSee('unit_purchase_cost');
    $this->get(route('pharmacy.sales.index'))->assertOk()->assertSee('6.00');
    $this->get(route('pharmacy.reports.index'))->assertOk()->assertSee('Matched')->assertSee('6.00');
    $this->get(route('pharmacy.sales.create'))->assertOk()->assertSee('Actual units now')->assertDontSee('jquery.dataTables');
    $this->get(route('pharmacy.sales.create'))->assertDontSee('https://cdn.jsdelivr.net')->assertDontSee('https://unpkg.com')->assertSee('vendor/pharmacy-ui/alpine.js');
    $this->get(route('pharmacy.medicines.index'))->assertOk()->assertSee('Synthetic medicine');
    $this->get(route('pharmacy.returns.index'))->assertOk();
});

test('pharmacy menu is separate idempotent and requested medicines comes first', function () {
    $this->seed(PharmacyMenuSeeder::class);
    expect(Menu::where('name', 'Pharmacy')->count())->toBe(1);
    expect(Submenu::where('route_name', 'like', 'pharmacy.%')->count())->toBe(5);
    expect(Menu::where('name', 'Pharmacy')->first()->submenus()->orderBy('sort_order')->first()->route_name)->toBe('pharmacy.requests.index');
    $this->get(route('pharmacy.index'))->assertRedirect(route('pharmacy.requests.index'));
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    $this->engine->cancel($this->user, $sale);
    expect($sale->fresh()->status)->toBe('cancelled')->and(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(0);
});
test('doctor requested total supports partial dispensing and preserves the original prescription', function () {
    $o = pharmacyPrescription($this);
    $o->update(['details' => [...$o->details, 'quantity' => 30]]);
    $original = $o->getRawOriginal('details');
    $this->item->update(['requires_prescription' => true]);
    $this->get(route('pharmacy.requests.index'))->assertOk()->assertSee('PH-CON');
    $this->get(route('pharmacy.sales.create', ['consultation_id' => $o->consultation_id]))->assertOk()->assertSee('Recorded doctor instruction');
    $p = pharmacyPayload($this, ['source' => 'prescription', 'items' => [['order_id' => $o->id]]]);
    $sale = $this->engine->save($this->user, $p);
    $this->engine->finalize($this->user, $sale);
    expect($this->engine->fulfillment($o)['remaining'])->toBe('20.000')->and($o->fresh()->getRawOriginal('details'))->toBe($original);
    $this->get(route('pharmacy.sales.create', ['consultation_id' => $o->consultation_id]))->assertOk()
        ->assertSee('name="items[0][quantity]" value="10.000"', false);
    pharmacyStock($this, 'B', '20', '0.4500', '2027-01-01');
    $second = $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'paid_amount' => '12.00', 'items' => [['order_id' => $o->id, 'quantity' => '20']]]));
    $this->engine->finalize($this->user, $second);
    expect($this->engine->fulfillment($o)['fulfillment_status'])->toBe('Fully Dispensed');
    $this->get(route('pharmacy.requests.index'))->assertOk()->assertDontSee('PRE-TEST');
    $this->get(route('pharmacy.requests.index', ['status' => 'Fully Dispensed']))->assertOk()->assertSee('PH-CON');
});

test('requested total is shown automatically and issue quantity is limited to stock without confirmation fields', function () {
    $order = pharmacyPrescription($this);
    $before = $order->getRawOriginal('details');
    $url = route('pharmacy.sales.create', ['consultation_id' => $order->consultation_id]);
    $this->get($url)->assertOk()->assertSee('Requested Qty')->assertDontSee('Use requested')
        ->assertSee('data-requested="11"', false)
        ->assertSee('name="items[0][quantity]" value="11.000"', false)
        ->assertSee('Left 11.000')->assertDontSee('[physical_quantity]')->assertDontSee('[confirmation_reason]');
    expect(DB::table('pharmacy_fulfillments')->count())->toBe(0)->and($order->fresh()->getRawOriginal('details'))->toBe($before);
    $order->update(['details' => [...$order->details, 'quantity' => 30, 'quantity_basis' => 'dispensing_units']]);
    $this->get($url)->assertOk()->assertSee('name="items[0][quantity]" value="20.000"', false)
        ->assertDontSee('data-use-requested', false);
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(0)->and(PharmacySale::count())->toBe(0);
});

test('unstocked requested medicines are marked unavailable without borrowing a different medicine balance', function () {
    $order = pharmacyPrescription($this);
    $missing = $this->item->replicate();
    $missing->item_code = 'NO-STOCK';
    $missing->name = 'Unstocked prescribed medicine';
    $missing->save();
    $order->update(['selection_key' => (string) $missing->id, 'details' => [...$order->details, 'id' => $missing->id, 'text' => $missing->name]]);
    $response = $this->get(route('pharmacy.sales.create', ['consultation_id' => $order->consultation_id]))->assertOk()->assertSee('Stock ma jiro')->assertSee('No stock');
    expect(preg_match('/type="checkbox"[^>]*name="items\[0\]\[include\]"[^>]*disabled/', $response->getContent()))->toBe(1);
    expect($this->batch->movements()->sum('quantity'))->toEqual(20);
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(0)->and(PharmacySale::count())->toBe(0);
});

test('patient medicine sale calculates server totals deducts the selected store and reconciles GL and patient AR', function () {
    $order = pharmacyPrescription($this);
    $second = $this->item->replicate();
    $second->item_code = 'SECOND-PATIENT-MED';
    $second->name = 'Second patient medicine';
    $second->selling_price = '1.5000';
    $second->save();
    $secondOrder = $order->replicate();
    $secondOrder->reference = 'PRE-SECOND';
    $secondOrder->selection_key = (string) $second->id;
    $secondOrder->details = [...$order->details, 'id' => $second->id, 'text' => $second->name, 'quantity' => 2];
    $secondOrder->save();
    $this->item->update(['selling_price' => '0.0498']);
    $original = $this->item;
    $this->item = $second;
    $secondBatch = pharmacyStock($this, 'SECOND-STOCK', '10', '0.8000', '2027-01-01');
    $this->item = $original;
    $sale = $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'paid_amount' => '2.00', 'discount_reason' => 'Approved patient reduction', 'gross_amount' => '9999.00', 'net_amount' => '0.01', 'items' => [
        ['item_id' => $original->id, 'order_id' => $order->id, 'quantity' => '8', 'physical_quantity' => '8', 'confirmation_reason' => 'Confirmed tablets', 'discount' => '0.10', 'unit_selling_price' => '0.0001'],
        ['item_id' => $second->id, 'order_id' => $secondOrder->id, 'quantity' => '2', 'physical_quantity' => '2', 'confirmation_reason' => 'Confirmed units', 'discount' => '0.00', 'unit_selling_price' => '0.0001'],
    ]]));
    expect($sale->gross_amount)->toBe('3.40')->and($sale->net_amount)->toBe('3.30')->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(2);
    $sale = $this->engine->finalize($this->user, $sale);
    $this->engine->finalize($this->user, $sale);
    expect($sale->cost_total)->toBe('5.20')->and($sale->outstanding_amount)->toBe('1.30')->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::where('source_type', 'pharmacy_sale')->count())->toBe(2);
    expect($this->batch->movements()->sum('quantity'))->toEqual(12)->and($secondBatch->movements()->sum('quantity'))->toEqual(8);
    $journal = JournalEntry::with('lines')->first();
    $lines = $journal->lines->keyBy('account_id');
    foreach (['cash' => ['debit', '2.00'], 'receivable' => ['debit', '1.30'], 'discount' => ['debit', '0.10'], 'cogs' => ['debit', '5.20'], 'revenue' => ['credit', '3.40'], 'inventory' => ['credit', '5.20']] as $key => [$side,$amount]) {
        expect($lines[$this->accounts[$key]->id]->$side)->toBe($amount);
    }
    expect($journal->total_debit)->toBe('8.60')->and($journal->total_credit)->toBe('8.60')->and(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
    $gl = app(AccountingReportService::class)->generate('2026-12-01', '2026-12-08', null, true);
    expect($gl['balanced'])->toBeTrue()->and($gl['totals']['debit'])->toBe(860)->and($gl['totals']['credit'])->toBe(860);
    $ar = app(PatientOutstandingService::class);
    $filters = ['cutoff' => '2026-12-08', 'service' => 'pharmacy'];
    $debt = $ar->debts($filters, null)->first();
    expect($debt->patient_id)->toBe($order->patient_id)->and((int) $debt->net_cents - (int) $debt->paid_cents)->toBe(130);
    expect($ar->reconciliation($filters, null)['status'])->toBe('Reconciled');
    $this->engine->collect($this->user, $sale, ['request_key' => (string) Str::uuid(), 'account_id' => $this->accounts['cash']->id, 'amount' => '1.30']);
    expect($ar->debts($filters, null)->count())->toBe(0)->and($ar->reconciliation($filters, null)['status'])->toBe('Reconciled');
    expect($ar->debts(['cutoff' => '2026-12-07', 'service' => 'pharmacy'], null)->count())->toBe(0);
});
test('counter prescription-only medicines and prescriptions without valid quantities are rejected', function () {
    $this->item->update(['requires_prescription' => true]);
    try {
        $this->engine->save($this->user, pharmacyPayload($this));
        $this->fail('Must reject');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(422);
    }
    $o = pharmacyPrescription($this);
    $o->update(['details' => [...$o->details, 'quantity' => null]]);
    try {
        $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'items' => [['order_id' => $o->id]]]));
        $this->fail('Must reject a missing doctor quantity');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(422);
    }
    expect(PharmacySale::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
});
test('FEFO multi batch cost excludes expired and blocked stock', function () {
    // Earlier valid batch is consumed first, even though it was added later.
    pharmacyStock($this, 'EARLY', '5', '0.4000', '2026-12-15');
    pharmacyStock($this, 'EXPIRED', '50', '0.1000', '2026-12-01');
    $blocked = pharmacyStock($this, 'BLOCKED', '50', '0.1000', '2026-12-12');
    DB::table('inventory_batches')->where('id', $blocked->id)->update(['availability_status' => 'quarantined']);
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, pharmacyPayload($this)));
    expect($sale->cost_total)->toBe('4.25');
    expect($sale->items->first()->batches->pluck('quantity')->all())->toBe(['5.000', '5.000']);
});
test('stock shortage missing mappings and closed periods roll back finalization', function () {
    $sale = $this->engine->save($this->user, pharmacyPayload($this, ['items' => [['quantity' => '21']], 'paid_amount' => '12.60']));
    try {
        $this->engine->finalize($this->user, $sale);
        $this->fail('Must reject shortage');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(422);
    }
    expect(DB::table('pharmacy_sale_item_batches')->count())->toBe(0)->and(JournalEntry::count())->toBe(0);
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    AccountingSetting::where('setting_group', 'pharmacy')->where('setting_key', 'revenue_account')->delete();
    try {
        $this->engine->finalize($this->user, $sale);
        $this->fail('Must reject mapping');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(422);
    }
    expect(InventoryMovement::count())->toBe(1)->and(JournalEntry::count())->toBe(0);
});
test('discount and reusable return use original sale and cost snapshots', function () {
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, pharmacyPayload($this, ['paid_amount' => '5.00', 'discount_reason' => 'Authorized reduction', 'items' => [['discount' => '1.00']]])));
    expect(JournalEntry::first()->total_debit)->toBe('10.50');
    $this->item->update(['selling_price' => '0.9000', 'purchase_cost' => '9.0000']);
    $payload = ['request_key' => (string) Str::uuid(), 'reason' => 'Accepted intact stock', 'refund_account_id' => $this->accounts['cash']->id, 'items' => [['allocation_id' => $sale->items->first()->batches->first()->id, 'quantity' => '10', 'disposition' => 'reusable']]];
    $this->engine->returnSale($this->user, $sale, $payload);
    $this->engine->returnSale($this->user, $sale, $payload);
    expect(DB::table('pharmacy_returns')->count())->toBe(1)->and(DB::table('pharmacy_returns')->value('refund_amount'))->toBe(5)->and(InventoryMovement::count())->toBe(3);
    expect(DB::table('inventory_movements')->sum('quantity'))->toBe(20);
    expect(JournalEntry::count())->toBe(2);
});
test('patient credit collection and access checks use existing central accounts', function () {
    $o = pharmacyPrescription($this);
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'paid_amount' => '2.00', 'items' => [['order_id' => $o->id, 'physical_quantity' => '10', 'confirmation_reason' => 'Verified']]])));
    expect($this->engine->totals($sale)['due'])->toBe('4.00');
    $p = ['request_key' => (string) Str::uuid(), 'amount' => '4.00', 'account_id' => $this->accounts['cash']->id];
    $this->engine->collect($this->user, $sale, $p);
    $this->engine->collect($this->user, $sale, $p);
    expect($this->engine->totals($sale)['due'])->toBe('0.00')->and(JournalEntry::count())->toBe(2);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'pharmacy.sales.index'))->update(['can_view' => false]);
    $this->get(route('pharmacy.sales.index'))->assertForbidden();
});

test('closed period and final audit failure roll back sale allocations journal and stock', function () {
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    $this->period->update(['status' => 'closed']);
    try {
        $this->engine->finalize($this->user, $sale);
        $this->fail('Closed period must block');
    } catch (DomainException $e) {
        expect($sale->fresh()->status)->toBe('draft');
    }
    expect(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1)->and(DB::table('pharmacy_sale_item_batches')->count())->toBe(0);
    $this->period->update(['status' => 'open']);
    AccountingAuditLog::creating(function ($audit) {
        if ($audit->module === 'pharmacy' && $audit->action === 'finalized') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->engine->finalize($this->user, $sale);
        $this->fail('Audit failure must roll back');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Synthetic audit failure');
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
    expect(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1)->and(DB::table('pharmacy_sale_item_batches')->count())->toBe(0)->and($sale->fresh()->status)->toBe('draft');
});

test('stock authority scope discount permissions prescription changes and OTC full payment are enforced', function () {
    $sale = $this->engine->save($this->user, pharmacyPayload($this, ['paid_amount' => '1.00']));
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertUnprocessable();
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    $this->item->update(['requires_prescription' => true]);
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertUnprocessable();
    $o = pharmacyPrescription($this);
    $sale = $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'items' => [['order_id' => $o->id, 'physical_quantity' => '30', 'confirmation_reason' => 'Confirmed by pharmacist']]]));
    $o->update(['details' => [...$o->details, 'instructions' => 'Amended doctor instruction']]);
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'pharmacy.sales.index'))->update(['can_post' => false]);
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertForbidden();
    expect(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
});

test('batch override requires approval and reason and never permits blocked batches', function () {
    $later = pharmacyStock($this, 'LATER', '50', '0.5500', '2027-01-01');
    $p = pharmacyPayload($this, ['items' => [['preferred_batch_id' => $later->id, 'override_reason' => 'Verified packaging requirement']]]);
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, $p));
    expect($sale->cost_total)->toBe('5.50')->and($sale->items->first()->suggested_batch_id)->toBe($this->batch->id);
    DB::table('inventory_batches')->where('id', $later->id)->update(['availability_status' => 'blocked']);
    $p['request_key'] = (string) Str::uuid();
    $sale = $this->engine->save($this->user, $p);
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertUnprocessable();
});

test('partial and damaged returns cannot over-refund or restock unsafe batches', function () {
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, pharmacyPayload($this)));
    $a = $sale->items->first()->batches->first();
    $p = ['request_key' => (string) Str::uuid(), 'reason' => 'Damaged packaging', 'refund_account_id' => $this->accounts['cash']->id, 'items' => [['allocation_id' => $a->id, 'quantity' => '4', 'disposition' => 'damaged']]];
    $this->engine->returnSale($this->user, $sale, $p);
    expect(InventoryMovement::count())->toBe(2);
    $p['request_key'] = (string) Str::uuid();
    $p['items'][0]['quantity'] = '7';
    try {
        $this->engine->returnSale($this->user, $sale, $p);
        $this->fail('Cannot return too many');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(422);
    }
    $p['items'][0]['quantity'] = '6';
    $p['items'][0]['disposition'] = 'reusable';
    $this->engine->returnSale($this->user, $sale, $p);
    expect(DB::table('pharmacy_returns')->sum('refund_amount'))->toEqual(6)->and(DB::table('pharmacy_return_items')->sum('cost_total'))->toBe(4.5);
    expect(DB::table('inventory_movements')->sum('quantity'))->toBe(16);
});

test('pharmacy setup reuses configured receipt accounts and existing chart without changing other services', function () {
    $second = pharmacyExistingReceiptSetup($this);
    $originalIds = AccountingSetting::pluck('id');
    $before = AccountingSetting::orderBy('id')->get()->toJson();
    $accounts = Account::count();
    $this->seed(PharmacyAccountingSeeder::class);
    expect(Account::count())->toBe($accounts)
        ->and(AccountingSetting::where('setting_group', 'pharmacy')->count())->toBe(4)
        ->and($this->engine->receipts()->pluck('account_id')->all())->toBe([$this->accounts['cash']->id, $second->id])
        ->and($this->engine->accountingIssues($this->store->id))->toBe([])
        ->and(AccountingAuditLog::where('action', 'accounting_mapping_configured')->count())->toBe(5)
        ->and(AccountingSetting::whereIn('id', $originalIds)->orderBy('id')->get()->toJson())->toBe($before);
    $after = AccountingSetting::orderBy('id')->get()->toJson();
    $this->seed(PharmacyAccountingSeeder::class);
    expect(AccountingSetting::orderBy('id')->get()->toJson())->toBe($after)
        ->and(AccountingAuditLog::where('action', 'accounting_mapping_configured')->count())->toBe(5)
        ->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
    $this->get(route('pharmacy.sales.create'))->assertOk()->assertDontSee('Pharmacy accounting setup needs attention')
        ->assertSee('110101 - Pharmacy Merchant 3010991')
        ->assertSee('value="'.$this->accounts['cash']->id.'" selected', false);
});

test('history pharmacy amounts include collections and refunds without duplicating a billed prescription', function () {
    $order = pharmacyPrescription($this);
    $sale = $this->engine->finalize($this->user, $this->engine->save($this->user, pharmacyPayload($this, ['source'=>'prescription','paid_amount'=>'2.00',
        'items'=>[['order_id'=>$order->id,'physical_quantity'=>'10','confirmation_reason'=>'Test quantity']]])));
    $statement = function () use ($order) {
        $patient=Patient::findOrFail($order->patient_id);
        return app(\App\Services\Reports\PatientHistoryAmounts::class)->summarize($patient,
            Consultation::where('patient_id',$patient->id)->with('doctor.employee')->get(), \App\Models\OpdBill::where('patient_id',$patient->id)->get(), collect(), collect([['amount'=>'25.00']]));
    };
    $summary=$statement();
    expect($summary['charged'])->toBe('6.00')->and($summary['paid'])->toBe('2.00')->and($summary['balance'])->toBe('4.00')
        ->and($summary['estimated_total'])->toBe('29.00')->and($summary['pending_count'])->toBe(0)
        ->and($summary['rows']->where('service','Pharmacy')->count())->toBe(1);
    $this->engine->collect($this->user,$sale,['request_key'=>(string)Str::uuid(),'account_id'=>$this->accounts['cash']->id,'amount'=>'4.00']);
    $this->engine->returnSale($this->user,$sale,['request_key'=>(string)Str::uuid(),'reason'=>'Test return','refund_account_id'=>$this->accounts['cash']->id,
        'items'=>[['allocation_id'=>$sale->items->first()->batches->first()->id,'quantity'=>'5','disposition'=>'reusable']]]);
    $summary=$statement();
    expect($summary['charged'])->toBe('3.00')->and($summary['paid'])->toBe('3.00')->and($summary['balance'])->toBe('0.00')
        ->and($summary['estimated_total'])->toBe('25.00');
});

test('configured receipt accounts work through patient sale stock deduction collection and refund', function () {
    $second = pharmacyExistingReceiptSetup($this);
    $this->seed(PharmacyAccountingSeeder::class);
    $order = pharmacyPrescription($this);
    $sale = $this->engine->save($this->user, pharmacyPayload($this, ['source' => 'prescription', 'payment_account_id' => $second->id, 'paid_amount' => '2.00', 'items' => [['order_id' => $order->id, 'physical_quantity' => '10', 'confirmation_reason' => 'Confirmed tablets']]]));
    $sale = $this->engine->finalize($this->user, $sale);
    $this->engine->finalize($this->user, $sale);
    $journal = JournalEntry::with('lines')->findOrFail($sale->journal_entry_id);
    expect($journal->lines->firstWhere('account_id', $second->id)->debit)->toBe('2.00')
        ->and($journal->lines->firstWhere('account_id', $this->accounts['receivable']->id)->debit)->toBe('4.00')
        ->and($journal->total_debit)->toBe('10.50')->and($journal->total_credit)->toBe('10.50')
        ->and($this->batch->movements()->sum('quantity'))->toEqual(10)
        ->and(JournalEntry::count())->toBe(1)->and(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
    $this->engine->collect($this->user, $sale, ['request_key' => (string) Str::uuid(), 'account_id' => $this->accounts['cash']->id, 'amount' => '4.00']);
    expect($this->engine->totals($sale)['due'])->toBe('0.00');
    $this->engine->returnSale($this->user, $sale, ['request_key' => (string) Str::uuid(), 'reason' => 'Authorized reusable return', 'refund_account_id' => $second->id, 'items' => [['allocation_id' => $sale->items->first()->batches->first()->id, 'quantity' => '10', 'disposition' => 'reusable']]]);
    $refund = JournalEntry::with('lines')->latest('id')->first();
    expect($refund->lines->firstWhere('account_id', $second->id)->credit)->toBe('6.00')
        ->and($this->batch->movements()->sum('quantity'))->toEqual(20)
        ->and(app(Reconciliation::class)->trialBalance()['balanced'])->toBeTrue();
});

test('receipt choices and save reject unavailable non-asset and unconfigured accounts', function () {
    $this->accounts['cash']->update(['is_postable' => false]);
    expect($this->engine->receipts())->toHaveCount(0);
    $this->get(route('pharmacy.sales.create'))->assertOk()->assertSee('No active Pharmacy receipt account configured.');
    $this->postJson(route('pharmacy.sales.store'), pharmacyPayload($this, ['items' => [['include' => 'on']]]))->assertUnprocessable();
    $this->accounts['cash']->update(['is_postable' => true]);
    AccountingSetting::mapping('receipts', 'receipt_account')->update(['account_id' => $this->accounts['revenue']->id]);
    expect($this->engine->receipts())->toHaveCount(0);
    $this->postJson(route('pharmacy.sales.store'), pharmacyPayload($this, ['payment_account_id' => $this->accounts['revenue']->id, 'items' => [['include' => 'on']]]))->assertUnprocessable();
    // A valid asset that was never configured as a receipt cannot be submitted directly.
    $this->postJson(route('pharmacy.sales.store'), pharmacyPayload($this, ['payment_account_id' => $this->accounts['inventory']->id, 'items' => [['include' => 'on']]]))->assertUnprocessable();
    expect(PharmacySale::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
});

test('receipt configuration is checked again after a draft and failed posting is atomic', function () {
    $sale = $this->engine->save($this->user, pharmacyPayload($this));
    AccountingSetting::mapping('receipts', 'receipt_account')->update(['is_active' => false]);
    $this->get(route('pharmacy.sales.show', $sale))->assertOk()->assertSee('Pharmacy accounting setup needs attention');
    $this->postJson(route('pharmacy.sales.finalize', $sale))->assertUnprocessable();
    expect($sale->fresh()->status)->toBe('draft')->and(JournalEntry::count())->toBe(0)
        ->and(InventoryMovement::count())->toBe(1)->and(DB::table('pharmacy_sale_item_batches')->count())->toBe(0);
});

test('pharmacy setup rolls back missing chart and conflicting store mappings and preserves disabled receipts', function () {
    pharmacyExistingReceiptSetup($this);
    $this->accounts['revenue']->update(['is_active' => false]);
    try {
        $this->seed(PharmacyAccountingSeeder::class);
        $this->fail('Missing eligible chart account must block setup');
    } catch (DomainException $e) {
        expect($e->getMessage())->toContain('Pharmacy Sales Revenue');
    }
    expect(AccountingAuditLog::count())->toBe(0)->and(AccountingSetting::where('setting_group', 'pharmacy')->count())->toBe(1);
    $this->accounts['revenue']->update(['is_active' => true]);
    AccountingSetting::where('setting_group', 'store')->update(['account_id' => $this->accounts['cash']->id]);
    try {
        $this->seed(PharmacyAccountingSeeder::class);
        $this->fail('Conflicting store account must block setup');
    } catch (DomainException $e) {
        expect($e->getMessage())->toContain('inventory mapping');
    }
    expect(AccountingAuditLog::count())->toBe(0);
    AccountingSetting::where('setting_group', 'store')->update(['account_id' => $this->accounts['inventory']->id]);
    $disabled = AccountingSetting::create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'pharmacy', 'account_id' => $this->accounts['cash']->id, 'is_active' => false, 'is_default' => false]);
    $this->seed(PharmacyAccountingSeeder::class);
    expect($disabled->fresh()->is_active)->toBeFalse()->and($this->engine->receipts())->toHaveCount(0);
});

test('one click completes a cash sale and a repeated request posts only once', function () {
    $this->get(route('pharmacy.sales.create'))->assertOk()->assertSee('Complete Sale &amp; Dispense', false)->assertDontSee('Save Draft &amp; Review', false);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'items' => [['include' => 'on']]]);
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect(route('pharmacy.sales.show', 1))->assertSessionHas('success', 'Sale completed; medicines dispensed and accounting posted.');
    $sale = PharmacySale::sole();
    expect($sale->status)->toBe('finalized')->and($sale->net_amount)->toBe('6.00')
        ->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::count())->toBe(2)
        ->and($this->batch->movements()->sum('quantity'))->toEqual(10)
        ->and(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect(route('pharmacy.sales.show', $sale));
    expect(PharmacySale::count())->toBe(1)->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::count())->toBe(2);
});

test('one click partial dispensing retains the remaining prescription and posts patient credit', function () {
    pharmacyStock($this, 'EXTRA-TEN', '10', '0.4500', '2026-12-21');
    $order = pharmacyPrescription($this);
    $order->update(['details' => [...$order->details, 'quantity' => 32]]);
    $original = $order->getRawOriginal('details');
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'source' => 'prescription', 'paid_amount' => '0.00', 'items' => [['include' => 'on', 'order_id' => $order->id, 'quantity' => '30', 'physical_quantity' => '32', 'confirmation_reason' => 'Pharmacist confirmed 32 physical units']]]);
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect();
    $sale = PharmacySale::sole();
    expect($sale->status)->toBe('finalized')->and($sale->outstanding_amount)->toBe('18.00')
        ->and($this->engine->fulfillment($order)['remaining'])->toBe('2.000')
        ->and($this->engine->fulfillment($order)['fulfillment_status'])->toBe('Partially Dispensed')
        ->and($order->fresh()->getRawOriginal('details'))->toBe($original)
        ->and(InventoryMovement::sum('quantity'))->toEqual(0)
        ->and(app(Reconciliation::class)->check($sale)['status'])->toBe('Matched');
});

test('one click failure rolls back the new sale and prescription confirmation', function (string $failure) {
    $order = pharmacyPrescription($this);
    $order->update(['details' => [...$order->details, 'quantity' => 32]]);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'source' => 'prescription', 'items' => [['include' => 'on', 'order_id' => $order->id, 'physical_quantity' => '32', 'confirmation_reason' => 'Verified physical total']]]);
    if ($failure === 'stock') {
        $payload['items'][0]['quantity'] = '21';
        $payload['paid_amount'] = '12.60';
    } elseif ($failure === 'period') {
        $this->period->update(['status' => 'closed']);
    } else {
        AccountingSetting::mapping('pharmacy', 'revenue_account')->delete();
    }
    $this->postJson(route('pharmacy.sales.store'), $payload)->assertUnprocessable();
    expect(PharmacySale::count())->toBe(0)->and(DB::table('pharmacy_sale_items')->count())->toBe(0)
        ->and(DB::table('pharmacy_fulfillments')->count())->toBe(0)
        ->and(DB::table('pharmacy_sale_item_batches')->count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
})->with(['stock', 'period', 'mapping']);

test('one click requires posting permission and still permits authorized draft saving', function () {
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'pharmacy.sales.index'))->update(['can_post' => false]);
    $this->get(route('pharmacy.sales.create'))->assertOk()->assertDontSee('Complete Sale &amp; Dispense', false)->assertSee('Save Draft &amp; Review', false);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'items' => [['include' => 'on']]]);
    $this->postJson(route('pharmacy.sales.store'), $payload)->assertForbidden();
    expect(PharmacySale::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
    $payload['intent'] = 'draft';
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect();
    expect(PharmacySale::sole()->status)->toBe('draft')->and(JournalEntry::count())->toBe(0);
});

test('one click edits and completes an existing draft idempotently and restores it on failure', function () {
    $payload = pharmacyPayload($this, ['items' => [['include' => 'on']]]);
    $sale = $this->engine->save($this->user, $payload);
    $bad = array_replace_recursive($payload, ['intent' => 'complete', 'paid_amount' => '12.60', 'items' => [['quantity' => '21']]]);
    $this->putJson(route('pharmacy.sales.update', $sale), $bad)->assertUnprocessable();
    expect($sale->fresh()->status)->toBe('draft')->and($sale->fresh()->paid_amount)->toBe('6.00')
        ->and($sale->items()->sole()->quantity)->toBe('10.000')
        ->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
    $payload['intent'] = 'complete';
    $this->put(route('pharmacy.sales.update', $sale), $payload)->assertRedirect(route('pharmacy.sales.show', $sale));
    $this->put(route('pharmacy.sales.update', $sale), $payload)->assertRedirect(route('pharmacy.sales.show', $sale));
    expect($sale->fresh()->status)->toBe('finalized')->and(PharmacySale::count())->toBe(1)
        ->and(JournalEntry::count())->toBe(1)->and(InventoryMovement::count())->toBe(2);
});

test('prescriptions complete directly from the saved doctor quantity without confirmation inputs', function () {
    $order = pharmacyPrescription($this);
    $order->update(['details' => [...$order->details, 'quantity' => 32]]);
    $original = $order->getRawOriginal('details');
    pharmacyStock($this, 'EXTRA-TEN', '10', '0.4500', '2026-12-21');
    $this->get(route('pharmacy.sales.create', ['consultation_id' => $order->consultation_id]))->assertOk()
        ->assertSee('name="items[0][quantity]" value="30.000"', false)
        ->assertSee('Left 32.000')->assertDontSee('Use requested')->assertDontSee('unconfirmed');
    expect(DB::table('pharmacy_fulfillments')->count())->toBe(0);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'source' => 'prescription', 'paid_amount' => '15.00', 'items' => [['include' => 'on', 'order_id' => $order->id, 'quantity' => '25']]]);
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect();
    $fulfillment = DB::table('pharmacy_fulfillments')->sole();
    expect((string) $fulfillment->physical_quantity)->toBe('32')
        ->and($fulfillment->confirmation_reason)->toContain('Doctor-requested quantity used automatically')
        ->and($this->engine->fulfillment($order)['remaining'])->toBe('7.000')
        ->and($order->fresh()->getRawOriginal('details'))->toBe($original)
        ->and(InventoryMovement::sum('quantity'))->toEqual(5)
        ->and(app(Reconciliation::class)->check(PharmacySale::sole())['status'])->toBe('Matched');
    pharmacyStock($this, 'FINAL-TWO', '2', '0.4500', '2026-12-22');
    $payload['request_key'] = (string) Str::uuid();
    $payload['paid_amount'] = '4.20';
    $payload['items'][0]['quantity'] = '7';
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect();
    expect($this->engine->fulfillment($order)['remaining'])->toBe('0.000')
        ->and($this->engine->fulfillment($order)['fulfillment_status'])->toBe('Fully Dispensed')
        ->and(DB::table('pharmacy_fulfillments')->count())->toBe(1)
        ->and(app(Reconciliation::class)->trialBalance()['balanced'])->toBeTrue();
});

test('client confirmation fields cannot inflate a doctor requested total', function () {
    $order = pharmacyPrescription($this);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'source' => 'prescription', 'paid_amount' => '7.20', 'items' => [['include' => 'on', 'order_id' => $order->id, 'quantity' => '12', 'physical_quantity' => '999', 'confirmation_reason' => 'Tampered total']]]);
    $this->postJson(route('pharmacy.sales.store'), $payload)->assertUnprocessable();
    expect(PharmacySale::count())->toBe(0)->and(DB::table('pharmacy_fulfillments')->count())->toBe(0)
        ->and(JournalEntry::count())->toBe(0)->and(InventoryMovement::count())->toBe(1);
});

test('previously recorded fulfillment totals are preserved when removing the confirmation step', function () {
    $order = pharmacyPrescription($this);
    DB::table('pharmacy_fulfillments')->insert(['clinical_order_id' => $order->id, 'physical_quantity' => '20.000', 'confirmation_reason' => 'Previously verified pack conversion', 'confirmed_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $payload = pharmacyPayload($this, ['intent' => 'complete', 'source' => 'prescription', 'items' => [['include' => 'on', 'order_id' => $order->id]]]);
    $this->post(route('pharmacy.sales.store'), $payload)->assertRedirect();
    expect($this->engine->fulfillment($order)['remaining'])->toBe('10.000')
        ->and(DB::table('pharmacy_fulfillments')->value('confirmation_reason'))->toBe('Previously verified pack conversion');
});
