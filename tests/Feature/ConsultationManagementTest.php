<?php

use App\Models\Consultation;
use App\Models\ConsultationPolicy;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Submenu;
use App\Models\User;

use Database\Seeders\ConsultationPolicyMenuSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.timezone' => 'Africa/Nairobi']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS', fn ($separator, ...$parts) => implode($separator, array_filter($parts, fn ($part) => $part !== null)));
    foreach (glob(database_path('migrations/2026_10_2[12]_*.php')) as $path) {
        (require $path)->up();
    }
    foreach (glob(database_path('migrations/2026_10_23_*.php')) as $path) {
        (require $path)->up();
    }
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-28 10:00:00', 'Africa/Nairobi'));
    $this->group = Group::query()->create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->menu = Menu::query()->create(['name' => 'Patients', 'is_active' => true]);
    Menu::query()->create(['name' => 'Management', 'is_active' => true]);
    $patientMenu = Submenu::query()->create(['menu_id' => $this->menu->id, 'name' => 'Patient Registration', 'route_name' => 'patients.index', 'is_active' => true]);
    Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $patientMenu->id, 'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_approve' => true]);
    $this->seed(ConsultationPolicyMenuSeeder::class);
    $journalMenu = Submenu::query()->create(['menu_id' => $this->menu->id, 'name' => 'Journals', 'route_name' => 'accounting.journals.index', 'is_active' => true]);
    Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $journalMenu->id, 'can_view' => true, 'can_post' => true]);
    $this->user = User::query()->create(['username' => 'consultation-test', 'password' => 'test-password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    $this->actingAs($this->user);
    $this->department = Department::query()->create(['name' => 'Test Consultation', 'code' => 'TEST-C', 'department_type' => 'clinical', 'has_consultation' => true, 'is_active' => true]);
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Test'] : ['name' => 'Test', 'code' => 'TEST']);
    }
    $doctors = [];
    foreach (['5.00', '8.00', '0.00'] as $index => $fee) {
        $employee = Employee::query()->create([
            'employee_no' => 'TEST-' . ($index + 1), 'first_name' => 'Test Doctor ' . ($index + 1),
            'sex' => 'female', 'phone' => '000000000', 'employment_status' => 'active',
            'department_id' => $this->department->id, 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1,
        ]);
        $doctors[] = Doctor::query()->create(['employee_id' => $employee->id, 'consultation_fee' => $fee, 'is_active' => true]);
    }
    [$this->doctor, $this->otherDoctor, $this->freeDoctor] = $doctors;
    $this->patient = Patient::query()->create(['uhid' => 'DSH202600001', 'first_name' => 'Test', 'last_name' => 'Patient', 'date_of_birth' => '1990-01-01', 'gender' => 'female', 'mobile_number' => '000000000', 'is_active' => true]);
    $this->policy = ConsultationPolicy::query()->create([
        'name' => 'Test policy', 'follow_up_days' => 7, 'same_doctor_required' => true, 'same_department_required' => true,
        'allow_expired_follow_up' => false, 'expired_follow_up_requires_approval' => true,
        'require_expired_follow_up_reason' => true, 'effective_from' => '2026-10-01', 'is_active' => true,
    ]);
    $this->original = Consultation::query()->create([
        'consultation_no' => 'CON202600001', 'patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id,
        'consultation_date' => '2026-10-23 09:00:00', 'visit_type' => 'first_visit', 'consultation_fee' => '5.00',
        'discount_amount' => '0.00', 'status' => 'completed', 'registered_by' => $this->user->id,
    ]);
    $this->payload = [
        'patient_id' => $this->patient->id, 'doctor_id' => $this->doctor->id, 'department_id' => $this->department->id,
        'consultation_date' => '2026-10-28T10:00', 'visit_type' => 'follow_up', 'discount_amount' => '0.00', 'payment_mode' => 'due', 'paid_amount' => '0.00',
    ];
});


function configureConsultationAccounting(): array
{
    $type = \App\Models\AccountType::query()->create(['name' => 'Consultation Test', 'code' => 'CONS', 'category' => 'asset', 'normal_balance' => 'debit']);
    $accounts = [];
    foreach (['receivable_account', 'consultation_revenue_account', 'receipt_account', 'consultation_discount_account'] as $index => $key) {
        $accounts[$key] = \App\Models\Account::query()->create([
            'account_code' => 'CONS-'.$index, 'account_name' => $key, 'account_type_id' => $type->id,
            'normal_balance' => $index === 1 ? 'credit' : 'debit', 'is_active' => true, 'is_postable' => true,
            'allow_manual_posting' => false, 'is_control_account' => $index === 0, 'is_contra' => $index === 3,
        ]);
        \App\Models\AccountingSetting::query()->create([
            'setting_group' => $index === 2 ? 'receipts' : 'billing', 'setting_key' => $key,
            'service_area' => in_array($index, [2, 3], true) ? 'consultation' : 'general',
            'account_id' => $accounts[$key]->id, 'is_default' => true, 'is_active' => true,
        ]);
    }
    \App\Models\Currency::query()->create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
    $year = \App\Models\FiscalYear::query()->create(['code' => '2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    $period = \App\Models\AccountingPeriod::query()->create(['fiscal_year_id' => $year->id, 'period_number' => 10, 'code' => '2026-10', 'name' => 'October', 'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'status' => 'open']);
    return [...$accounts, 'year' => $year, 'period' => $period];
}

function firstVisitPayload(array $data): array
{
    return [...$data, 'visit_type' => 'first_visit'];
}

test('consultation is a patient action with department and employee doctor lists and no standalone directory', function () {
    $this->get(route('consultations.create', ['patient_id' => $this->patient->id]))
        ->assertOk()->assertSee('Test Patient')->assertSee('All consultation departments')->assertSee('TEST-1')->assertSee('Test Consultation')
        ->assertSee('Visit & Follow-Up Policy', false)->assertDontSee('Choose a consultation doctor')->assertDontSee('Consultation Directory');
    $this->get(route('patients.index'))->assertOk()->assertSee(json_encode(route('consultations.create')), false);
    $this->get('/consultations')->assertNotFound();
    expect(\Illuminate\Support\Facades\Route::has('consultations.index'))->toBeFalse();
    expect(Submenu::query()->where('route_name', 'consultations.index')->exists())->toBeFalse();
});

test('only active employee doctors in enabled consultation departments are listed', function () {
    $this->doctor->employee->update(['employment_status' => 'suspended']);
    $this->otherDoctor->update(['is_active' => false]);
    $this->get(route('consultations.create', ['patient_id' => $this->patient->id]))->assertOk()->assertDontSee('TEST-1')->assertDontSee('TEST-2')->assertSee('TEST-3');
    $this->department->update(['has_consultation' => false]);
    $this->get(route('consultations.create', ['patient_id' => $this->patient->id]))->assertOk()->assertDontSee('TEST-3');
    $this->postJson(route('consultations.quote'), $this->payload)->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
});

test('missing inactive patients and mismatched department doctors are rejected', function () {
    $this->getJson(route('consultations.create'))->assertUnprocessable();
    $this->postJson(route('consultations.store'), [...$this->payload, 'patient_id' => 99999])->assertUnprocessable();
    $other = Department::query()->create(['name' => 'Other', 'code' => 'OTHER', 'department_type' => 'clinical', 'has_consultation' => true, 'is_active' => true]);
    $this->postJson(route('consultations.quote'), [...$this->payload, 'department_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('department_id');
    $this->patient->update(['is_active' => false]);
    $this->getJson(route('consultations.create', ['patient_id' => $this->patient->id]))->assertUnprocessable();
});

test('no department selection allows an eligible doctor and returns the applied visit policy', function () {
    $this->postJson(route('consultations.quote'), [...$this->payload, 'department_id' => null])->assertOk()
        ->assertJsonPath('data.doctor.employee_no', 'TEST-1')->assertJsonPath('data.policy.follow_up_days', 7)
        ->assertJsonPath('data.policy.same_doctor_required', true)->assertJsonPath('data.follow_up.eligible', true);
});

test('eligible follow ups save free without accounting setup and ignore forged financial fields', function () {
    $this->postJson(route('consultations.store'), [...$this->payload, 'consultation_fee' => '100.00', 'status' => 'completed', 'registered_by' => 999, 'payment_status' => 'paid'])->assertCreated()->assertJsonCount(0, 'journals');
    $saved = Consultation::query()->latest('id')->firstOrFail();
    expect($saved->consultation_fee)->toBe('0.00')->and($saved->discount_amount)->toBe('0.00')->and($saved->status)->toBe('waiting')->and($saved->registered_by)->toBe($this->user->id);
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
});

test('follow ups enforce original completed visit doctor department and expiry policy', function () {
    $this->postJson(route('consultations.quote'), [...$this->payload, 'doctor_id' => $this->otherDoctor->id])->assertJsonPath('data.can_register', false);
    $this->policy->update(['same_doctor_required' => false]);
    $this->postJson(route('consultations.quote'), [...$this->payload, 'doctor_id' => $this->otherDoctor->id])->assertJsonPath('data.can_register', true);
    $this->postJson(route('consultations.store'), [...$this->payload, 'consultation_date' => '2026-10-31T00:00'])->assertUnprocessable();
    $this->original->update(['status' => 'waiting']);
    $this->postJson(route('consultations.quote'), $this->payload)->assertJsonPath('data.can_register', false);
});

test('expired follow up exceptions never accept a forged approval', function () {
    $this->policy->update(['allow_expired_follow_up' => true]);
    $data = [...$this->payload, 'consultation_date' => '2026-11-01T10:00', 'approval_granted' => true];
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('visit_type');
    $this->policy->update(['require_expired_follow_up_reason' => false]);
    $this->postJson(route('consultations.quote'), $data)->assertJsonPath('data.follow_up.status', 'approval_required')->assertJsonPath('data.can_register', false);
});

test('free first visits create no journals and full discounts are rejected', function () {
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'doctor_id' => $this->freeDoctor->id])->assertCreated();
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'discount_amount' => '5.00'])->assertUnprocessable()->assertJsonValidationErrors('discount_amount');
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
    expect(Consultation::query()->latest('id')->first()->discount_approved_by)->toBeNull();
});

test('discount approval and precision are enforced on the server', function () {
    foreach (['-1', '1.001', '10000000000.00', 'NaN', '6.00'] as $discount) {
        $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'discount_amount' => $discount])->assertUnprocessable();
    }
    Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_approve' => false]);
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'discount_amount' => '5.00'])->assertForbidden();
    $this->postJson(route('consultations.store'), [...$this->payload, 'discount_amount' => '1.00'])->assertUnprocessable();
});

test('missing mappings block charged registration with no consultation or journal saved', function () {
    $this->postJson(route('consultations.quote'), firstVisitPayload($this->payload))->assertOk()->assertJsonPath('data.final_charge', '5.00')->assertJsonPath('data.can_register', false);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertUnprocessable()->assertJsonValidationErrors('payment');
    expect(Consultation::query()->count())->toBe(1);
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
});

test('on account first visits post balanced receivable and revenue using configured control accounts', function () {
    $setup = configureConsultationAccounting();
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertCreated()->assertJsonCount(1, 'journals')->assertJsonPath('journals.0.status', 'posted');
    $entry = \App\Models\JournalEntry::query()->with('lines')->firstOrFail();
    expect($entry->source_type)->toBe('consultation')->and($entry->total_debit)->toBe('5.00')->and($entry->total_credit)->toBe('5.00');
    expect($entry->lines[0]->account_id)->toBe($setup['receivable_account']->id)->and($entry->lines[0]->debit)->toBe('5.00');
    expect($entry->lines[1]->account_id)->toBe($setup['consultation_revenue_account']->id)->and($entry->lines[1]->credit)->toBe('5.00');
    expect(\App\Models\AccountingAuditLog::query()->where('action', 'posted')->count())->toBe(1);
});

test('full and partial receipts post charge and receipt atomically with correct remaining balance', function () {
    $setup = configureConsultationAccounting();
    $data = [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '2.25', 'receipt_account_id' => $setup['receipt_account']->id];
    $this->postJson(route('consultations.quote'), $data)->assertJsonPath('data.payment.remaining_amount', '2.75');
    $this->postJson(route('consultations.store'), $data)->assertCreated()->assertJsonCount(2, 'journals');
    $receipt = \App\Models\JournalEntry::query()->where('source_type', 'consultation_receipt')->with('lines')->firstOrFail();
    expect($receipt->total_debit)->toBe('2.25')->and($receipt->lines[0]->account_id)->toBe($setup['receipt_account']->id)->and($receipt->lines[1]->account_id)->toBe($setup['receivable_account']->id);
    $this->postJson(route('consultations.store'), [...$data, 'doctor_id' => $this->otherDoctor->id, 'paid_amount' => '8.00'])->assertCreated()->assertJsonCount(2, 'journals');
    expect(\App\Models\JournalEntry::query()->distinct()->count('journal_number'))->toBe(4);
});

test('transaction summary shows posted collections and receivables without mixing shared cash collections', function () {
    $setup = configureConsultationAccounting();
    \App\Models\AccountingSetting::query()->create([
        'setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'laboratory',
        'account_id' => $setup['receipt_account']->id, 'is_default' => true, 'is_active' => true,
    ]);
    $response = $this->postJson(route('consultations.store'), [
        ...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '2.25',
    ])->assertCreated();
    $this->get($response->json('redirect'))->assertOk()->assertSee('Collection: Consultation')
        ->assertSee('Partially collected')->assertSee('Payment receipt')->assertSee('2.25')->assertSee('2.75');
    $response = $this->postJson(route('consultations.store'), [
        ...firstVisitPayload($this->payload), 'doctor_id' => $this->otherDoctor->id,
    ])->assertCreated();
    $this->get($response->json('redirect'))->assertOk()->assertSee('Unpaid')->assertSee('8.00')->assertDontSee('Payment receipt');
    Permission::query()->where('group_id', $this->group->id)->update(['can_view' => false]);
    $this->get($response->json('redirect'))->assertForbidden();
});

test('receivables list identifies unpaid patients and exact partial balances and excludes settled or unposted visits', function () {
    configureConsultationAccounting();
    $partial = $this->postJson(route('consultations.store'), [
        ...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '2.25',
    ])->assertCreated();
    $due = $this->postJson(route('consultations.store'), [
        ...firstVisitPayload($this->payload), 'doctor_id' => $this->otherDoctor->id,
    ])->assertCreated();
    $this->get(route('consultations.receivables'))->assertOk()->assertSee('Test Patient')
        ->assertSee('DSH202600001')->assertSee('2.75')->assertSee('8.00')->assertSee('Partially collected')
        ->assertSee('Unpaid')->assertDontSee($this->original->consultation_no)
        ->assertViewHas('consultations', fn ($rows) => $rows->total() === 2);
    $this->get(route('consultations.receivables', ['search' => $due->json('consultation_no')]))->assertOk()
        ->assertViewHas('consultations', fn ($rows) => $rows->total() === 1 && $rows->first()->amount_due === '8.00');
    $this->get(route('consultations.receivables', ['search' => 'DSH202600001']))->assertOk()
        ->assertViewHas('consultations', fn ($rows) => $rows->total() === 2);
    $this->get(route('consultations.receivables', ['search' => 'missing-patient']))->assertOk()
        ->assertSee('No outstanding consultation balances found.');
    $receipt = \App\Models\JournalEntry::query()->where('source_type', 'consultation_receipt')
        ->where('source_id', $partial->json('consultation_id'))->firstOrFail();
    $receipt->update(['total_debit' => '5.00', 'total_credit' => '5.00']);
    $this->get(route('consultations.receivables'))->assertOk()
        ->assertViewHas('consultations', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $due->json('consultation_id'));
    Permission::query()->where('group_id', $this->group->id)->update(['can_view' => false]);
    $this->get(route('consultations.receivables'))->assertForbidden();
});

test('overpayments negative receipts non mapped accounts and payment on free follow ups are blocked', function () {
    configureConsultationAccounting();
    foreach ([['paid_amount' => '5.01'], ['paid_amount' => '-1.00'], ['paid_amount' => '0.00'], ['paid_amount' => '1.00', 'receipt_account_id' => 99999]] as $invalid) {
        $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', ...$invalid])->assertUnprocessable();
    }
    $this->postJson(route('consultations.store'), [...$this->payload, 'payment_mode' => 'receipt', 'paid_amount' => '1.00'])->assertUnprocessable();
    expect(Consultation::query()->count())->toBe(1);
});

test('closed periods inactive currency and unavailable account mappings prevent any financial writes', function () {
    $setup = configureConsultationAccounting();
    $setup['period']->update(['status' => 'closed']);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertUnprocessable();
    $setup['period']->update(['status' => 'open']);
    $setup['year']->update(['is_current' => false]);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertUnprocessable();
    $setup['year']->update(['is_current' => true]);
    \App\Models\Currency::query()->update(['is_active' => false]);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertUnprocessable();
    \App\Models\Currency::query()->update(['is_active' => true]);
    $setup['receivable_account']->update(['is_active' => false]);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertUnprocessable();
    expect(Consultation::query()->count())->toBe(1);
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
});

test('posted transactions require accounting posting permission while free visits do not', function () {
    configureConsultationAccounting();
    Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'accounting.journals.index'))->update(['can_post' => false]);
    $this->postJson(route('consultations.quote'), firstVisitPayload($this->payload))->assertJsonPath('data.can_register', false);
    $this->postJson(route('consultations.store'), firstVisitPayload($this->payload))->assertForbidden();
    $this->postJson(route('consultations.store'), $this->payload)->assertCreated();
});

test('failed receipt posting rolls back the consultation charge receipt sequence and audit together', function () {
    configureConsultationAccounting();
    DB::listen(function ($query) {
        if (str_starts_with(strtolower($query->sql), 'insert into "journal_entries"') && in_array('consultation_receipt', $query->bindings, true)) {
            throw new RuntimeException('Private receipt failure');
        }
    });
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00'])->assertStatus(500)->assertDontSee('Private receipt failure');
    expect(Consultation::query()->count())->toBe(1);
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
    expect(\App\Models\JournalSequence::query()->count())->toBe(0);
    expect(\App\Models\AccountingAuditLog::query()->count())->toBe(0);
});

test('duplicate registration never posts a second charge or receipt', function () {
    configureConsultationAccounting();
    $data = [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00'];
    $this->postJson(route('consultations.store'), $data)->assertCreated();
    $this->postJson(route('consultations.store'), $data)->assertConflict();
    expect(\App\Models\JournalEntry::query()->count())->toBe(2);
    expect(Consultation::query()->count())->toBe(2);
});

test('patient permissions protect every consultation action without a separate menu grant', function () {
    Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_create' => false]);
    $this->getJson(route('consultations.create', ['patient_id' => $this->patient->id]))->assertForbidden();
    $this->postJson(route('consultations.quote'), $this->payload)->assertForbidden();
    $this->postJson(route('consultations.store'), $this->payload)->assertForbidden();
});

test('menu cleanup removes only the separate consultation menu and retains patient access and history', function () {
    $old = Submenu::query()->create(['menu_id' => $this->menu->id, 'route_name' => 'consultations.index', 'name' => 'OPD Consultations', 'is_active' => true]);
    Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $old->id, 'can_view' => true]);
    (require database_path('migrations/2026_10_23_130100_remove_separate_consultations_menu.php'))->up();
    expect(Submenu::query()->whereKey($old->id)->exists())->toBeFalse();
    expect(Permission::query()->where('submenu_id', $old->id)->exists())->toBeFalse();
    $this->get(route('patients.index'))->assertOk();
    expect(Consultation::query()->count())->toBe(1);
});

test('approved discounts post separately with exact cents and operational journals reject manual edits', function () {
    $setup = configureConsultationAccounting();
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'discount_amount' => '0.01', 'approve_discount' => true, 'discount_reason' => 'Authorized concession', 'discount_approved_by' => 999, 'payment_mode' => 'receipt', 'paid_amount' => '4.99'])->assertCreated();
    $entry = \App\Models\JournalEntry::query()->where('source_type', 'consultation')->firstOrFail();
    expect($entry->total_debit)->toBe('5.00')->and($entry->total_credit)->toBe('5.00');
    expect($entry->lines()->where('account_id', $setup['receivable_account']->id)->firstOrFail()->debit)->toBe('4.99');
    expect($entry->lines()->where('account_id', $setup['consultation_discount_account']->id)->firstOrFail()->debit)->toBe('0.01');
    expect(fn () => app(\App\Services\Accounting\JournalWorkflowService::class)->submit($entry, $this->user->id))->toThrow(DomainException::class, 'operational module');
    $saved = Consultation::query()->latest('id')->firstOrFail();
    expect($saved->discount_approved_by)->toBe($this->user->id)->and($saved->discount_approved_at)->not->toBeNull()->and($saved->discount_reason)->toBe('Authorized concession');
    expect(\App\Models\AccountingAuditLog::query()->where('action', 'discount_approved')->count())->toBe(1);
    $this->doctor->update(['consultation_fee' => '20.00']);
    expect($saved->fresh()->consultation_fee)->toBe('5.00')->and($entry->fresh()->total_debit)->toBe('5.00');
});

test('receipt account must stay active postable and mapped and cannot equal a billing account', function () {
    $setup = configureConsultationAccounting();
    $data = [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00'];
    $setup['receipt_account']->update(['is_postable' => false]);
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable();
    $setup['receipt_account']->update(['is_postable' => true]);
    \App\Models\AccountingSetting::query()->mapping('receipts', 'receipt_account')->update(['account_id' => $setup['receivable_account']->id]);
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable();
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
});

test('consultation payment options use configured receipt accounts and preselect the default', function () {
    $setup = configureConsultationAccounting();
    $setup['receipt_account']->update(['account_code' => '110104', 'account_name' => 'Merchant 301090']);
    $second = $setup['receipt_account']->replicate();
    $second->account_code = '110101'; $second->account_name = 'Pharmacy Merchant 3010991'; $second->save();
    \App\Models\AccountingSetting::query()->create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'consultation', 'account_id' => $second->id, 'is_default' => false, 'is_active' => true]);
    $this->get(route('consultations.create', ['patient_id' => $this->patient->id]))->assertOk()
        ->assertSee('Payment option')->assertSee('110104 - Merchant 301090')->assertSee('110101 - Pharmacy Merchant 3010991')
        ->assertSee('value="'.$setup['receipt_account']->id.'" selected', false)
        ->assertDontSee('id="paymentMode"', false)->assertSee('part of the charge for partial payment')->assertSee('id="paymentStatus"', false)->assertDontSee('Use configured default receipt account');
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00', 'receipt_account_id' => $second->id])->assertCreated();
    $receipt = \App\Models\JournalEntry::query()->where('source_type', 'consultation_receipt')->firstOrFail();
    expect($receipt->lines()->firstOrFail()->account_id)->toBe($second->id);
});

test('zero fees skip all accounting transactions even with configured accounts and closed periods', function () {
    $setup = configureConsultationAccounting();
    $setup['period']->update(['status' => 'closed']);
    Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'accounting.journals.index'))->update(['can_post' => false]);
    foreach ([$this->payload, [...firstVisitPayload($this->payload), 'doctor_id' => $this->freeDoctor->id]] as $data) {
        $this->postJson(route('consultations.store'), [...$data, 'payment_mode' => 'receipt', 'paid_amount' => '0.00', 'receipt_account_id' => null])->assertCreated()->assertJsonCount(0, 'journals');
    }
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
    expect(\App\Models\JournalEntryLine::query()->count())->toBe(0);
    expect(\App\Models\JournalSequence::query()->count())->toBe(0);
    expect(\App\Models\AccountingAuditLog::query()->count())->toBe(0);
});

test('consultations exclude pharmacy and general receipt mappings and reject forged selections', function () {
    $setup = configureConsultationAccounting();
    $mapping = \App\Models\AccountingSetting::query()->mapping('receipts', 'receipt_account')->firstOrFail();
    $setup['receipt_account']->update(['account_name' => 'Pharmacy Only Merchant']);
    $mapping->update(['service_area' => 'pharmacy']);
    $this->get(route('consultations.create', ['patient_id' => $this->patient->id]))->assertOk()->assertDontSee('Pharmacy Only Merchant');
    $data = [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00', 'receipt_account_id' => $setup['receipt_account']->id];
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable();
    $mapping->update(['service_area' => 'general']);
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable();
    $mapping->update(['service_area' => 'consultation']);
    $this->postJson(route('consultations.store'), $data)->assertCreated();
});

test('account settings keep service defaults independent and allow explicitly shared accounts', function () {
    $setup = configureConsultationAccounting();
    $menu = Submenu::query()->create(['menu_id' => $this->menu->id, 'route_name' => 'accounting.settings.index', 'name' => 'Account Settings', 'is_active' => true]);
    Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $menu->id, 'can_view' => true, 'can_create' => true, 'can_edit' => true]);
    $data = ['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'pharmacy', 'account_id' => $setup['receipt_account']->id, 'is_default' => true, 'is_active' => true];
    $this->postJson(route('accounting.settings.store'), $data)->assertCreated();
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'consultation'))->toBe($setup['receipt_account']->id);
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'pharmacy'))->toBe($setup['receipt_account']->id);
    $this->postJson(route('accounting.settings.store'), $data)->assertUnprocessable();
    $this->postJson(route('accounting.settings.store'), [...$data, 'service_area' => 'unknown'])->assertUnprocessable();
    $this->getJson(route('accounting.settings.index', ['service_area' => 'pharmacy']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.service_area_label', 'Pharmacy');
    $this->get(route('accounting.settings.index'))->assertOk()->assertSee('Service Area');
    $other = $setup['receipt_account']->replicate(); $other->account_code = 'OTHER-CONS'; $other->save();
    $this->postJson(route('accounting.settings.store'), [...$data, 'service_area' => 'consultation', 'account_id' => $other->id])->assertCreated();
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'consultation'))->toBe($other->id);
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'pharmacy'))->toBe($setup['receipt_account']->id);
    $mapping = \App\Models\AccountingSetting::query()->where('service_area', 'pharmacy')->firstOrFail();
    $this->putJson(route('accounting.settings.update', $mapping), [...$data, 'service_area' => 'laboratory'])->assertOk();
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'pharmacy'))->toBeNull();
    expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, 'laboratory'))->toBe($setup['receipt_account']->id);
});

test('discounts require explicit authorized approval reason and an eligible discount mapping', function () {
    $setup = configureConsultationAccounting();
    $data = [...firstVisitPayload($this->payload), 'discount_amount' => '1.00', 'payment_mode' => 'receipt', 'paid_amount' => '4.00'];
    $this->postJson(route('consultations.store'), $data)->assertUnprocessable()->assertJsonValidationErrors('approve_discount');
    $this->postJson(route('consultations.store'), [...$data, 'approve_discount' => true])->assertUnprocessable()->assertJsonValidationErrors('discount_reason');
    $approved = [...$data, 'approve_discount' => true, 'discount_reason' => 'Approved patient concession'];
    $setup['consultation_discount_account']->update(['is_active' => false]);
    $this->postJson(route('consultations.store'), $approved)->assertUnprocessable()->assertJsonValidationErrors('payment');
    expect(\App\Models\JournalEntry::query()->count())->toBe(0);
    $setup['consultation_discount_account']->update(['is_active' => true]);
    $this->postJson(route('consultations.store'), $approved)->assertCreated();
});

test('discount must leave at least one cent payable and cannot apply to a zero fee', function () {
    configureConsultationAccounting();
    $approved = [...firstVisitPayload($this->payload), 'approve_discount' => true, 'discount_reason' => 'Approved concession'];
    foreach (['5.00', '5.01'] as $discount) {
        $this->postJson(route('consultations.quote'), [...$approved, 'discount_amount' => $discount])->assertUnprocessable()->assertJsonValidationErrors('discount_amount');
    }
    $this->postJson(route('consultations.store'), [...$approved, 'discount_amount' => '4.99', 'payment_mode' => 'receipt', 'paid_amount' => '0.01'])->assertCreated();
    $this->postJson(route('consultations.store'), [...$approved, 'doctor_id' => $this->freeDoctor->id, 'discount_amount' => '0.01'])->assertUnprocessable();
});

test('billing defaults use the existing hospital chart and preserve configured choices on repeat runs', function () {
    $setup = configureConsultationAccounting();
    foreach (['receivable_account' => ['110201', 'Patient Accounts Receivable'], 'consultation_revenue_account' => ['410101', 'Consultation Revenue'], 'consultation_discount_account' => ['440102', 'Discounts and Revenue Adjustments']] as $key => [$code, $name]) {
        $setup[$key]->update(['account_code' => $code, 'account_name' => $name]);
    }
    \App\Models\AccountingSetting::query()->where('setting_group', 'billing')->delete();
    $this->seed(\Database\Seeders\ConsultationBillingAccountSeeder::class);
    $this->seed(\Database\Seeders\ConsultationBillingAccountSeeder::class);
    expect(\App\Models\AccountingSetting::query()->where('setting_group', 'billing')->count())->toBe(3);
    expect(\App\Models\AccountingSetting::resolveAccountId('billing', 'consultation_discount_account'))->toBe(\App\Models\Account::where('account_code', '440201')->value('id'));
    \App\Models\AccountingSetting::query()->mapping('billing', 'consultation_discount_account')->update(['account_id' => $setup['receipt_account']->id]);
    expect(fn () => $this->seed(\Database\Seeders\ConsultationBillingAccountSeeder::class))->toThrow(DomainException::class);
    expect(\App\Models\AccountingSetting::resolveAccountId('billing', 'consultation_discount_account'))->toBe($setup['receipt_account']->id);
});

test('consultation and laboratory share Merchant 301090 with separate service mappings and a single ledger account', function () {
    $setup = configureConsultationAccounting();
    $setup['receipt_account']->update(['account_code' => '110104', 'account_name' => 'Merchant 301090']);
    $this->seed(\Database\Seeders\SharedMerchantReceiptSeeder::class);
    $this->seed(\Database\Seeders\SharedMerchantReceiptSeeder::class);
    $mappings = \App\Models\AccountingSetting::query()->mapping('receipts', 'receipt_account')->whereIn('service_area', ['consultation', 'laboratory'])->get();
    expect($mappings)->toHaveCount(2);
    expect($mappings->pluck('account_id')->unique()->all())->toBe([$setup['receipt_account']->id]);
    foreach (['consultation', 'laboratory'] as $area) {
        expect(\App\Models\AccountingSetting::resolveAccountId('receipts', 'receipt_account', null, $area))->toBe($setup['receipt_account']->id);
    }
    $this->postJson(route('consultations.store'), [...firstVisitPayload($this->payload), 'payment_mode' => 'receipt', 'paid_amount' => '5.00'])->assertCreated();
    $receipt = \App\Models\JournalEntry::query()->where('source_type', 'consultation_receipt')->firstOrFail();
    expect($receipt->lines()->first()->account_id)->toBe($setup['receipt_account']->id);
    expect($receipt->source_id)->toBe((string) Consultation::query()->latest('id')->first()->id);
});


test('service discounts have separate contra revenue accounts and preserve historical postings', function () {
    $setup = configureConsultationAccounting();
    $general = $setup['consultation_discount_account'];
    $general->update(['account_code' => '440102', 'account_name' => 'Discounts and Revenue Adjustments']);
    $approved = [...firstVisitPayload($this->payload), 'approve_discount' => true, 'discount_reason' => 'Authorized concession', 'discount_amount' => '1.00', 'payment_mode' => 'receipt', 'paid_amount' => '4.00'];
    $this->postJson(route('consultations.store'), $approved)->assertCreated();
    $oldLine = \App\Models\JournalEntryLine::where('account_id', $general->id)->firstOrFail();
    $this->seed(\Database\Seeders\ServiceDiscountAccountSeeder::class);
    $this->seed(\Database\Seeders\ServiceDiscountAccountSeeder::class);
    $ids = [];
    foreach ([['billing','consultation_discount_account','consultation'], ['laboratory','discount_account','laboratory'], ['pharmacy','discount_account','pharmacy'], ['radiology','discount_account','radiology'], ['general','discount_account','general']] as [$group,$key,$area]) {
        $id = \App\Models\AccountingSetting::resolveAccountId($group, $key);
        $ids[] = $id;
        $account = \App\Models\Account::findOrFail($id);
        expect($account->is_contra)->toBeTrue()->and($account->normal_balance)->toBe('debit');
        expect(\App\Models\AccountingSetting::query()->mapping($group,$key)->where('service_area',$area)->where('is_default',true)->count())->toBe(1);
    }
    expect(array_unique($ids))->toHaveCount(5);
    expect($oldLine->fresh()->account_id)->toBe($general->id);
    $this->postJson(route('consultations.store'), [...$approved,'doctor_id'=>$this->otherDoctor->id,'paid_amount'=>'7.00'])->assertCreated();
    $entry = \App\Models\JournalEntry::where('source_type','consultation')->latest('id')->firstOrFail();
    expect($entry->lines()->where('account_id',$ids[0])->firstOrFail()->debit)->toBe('1.00');
    expect($entry->lines()->whereIn('account_id',array_slice($ids,1))->exists())->toBeFalse();
});

test('discount mappings reject shared service accounts and automatically assign the correct service area', function () {
    $setup = configureConsultationAccounting();
    $menu = Submenu::query()->create(['menu_id' => $this->menu->id, 'route_name' => 'accounting.settings.index', 'name' => 'Account Settings', 'is_active' => true]);
    Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $menu->id, 'can_view' => true, 'can_create' => true]);
    $data = ['setting_group' => 'pharmacy', 'setting_key' => 'discount_account', 'service_area' => 'general', 'account_id' => $setup['consultation_discount_account']->id, 'is_default' => true, 'is_active' => true];
    $this->postJson(route('accounting.settings.store'), $data)->assertUnprocessable();
    $this->postJson(route('accounting.settings.store'), [...$data, 'account_id' => $setup['receipt_account']->id])->assertUnprocessable();
    $pharmacy = $setup['consultation_discount_account']->replicate(); $pharmacy->account_code = 'PHARM-DISC'; $pharmacy->save();
    $this->postJson(route('accounting.settings.store'), [...$data, 'account_id' => $pharmacy->id])->assertCreated();
    expect(\App\Models\AccountingSetting::resolveAccountId('pharmacy', 'discount_account'))->toBe($pharmacy->id);
    expect(\App\Models\AccountingSetting::query()->mapping('pharmacy', 'discount_account')->firstOrFail()->service_area)->toBe('pharmacy');
});
