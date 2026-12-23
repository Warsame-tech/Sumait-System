<?php

use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\AccountType;
use App\Models\Currency;
use App\Models\Dashboard;
use App\Models\FiscalYear;
use App\Models\Group;
use App\Models\JournalEntry;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use App\Models\User;
use App\Services\Accounting\AccountingReportService;
use Database\Seeders\AccountingReportsMenuSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.timezone' => 'Africa/Nairobi']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) (require $path)->up();
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-23 13:00:00', 'Africa/Nairobi'));
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->user = User::create(['username' => 'report-test', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    $accounting = Menu::create(['name' => 'Accounting', 'sort_order' => 3, 'is_active' => true]);
    $this->dashboard = Dashboard::create(['name' => 'Administration Dashboard', 'code' => 'administration', 'route_name' => 'dashboards.administration', 'is_active' => true]);
    $accounting->dashboards()->attach($this->dashboard->id, ['sort_order' => 3]);
    $this->seed(AccountingReportsMenuSeeder::class);
    $type = AccountType::create(['code' => 'REPORT', 'name' => 'Report Accounts', 'category' => 'asset', 'normal_balance' => 'debit']);
    $this->accounts = [];
    foreach (['merchant' => 'Merchant 301090', 'discount' => 'Consultation Discounts', 'consultation' => 'Consultation Revenue', 'laboratory' => 'Laboratory Revenue', 'unused' => 'Unused Account'] as $key => $name) {
        $this->accounts[$key] = Account::create(['account_code' => 'A'.count($this->accounts), 'account_name' => $name, 'account_type_id' => $type->id, 'normal_balance' => in_array($key, ['consultation','laboratory']) ? 'credit' : 'debit', 'is_postable' => true, 'is_active' => true]);
    }
    $this->currency = Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'is_active' => true]);
    $this->year = FiscalYear::create(['code' => 'FY2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    $this->period = AccountingPeriod::create(['fiscal_year_id' => $this->year->id, 'period_number' => 1, 'code' => 'FY2026-P01', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
    $this->journal = function (string $date, array $lines, string $status = 'posted', string $source = 'manual') {
        $entry = JournalEntry::create(['journal_number' => 'GL-TEST-'.(JournalEntry::count()+1), 'entry_date' => $date, 'fiscal_year_id' => $this->year->id, 'accounting_period_id' => $this->period->id, 'currency_id' => $this->currency->id, 'source_type' => $source, 'source_id' => $source === 'manual' ? null : (string) (JournalEntry::count()+1), 'reference' => 'REPORT-REF', 'description' => 'Report transaction', 'status' => $status, 'total_debit' => '0.00', 'total_credit' => '0.00']);
        foreach ($lines as $i => [$key, $debit, $credit]) $entry->lines()->create(['line_number' => $i+1, 'account_id' => $this->accounts[$key]->id, 'debit' => $debit, 'credit' => $credit]);
        return $entry;
    };
    ($this->journal)('2026-09-30', [['merchant','100.00','0.00'],['consultation','0.00','100.00']]);
    ($this->journal)('2026-10-23', [['merchant','7.00','0.00'],['discount','1.00','0.00'],['consultation','0.00','8.00']], 'posted', 'consultation');
    ($this->journal)('2026-10-23', [['merchant','3.00','0.00'],['laboratory','0.00','3.00']], 'posted', 'laboratory_receipt');
    ($this->journal)('2026-11-01', [['merchant','20.00','0.00'],['consultation','0.00','20.00']]);
    foreach (['draft','submitted','approved','cancelled'] as $status) ($this->journal)('2026-10-23', [['merchant','999.00','0.00'],['consultation','0.00','999.00']], $status);
});

test('administration financial dashboard agrees with GL and excludes unposted and future movements', function () {
    $revenueType = AccountType::create(['code'=>'REV-DASH','name'=>'Revenue','category'=>'revenue','normal_balance'=>'credit']);
    foreach (['consultation','laboratory','discount'] as $key) $this->accounts[$key]->update(['account_type_id'=>$revenueType->id]);
    foreach ([
        ['receipts','receipt_account','merchant','consultation'],
        ['billing','receivable_account','unused','general'],
        ['billing','consultation_revenue_account','consultation','general'],
        ['billing','consultation_discount_account','discount','consultation'],
        ['laboratory','revenue_account','laboratory','general'],
    ] as [$group,$key,$account,$area]) {
        \App\Models\AccountingSetting::create(['setting_group'=>$group,'setting_key'=>$key,'service_area'=>$area,
            'account_id'=>$this->accounts[$account]->id,'is_active'=>true,'is_default'=>true]);
    }
    $expenseType = AccountType::create(['code'=>'EXP-DASH','name'=>'Expenses','category'=>'expense','normal_balance'=>'debit']);
    $this->accounts['expense'] = Account::create(['account_code'=>'E1','account_name'=>'Expense','account_type_id'=>$expenseType->id,'normal_balance'=>'debit','is_postable'=>true,'is_active'=>true]);
    ($this->journal)('2026-10-31', [['expense','2.00','0.00'],['merchant','0.00','2.00']]);
    $dashboard = app(\App\Services\AdministrationDashboardService::class);
    $financial = $dashboard->financials(2026,10);
    expect($financial['metrics']['Total Revenue'])->toBe(1000);
    expect($financial['metrics']['Total Expenses'])->toBe(200);
    expect($financial['metrics']['Net Profit / Loss'])->toBe(800);
    expect($financial['metrics']['Cash & Bank Balance'])->toBe(10800);
    expect($financial['metrics']['Accounts Payable'])->toBeNull();
    expect($financial['services']['Consultation'])->toBe(700);
    expect($financial['services']['Laboratory'])->toBe(300);
    expect($financial['series']['revenue'][9])->toBe(1000);
    expect($financial['series']['inflow'][9])->toBe(1000);
    expect($financial['series']['outflow'][9])->toBe(200);
    $gl = app(AccountingReportService::class)->generate('2026-10-01','2026-10-31');
    expect($financial['metrics']['Cash & Bank Balance'])->toBe(collect($gl['accounts'])->firstWhere('id',$this->accounts['merchant']->id)['closing']);
    ($this->journal)('2026-10-31', [['consultation','8.00','0.00'],['merchant','0.00','7.00'],['discount','0.00','1.00']]);
    expect($dashboard->financials(2026,10)['metrics']['Total Revenue'])->toBe(300);
    Permission::where('group_id',$this->group->id)->update(['can_view'=>false]);
    expect($dashboard->build($this->user,2026,10)['finance'])->toBeNull();
});

test('administration dashboard filters default dates and protects financial values', function () {
    $this->user->dashboards()->attach($this->dashboard->id,['is_default'=>true]);
    $response = $this->get(route('dashboards.administration'))->assertOk()->assertSee('October 2026')->assertSee('Financial Overview')
        ->assertSee('Current Totals')->assertSee('Recent Financial Transactions');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $directory = storage_path('app/dashboard-qa');
    if (!is_dir($directory)) mkdir($directory,0777,true);
    file_put_contents($directory.'/administration.html',$response->getContent());
    $this->get(route('dashboards.administration',['year'=>2025,'month'=>2]))->assertOk()->assertSee('February 2025')->assertSee('No Posted Data');
    $this->getJson(route('dashboards.administration',['month'=>13]))->assertUnprocessable();
    $this->get(route('dashboards.administration',['year'=>2026,'month'=>12]))
        ->assertRedirect(route('dashboards.administration',['year'=>2026,'month'=>10]));
    Permission::where('group_id',$this->group->id)->update(['can_view'=>false]);
    $this->get(route('dashboards.administration'))->assertOk()->assertDontSee('Recent Financial Transactions')->assertDontSee('REPORT-REF');
});

test('trial balance includes exact opening movement and closing balances for all posted sources', function () {
    $response = $this->getJson(route('accounting.reports.trial-balance', ['date_from' => '2026-10-01', 'date_to' => '2026-10-31']))->assertOk()->assertJsonPath('data.balanced', true);
    $data = $response->json('data');
    $merchant = collect($data['accounts'])->firstWhere('id', $this->accounts['merchant']->id);
    expect($merchant['opening'])->toBe(10000)->and($merchant['debit'])->toBe(1000)->and($merchant['closing'])->toBe(11000);
    expect($data['totals']['closing_debit'])->toBe(11100)->and($data['totals']['closing_credit'])->toBe(11100);
    expect($data['totals']['debit'])->toBe(1100)->and($data['totals']['credit'])->toBe(1100);
    expect(collect($data['accounts'])->firstWhere('id',$this->accounts['discount']->id)['debit'])->toBe(100);
});

test('general ledger filters an account and keeps chronological opening and running balances', function () {
    $data = $this->getJson(route('accounting.reports.general-ledger', ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', 'account_id' => $this->accounts['merchant']->id]))->assertOk()->assertJsonCount(1, 'data.accounts')->json('data');
    expect($data['accounts'][0]['entries'])->toHaveCount(2);
    expect(array_column($data['accounts'][0]['entries'], 'balance'))->toBe([10700,11000]);
    expect(array_column($data['accounts'][0]['entries'], 'source'))->toBe(['Consultation','Laboratory Receipt']);
    expect($data['accounts'][0]['entries'][0]['reference'])->toBe('REPORT-REF');
});

test('posted reversals affect balances and inactive ledger accounts retain their history', function () {
    $this->accounts['merchant']->update(['is_active' => false]);
    ($this->journal)('2026-10-24', [['consultation','8.00','0.00'],['merchant','0.00','7.00'],['discount','0.00','1.00']]);
    $data = app(AccountingReportService::class)->generate('2026-10-01','2026-10-31');
    expect($data['balanced'])->toBeTrue();
    expect(collect($data['accounts'])->firstWhere('id',$this->accounts['merchant']->id)['closing'])->toBe(10300);
    expect(collect($data['accounts'])->firstWhere('id',$this->accounts['discount']->id)['closing'])->toBe(0);
});

test('empty dates zero accounts date validation and permissions are handled', function () {
    $this->getJson(route('accounting.reports.trial-balance', ['date_from' => '2025-01-01', 'date_to' => '2025-12-31']))->assertOk()->assertJsonCount(0, 'data.accounts');
    $this->getJson(route('accounting.reports.trial-balance', ['date_from' => '2025-01-01', 'date_to' => '2025-12-31', 'show_zero' => 1]))->assertOk()->assertJsonCount(5, 'data.accounts');
    $this->getJson(route('accounting.reports.general-ledger', ['date_from' => '2026-10-31', 'date_to' => '2026-10-01']))->assertUnprocessable();
    $this->getJson(route('accounting.reports.general-ledger', ['account_id' => 99999]))->assertUnprocessable();
    Permission::query()->where('group_id',$this->group->id)->update(['can_view' => false]);
    foreach (['general-ledger','trial-balance'] as $kind) $this->getJson(route('accounting.reports.'.$kind))->assertForbidden();
});

test('professional report pages include print controls totals signatures and correct system names', function () {
    foreach (['general-ledger' => 'General Ledger', 'trial-balance' => 'Trial Balance'] as $kind => $title) {
        $this->get(route('accounting.reports.'.$kind, ['date_from'=>'2026-10-01','date_to'=>'2026-10-31']))->assertOk()->assertSee($title)->assertSee('Print Report')->assertSee('Dr. Sumait Hospital')->assertSee('Reviewed by')->assertSee('Approved by')->assertSee('Posted transactions only')->assertSee('Merchant 301090')->assertSee('@media print',false);
    }
    expect(AccountingReportService::money(9007199254740993))->toBe('90,071,992,547,409.93');
});

test('accounting report menu seeding is repeatable and keeps existing permission restrictions', function () {
    $this->seed(AccountingReportsMenuSeeder::class);
    $menu = Menu::where('name','Accounting Reports')->firstOrFail();
    expect($menu->submenus()->pluck('name')->all())->toBe(['General Ledger','Trial Balance']);
    expect($menu->dashboards()->where('dashboards.id',$this->dashboard->id)->exists())->toBeTrue();
    Permission::query()->where('group_id',$this->group->id)->update(['can_view'=>false]);
    $this->seed(AccountingReportsMenuSeeder::class);
    expect(Permission::query()->where('group_id',$this->group->id)->where('can_view',true)->exists())->toBeFalse();
});

test('decimal fractions remain exact and unbalanced postings are visibly reported', function () {
    ($this->journal)('2026-10-25', [['merchant','0.10','0.00'],['consultation','0.00','0.10']]);
    ($this->journal)('2026-10-25', [['merchant','0.20','0.00'],['consultation','0.00','0.20']]);
    $data = app(AccountingReportService::class)->generate('2026-10-25','2026-10-25');
    expect(collect($data['accounts'])->firstWhere('id',$this->accounts['merchant']->id)['debit'])->toBe(30);
    ($this->journal)('2026-10-26', [['merchant','1.00','0.00']]);
    $this->getJson(route('accounting.reports.trial-balance', ['date_from'=>'2026-10-01','date_to'=>'2026-10-31']))->assertOk()->assertJsonPath('data.balanced',false)->assertJsonPath('data.difference',100);
});

test('report menu inherits view access from journal viewers without granting posting or approval', function () {
    $group = Group::create(['name'=>'Report Accountant','is_active'=>true]);
    $submenu = Submenu::create(['menu_id'=>Menu::where('name','Accounting')->value('id'),'name'=>'Journal Management','route_name'=>'accounting.journals.index','is_active'=>true]);
    Permission::create(['group_id'=>$group->id,'submenu_id'=>$submenu->id,'can_view'=>true,'can_post'=>true]);
    $this->seed(AccountingReportsMenuSeeder::class);
    $permissions = Permission::where('group_id',$group->id)->whereHas('submenu',fn($query)=>$query->where('route_name','like','accounting.reports.%'))->get();
    expect($permissions)->toHaveCount(2);
    foreach ($permissions as $permission) expect($permission->can_view)->toBeTrue()->and($permission->can_post)->toBeFalse()->and($permission->can_approve)->toBeFalse();
});

test('the end date is inclusive and trial balance cannot be narrowed to an unbalanced account subset', function () {
    $params = ['date_from'=>'2026-10-23','date_to'=>'2026-10-23','account_id'=>$this->accounts['merchant']->id];
    $this->getJson(route('accounting.reports.general-ledger',$params))->assertOk()->assertJsonCount(2,'data.accounts.0.entries');
    $this->getJson(route('accounting.reports.trial-balance',$params))->assertOk()->assertJsonPath('data.balanced',true)->assertJsonCount(4,'data.accounts');
});

// Temporary report preview fixture; removed after visual inspection.
test('export accounting report previews', function () {
    foreach (['general-ledger','trial-balance'] as $kind) {
        $html = $this->get(route('accounting.reports.'.$kind,['date_from'=>'2026-10-01','date_to'=>'2026-10-31']))->assertOk()->getContent();
        file_put_contents(storage_path('app/report-preview-'.$kind.'.html'),$html);
    }
});

test('trial balance prints opening period and closing amounts in separate debit credit columns', function () {
    $journalCount = JournalEntry::count();
    $lineCount = DB::table('journal_entry_lines')->count();
    $response = $this->get(route('accounting.reports.trial-balance', ['date_from' => '2026-10-01', 'date_to' => '2026-10-31']))->assertOk()
        ->assertSee('Opening Balance')->assertSee('Period Activity')->assertSee('Closing Balance')
        ->assertSee('Before 01 Oct 2026')->assertSee('As at 31 Oct 2026')->assertSee('A4 landscape');
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $cells = fn ($code) => array_map(fn ($node) => trim($node->textContent), iterator_to_array($xpath->query('//table[@aria-label="Trial Balance"]/tbody/tr[@data-account-code="'.$code.'"]/td')));
    expect($cells('A0'))->toBe(['A0', 'Merchant 301090', '100.00', '0.00', '10.00', '0.00', '110.00', '0.00'])
        ->and($cells('A2'))->toBe(['A2', 'Consultation Revenue', '0.00', '100.00', '0.00', '8.00', '0.00', '108.00']);
    $totals = array_map(fn ($node) => trim($node->textContent), iterator_to_array($xpath->query('//table[@aria-label="Trial Balance"]/tfoot/tr/th')));
    expect($totals)->toBe(['Totals (USD)', '100.00', '100.00', '11.00', '11.00', '111.00', '111.00'])
        ->and(JournalEntry::count())->toBe($journalCount)->and(DB::table('journal_entry_lines')->count())->toBe($lineCount);
});

test('trial balance defaults to the selected end date month and preserves explicit date ranges', function () {
    $this->get(route('accounting.reports.trial-balance'))->assertOk()->assertViewHas('from', '2026-10-01')->assertViewHas('to', '2026-10-23');
    $this->get(route('accounting.reports.trial-balance', ['date_to' => '2026-09-30']))->assertOk()->assertViewHas('from', '2026-09-01');
    $this->get(route('accounting.reports.trial-balance', ['date_from' => '2026-09-15', 'date_to' => '2026-10-10']))->assertOk()->assertViewHas('from', '2026-09-15');
    $this->get(route('accounting.reports.general-ledger'))->assertOk()->assertViewHas('from', '2026-01-01')->assertSee('A4 portrait');
});

test('a period without activity retains prior balances with zero period debit and credit', function () {
    $data = $this->getJson(route('accounting.reports.trial-balance', ['date_from' => '2026-10-24', 'date_to' => '2026-10-31']))->assertOk()->json('data');
    $merchant = collect($data['accounts'])->firstWhere('id', $this->accounts['merchant']->id);
    expect($merchant['opening'])->toBe(11000)->and($merchant['debit'])->toBe(0)->and($merchant['credit'])->toBe(0)->and($merchant['closing'])->toBe(11000)
        ->and($data['totals']['debit'])->toBe(0)->and($data['totals']['credit'])->toBe(0);
    foreach ($data['accounts'] as $account) {
        expect($account['closing'])->toBe($account['opening'] + $account['debit'] - $account['credit']);
    }
});

test('opening and period imbalances stay visible even when their errors offset in the closing balance', function () {
    ($this->journal)('2026-09-29', [['merchant', '1.00', '0.00']]);
    ($this->journal)('2026-10-25', [['merchant', '0.00', '1.00']]);
    $params = ['date_from' => '2026-10-01', 'date_to' => '2026-10-31'];
    $data = $this->getJson(route('accounting.reports.trial-balance', $params))->assertOk()->json('data');
    expect($data['checks']['opening'])->toBe(['balanced' => false, 'difference' => 100])
        ->and($data['checks']['period'])->toBe(['balanced' => false, 'difference' => -100])
        ->and($data['checks']['closing'])->toBe(['balanced' => true, 'difference' => 0]);
    $this->get(route('accounting.reports.trial-balance', $params))->assertOk()->assertSee('Out of balance — difference: 1.00 USD. Review posted journal entries.');
});
