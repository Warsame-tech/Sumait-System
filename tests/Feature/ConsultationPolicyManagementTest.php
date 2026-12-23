<?php

use App\Models\ConsultationPolicy;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use App\Models\User;
use App\Services\ConsultationPolicyService;
use Database\Seeders\ConsultationPolicyMenuSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    // Never migrate or write hospital data while testing.
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.timezone' => 'Africa/Nairobi']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[12]_*.php')) as $path) {
        (require $path)->up();
    }
    (require database_path('migrations/2026_10_23_100000_create_doctors_table.php'))->up();
    (require database_path('migrations/2026_10_23_110000_create_consultation_policies_table.php'))->up();
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-23 13:00:00', 'Africa/Nairobi'));

    $this->group = Group::query()->create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->menu = Menu::query()->create(['name' => 'Management', 'is_active' => true]);
    $this->seed(ConsultationPolicyMenuSeeder::class);
    $this->user = User::query()->create([
        'username' => 'policy-test', 'password' => 'test-password', 'group_id' => $this->group->id,
        'is_active' => true, 'must_change_password' => false,
    ]);
    $this->actingAs($this->user);
    $this->payload = [
        'name' => 'Test seven-day policy', 'follow_up_days' => '7', 'effective_from' => '2026-10-23',
        'is_active' => '1', 'same_doctor_required' => '1', 'same_department_required' => '1',
        'allow_expired_follow_up' => '0', 'expired_follow_up_requires_approval' => '1',
        'expired_follow_up_max_days' => null, 'require_expired_follow_up_reason' => '1',
    ];
    $this->policyService = app(ConsultationPolicyService::class);
});

test('policy page follows the layout and dynamic management menu without success logging', function () {
    Log::spy();
    $this->get(route('consultation-policies.index'))->assertOk()
        ->assertSee('Consultation Policies')->assertSee('policyModal')
        ->assertSee('All approved or eligible Follow-Up consultations are FREE ($0.00).');
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertCreated();
    $this->getJson(route('consultation-policies.index'))->assertOk()
        ->assertJsonPath('data.0.created_by_name', 'policy-test')
        ->assertJsonPath('data.0.updated_by_name', 'policy-test');
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('info');
});

test('seven and ten day versions save with audit users and applicable effective dates', function () {
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertCreated();
    $first = ConsultationPolicy::query()->firstOrFail();
    $this->postJson(route('consultation-policies.store'), [
        ...$this->payload, 'follow_up_days' => '10', 'effective_from' => '2026-11-01',
    ])->assertCreated();
    expect($first->created_by)->toBe($this->user->id);
    expect($first->updated_by)->toBe($this->user->id);
    expect($this->policyService->applicablePolicy('2026-10-31')->id)->toBe($first->id);
    expect($this->policyService->applicablePolicy('2026-11-01')->follow_up_days)->toBe(10);
    expect(ConsultationPolicy::query()->count())->toBe(2);
});

test('invalid integer dates booleans and long names are rejected', function () {
    foreach (['0', '-1', '1.5', '65536', 'seven'] as $days) {
        $this->postJson(route('consultation-policies.store'), [...$this->payload, 'follow_up_days' => $days])
            ->assertUnprocessable()->assertJsonValidationErrors('follow_up_days');
        $this->postJson(route('consultation-policies.store'), [...$this->payload, 'expired_follow_up_max_days' => $days])
            ->assertUnprocessable()->assertJsonValidationErrors('expired_follow_up_max_days');
    }
    foreach (['2026-02-30', 'not-a-date', '23/10/2026'] as $date) {
        $this->postJson(route('consultation-policies.store'), [...$this->payload, 'effective_from' => $date])
            ->assertUnprocessable()->assertJsonValidationErrors('effective_from');
    }
    $this->postJson(route('consultation-policies.store'), [...$this->payload, 'is_active' => 'yes'])->assertUnprocessable();
    $this->postJson(route('consultation-policies.store'), [...$this->payload, 'name' => str_repeat('x', 101)])->assertUnprocessable();
    $this->postJson(route('consultation-policies.store'), [...$this->payload, 'name' => '   '])->assertUnprocessable();
});

test('expired settings persist including optional maximum days and do not add pricing fields', function () {
    $this->postJson(route('consultation-policies.store'), [
        ...$this->payload, 'allow_expired_follow_up' => '1', 'expired_follow_up_requires_approval' => '0',
        'expired_follow_up_max_days' => '5', 'require_expired_follow_up_reason' => '0',
        'follow_up_fee' => '99.00', 'created_by' => 999,
    ])->assertCreated();
    $policy = ConsultationPolicy::query()->firstOrFail();
    expect($policy->allow_expired_follow_up)->toBeTrue();
    expect($policy->expired_follow_up_requires_approval)->toBeFalse();
    expect($policy->expired_follow_up_max_days)->toBe(5);
    expect($policy->require_expired_follow_up_reason)->toBeFalse();
    expect($policy->created_by)->toBe($this->user->id);
    expect(Schema::getColumnListing('consultation_policies'))->toBe([
        'id', 'name', 'follow_up_days', 'same_doctor_required', 'same_department_required',
        'allow_expired_follow_up', 'expired_follow_up_requires_approval', 'expired_follow_up_max_days',
        'require_expired_follow_up_reason', 'effective_from', 'is_active', 'created_by', 'updated_by', 'created_at', 'updated_at',
    ]);
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'expired_follow_up_max_days' => null])->assertOk();
    expect($policy->fresh()->expired_follow_up_max_days)->toBeNull();
});

test('calendar day expiry is inclusive and disabled exceptions are ignored', function ($date, $eligible) {
    $policy = ConsultationPolicy::query()->create([...$this->payload, 'expired_follow_up_max_days' => 5]);
    $result = $this->policyService->followUpEligibility($policy, '2026-10-23 09:00:00', $date, 1, 1, 2, 2, null, false);
    expect($result['eligible'])->toBe($eligible);
    expect($result['standard_expires_on'])->toBe('2026-10-30');
    expect($result['follow_up_fee'])->toBe($eligible ? '0.00' : null);
    expect($result['requires_approval'])->toBeFalse();
    expect($policy->maximumExceptionExpiryDate('2026-10-23'))->toBeNull();
})->with([
    'same date' => ['2026-10-23 23:59:59', true],
    'within window' => ['2026-10-28 12:00:00', true],
    'inclusive last calendar day' => ['2026-10-30 23:59:59', true],
    'first expired day' => ['2026-10-31 00:00:00', false],
    'expired example' => ['2026-11-02 10:00:00', false],
    'before original visit' => ['2026-10-22 12:00:00', false],
]);

test('hospital timezone determines calendar dates across offsets and daylight savings', function () {
    $policy = new ConsultationPolicy($this->payload);
    $result = $this->policyService->followUpEligibility($policy, '2026-10-23T23:30:00-04:00', '2026-10-31T20:59:59Z', 1, 1, 2, 2);
    expect($result['standard_expires_on'])->toBe('2026-10-31');
    expect($result['eligible'])->toBeTrue();
    config(['app.timezone' => 'America/New_York']);
    expect($policy->standardExpiryDate('2026-10-30 12:00:00')->format('Y-m-d H:i:s'))->toBe('2026-11-06 00:00:00');
});

test('same doctor and department requirements are enforced by the backend', function () {
    $policy = new ConsultationPolicy($this->payload);
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-10-28', 1, 3, 2, 2)['eligible'])->toBeFalse();
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-10-28', 1, 1, 2, 4)['eligible'])->toBeFalse();
    $policy->fill(['same_doctor_required' => false, 'same_department_required' => false]);
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-10-28', 1, 3, 2, 4)['eligible'])->toBeTrue();
});

test('expired follow-ups without approval require a reason when configured and always remain free', function () {
    $policy = new ConsultationPolicy([
        ...$this->payload, 'allow_expired_follow_up' => true, 'expired_follow_up_requires_approval' => false,
        'expired_follow_up_max_days' => 5,
    ]);
    $missingReason = $this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-02', 1, 1, 2, 2);
    expect($missingReason['status'])->toBe('reason_required');
    expect($missingReason['eligible'])->toBeFalse();
    $eligible = $this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-02', 1, 1, 2, 2, 'Recorded exception reason');
    expect($eligible['eligible'])->toBeTrue();
    expect($eligible['follow_up_fee'])->toBe('0.00');
    expect($eligible['exception_expires_on'])->toBe('2026-11-04');
});

test('expired follow-ups requiring approval cannot be finalized without trusted approval', function () {
    $policy = new ConsultationPolicy([...$this->payload, 'allow_expired_follow_up' => true]);
    $pending = $this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-02', 1, 1, 2, 2, 'Recorded reason');
    expect($pending['eligible'])->toBeFalse();
    expect($pending['status'])->toBe('approval_required');
    expect($pending['follow_up_fee'])->toBeNull();
    $approved = $this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-02', 1, 1, 2, 2, 'Recorded reason', true);
    expect($approved['eligible'])->toBeTrue();
    expect($approved['follow_up_fee'])->toBe('0.00');
});

test('exception maximum dates are inclusive and null means no additional limit', function () {
    $policy = new ConsultationPolicy([
        ...$this->payload, 'allow_expired_follow_up' => true, 'expired_follow_up_requires_approval' => false,
        'require_expired_follow_up_reason' => false, 'expired_follow_up_max_days' => 3,
    ]);
    expect($policy->maximumExceptionExpiryDate('2026-10-23')->toDateString())->toBe('2026-11-02');
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-02 23:59:59', 1, 1, 2, 2)['eligible'])->toBeTrue();
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-11-03', 1, 1, 2, 2)['eligible'])->toBeFalse();
    $policy->expired_follow_up_max_days = null;
    expect($policy->maximumExceptionExpiryDate('2026-10-23'))->toBeNull();
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2027-10-23', 1, 1, 2, 2)['follow_up_fee'])->toBe('0.00');
});

test('conflicting active start dates are rejected during creation update and activation', function () {
    Log::spy();
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertCreated();
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertConflict();
    $inactive = ConsultationPolicy::query()->create([...$this->payload, 'is_active' => false]);
    $this->patchJson(route('consultation-policies.status', $inactive))->assertConflict();
    $this->putJson(route('consultation-policies.update', $inactive), $this->payload)->assertConflict();
    $this->postJson(route('consultation-policies.store'), [...$this->payload, 'effective_from' => '2026-10-24'])->assertCreated();
    expect(ConsultationPolicy::query()->active()->count())->toBe(2);
    Log::shouldNotHaveReceived('error');
});

test('last applicable policy cannot be deactivated or rescheduled but a future policy can', function () {
    $policy = ConsultationPolicy::query()->create($this->payload);
    $this->patchJson(route('consultation-policies.status', $policy))->assertConflict();
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'is_active' => '0'])->assertConflict();
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'effective_from' => '2026-10-24'])->assertConflict();
    $future = ConsultationPolicy::query()->create([...$this->payload, 'effective_from' => '2026-11-01']);
    $this->patchJson(route('consultation-policies.status', $future))->assertOk();
    expect($future->fresh()->is_active)->toBeFalse();
    $this->patchJson(route('consultation-policies.status', $future))->assertOk();
    expect($future->fresh()->is_active)->toBeTrue();
});

test('deactivation can fall back to an earlier applicable active policy without deleting history', function () {
    $previous = ConsultationPolicy::query()->create([...$this->payload, 'effective_from' => '2026-10-01']);
    $current = ConsultationPolicy::query()->create($this->payload);
    $this->patchJson(route('consultation-policies.status', $current))->assertOk();
    expect($this->policyService->applicablePolicy('2026-10-23')->id)->toBe($previous->id);
    expect(ConsultationPolicy::query()->count())->toBe(2);
});

test('used policies require future replacements and retain original rules and references', function () {
    $policy = ConsultationPolicy::query()->create([...$this->payload, 'created_by' => $this->user->id]);
    Schema::create('consultations', function (Blueprint $table) {
        $table->id();
        $table->foreignId('consultation_policy_id')->constrained('consultation_policies')->restrictOnDelete();
    });
    DB::table('consultations')->insert(['consultation_policy_id' => $policy->id]);
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'follow_up_days' => '10'])->assertConflict();
    $this->putJson(route('consultation-policies.update', $policy), [
        ...$this->payload, 'follow_up_days' => '10', 'effective_from' => '2026-11-01',
    ])->assertOk()->assertJsonPath('created_replacement', true);
    expect($policy->fresh()->follow_up_days)->toBe(7);
    expect($policy->fresh()->effective_from->toDateString())->toBe('2026-10-23');
    expect(DB::table('consultations')->value('consultation_policy_id'))->toBe($policy->id);
    expect($this->policyService->applicablePolicy('2026-10-30')->id)->toBe($policy->id);
    expect($this->policyService->applicablePolicy('2026-11-01')->follow_up_days)->toBe(10);
    expect($policy->fresh()->standardExpiryDate('2026-10-23')->toDateString())->toBe('2026-10-30');
    $this->getJson(route('consultation-policies.index'))->assertJsonPath('data.1.has_consultations', true);
});

test('replacements require create permission and names can be corrected without rewriting rules', function () {
    $policy = ConsultationPolicy::query()->create($this->payload);
    Schema::create('consultations', function (Blueprint $table) {
        $table->id(); $table->unsignedBigInteger('consultation_policy_id');
    });
    DB::table('consultations')->insert(['consultation_policy_id' => $policy->id]);
    Permission::query()->where('group_id', $this->group->id)->update(['can_create' => false]);
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'follow_up_days' => 10, 'effective_from' => '2026-11-01'])->assertForbidden();
    $this->putJson(route('consultation-policies.update', $policy), [...$this->payload, 'name' => 'Corrected name'])->assertOk();
    expect($policy->fresh()->name)->toBe('Corrected name');
    expect($policy->fresh()->follow_up_days)->toBe(7);
    expect(ConsultationPolicy::query()->count())->toBe(1);
});

test('retroactive superseding policies are rejected and absence of policy fails closed', function () {
    expect(fn () => $this->policyService->applicablePolicy('2026-10-23'))->toThrow(\DomainException::class);
    ConsultationPolicy::query()->create([...$this->payload, 'effective_from' => '2026-10-01']);
    $this->postJson(route('consultation-policies.store'), [...$this->payload, 'effective_from' => '2026-10-20'])->assertConflict();
    $inactive = ConsultationPolicy::query()->create([...$this->payload, 'effective_from' => '2026-10-22', 'is_active' => false]);
    $this->patchJson(route('consultation-policies.status', $inactive))->assertConflict();
});

test('search status date filters pagination and safe sorting work', function () {
    foreach (range(1, 26) as $day) {
        ConsultationPolicy::query()->create([...$this->payload, 'name' => 'Policy ' . $day, 'effective_from' => sprintf('2026-11-%02d', $day)]);
    }
    $this->getJson(route('consultation-policies.index', ['length' => 10, 'start' => 10, 'draw' => 3]))
        ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('recordsTotal', 26)->assertJsonPath('draw', 3);
    $this->getJson(route('consultation-policies.index', ['name' => 'Policy 26']))->assertJsonPath('recordsFiltered', 1);
    $this->getJson(route('consultation-policies.index', ['is_active' => '0']))->assertJsonPath('recordsFiltered', 0);
    $this->getJson(route('consultation-policies.index', ['effective_from' => '2026-11-03', 'effective_to' => '2026-11-05']))->assertJsonPath('recordsFiltered', 3);
    $this->getJson(route('consultation-policies.index', ['effective_to' => '2026-11-02']))->assertJsonPath('recordsFiltered', 2);
    $this->getJson(route('consultation-policies.index', ['effective_from' => '2026-11-03', 'effective_to' => '2026-11-02']))->assertUnprocessable();
    foreach (range(0, 10) as $column) {
        $this->getJson(route('consultation-policies.index', ['order' => [['column' => $column, 'dir' => 'asc']]]))->assertOk();
    }
    $this->getJson(route('consultation-policies.index', ['order' => [['column' => 'DROP TABLE', 'dir' => 'invalid']]]))->assertOk();
});

test('permissions protect every action and reception has no default policy access', function () {
    $policy = ConsultationPolicy::query()->create($this->payload);
    $permission = Permission::query()->firstOrFail();
    $permission->update(['can_create' => false, 'can_edit' => false]);
    $this->getJson(route('consultation-policies.index'))->assertOk();
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertForbidden();
    $this->putJson(route('consultation-policies.update', $policy), $this->payload)->assertForbidden();
    $this->patchJson(route('consultation-policies.status', $policy))->assertForbidden();
    $reception = Group::query()->create(['name' => 'Reception', 'is_active' => true]);
    $receptionUser = User::query()->create(['username' => 'reception-test', 'password' => 'test-password', 'group_id' => $reception->id, 'is_active' => true]);
    $this->seed(ConsultationPolicyMenuSeeder::class);
    $this->actingAs($receptionUser);
    $this->getJson(route('consultation-policies.index'))->assertForbidden();
    $this->postJson(route('consultation-policies.store'), $this->payload)->assertForbidden();
    $this->putJson(route('consultation-policies.update', $policy), $this->payload)->assertForbidden();
    $this->patchJson(route('consultation-policies.status', $policy))->assertForbidden();
});

test('menu registration is idempotent preserves grants and prefers existing clinical menu', function () {
    $permission = Permission::query()->firstOrFail();
    $permission->update(['can_edit' => false]);
    $this->seed(ConsultationPolicyMenuSeeder::class);
    expect(Submenu::query()->where('route_name', 'consultation-policies.index')->count())->toBe(1);
    expect(Permission::query()->count())->toBe(1);
    expect($permission->fresh()->can_edit)->toBeFalse();
    expect($permission->fresh()->can_delete)->toBeFalse();
    $permission->delete();
    Submenu::query()->where('route_name', 'consultation-policies.index')->delete();
    $clinical = Menu::query()->create(['name' => 'Clinical', 'is_active' => true]);
    $this->seed(ConsultationPolicyMenuSeeder::class);
    expect(Submenu::query()->where('route_name', 'consultation-policies.index')->value('menu_id'))->toBe($clinical->id);
});

test('summary reflects actual saved settings and stored history remains evaluable after deactivation', function () {
    $policy = new ConsultationPolicy([...$this->payload, 'allow_expired_follow_up' => true, 'expired_follow_up_max_days' => 3, 'is_active' => false]);
    expect($policy->summary())->toContain('7 calendar days', 'supervisor approval', 'recorded reason', '3 extra calendar days', 'FREE ($0.00)');
    expect($this->policyService->followUpEligibility($policy, '2026-10-23', '2026-10-28', 1, 1, 2, 2)['follow_up_fee'])->toBe('0.00');
    $policy->allow_expired_follow_up = false;
    expect($policy->summary())->toContain('After expiry, register as First Visit');
});

test('unexpected failures are logged privately and return friendly errors', function () {
    ConsultationPolicy::query()->create($this->payload);
    Log::spy();
    $this->mock(ConsultationPolicyService::class)->shouldReceive('hasConsultations')->andThrow(new \RuntimeException('Private SQL path secret'));
    $this->getJson(route('consultation-policies.index'))->assertStatus(500)
        ->assertJsonPath('message', 'Unable to load consultation policies. Please try again.')
        ->assertDontSee('Private SQL path secret');
    Log::shouldHaveReceived('error')->once();
});

test('existing patient employee doctor and accounting pages still render and policy deletion is unavailable', function () {
    Log::spy();
    foreach (['patients.index', 'employees.index', 'doctors.index', 'accounting.settings.index'] as $route) {
        $submenu = Submenu::query()->create(['menu_id' => $this->menu->id, 'name' => $route, 'route_name' => $route, 'is_active' => true]);
        Permission::query()->create(['group_id' => $this->group->id, 'submenu_id' => $submenu->id, 'can_view' => true]);
        $this->get(route($route))->assertOk();
    }
    $policy = ConsultationPolicy::query()->create($this->payload);
    $this->deleteJson('/consultation-policies/' . $policy->id)->assertStatus(405);
    expect(ConsultationPolicy::query()->count())->toBe(1);
    Log::shouldNotHaveReceived('error');
});
