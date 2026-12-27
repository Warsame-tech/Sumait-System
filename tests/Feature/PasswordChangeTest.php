<?php

use App\Http\Middleware\EnsurePasswordChanged;
use App\Models\{Group, User};
use Illuminate\Support\Facades\{DB, Hash};

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $file) (require $file)->up();
    $group = Group::create(['name' => 'Reception', 'is_active' => true]);
    $this->user = User::create(['group_id' => $group->id, 'username' => 'newstaff', 'password' => 'Initial-Pass-2026',
        'is_active' => true, 'must_change_password' => true]);
    $this->ready = User::create(['group_id' => $group->id, 'username' => 'readystaff', 'password' => 'Ready-Pass-2026',
        'is_active' => true, 'must_change_password' => false]);
});

it('sends a user who must change their password to the change page instead of signing them out', function () {
    $this->post(route('login.submit'), ['login' => 'newstaff', 'password' => 'Initial-Pass-2026'])
        ->assertRedirect(route('password.change'))
        ->assertSessionHas(EnsurePasswordChanged::SESSION_KEY, true);
    $this->assertAuthenticatedAs($this->user);
    $this->get(route('password.change'))->assertOk()->assertSee('Change Your Password')->assertSee('newstaff');
});

it('blocks every other page until the password is changed', function () {
    $this->post(route('login.submit'), ['login' => 'newstaff', 'password' => 'Initial-Pass-2026']);
    $this->get(route('dashboards'))->assertRedirect(route('password.change'));
    $this->get(route('patients.index'))->assertRedirect(route('password.change'));
    $this->getJson(route('patients.index'))->assertForbidden();
});

it('validates the current password, length, confirmation and reuse', function () {
    $this->post(route('login.submit'), ['login' => 'newstaff', 'password' => 'Initial-Pass-2026']);
    $this->from(route('password.change'))->put(route('password.change.update'), ['current_password' => 'wrong-password-1',
        'password' => 'Brand-New-Pass-1', 'password_confirmation' => 'Brand-New-Pass-1'])->assertSessionHasErrors('current_password');
    $this->from(route('password.change'))->put(route('password.change.update'), ['current_password' => 'Initial-Pass-2026',
        'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->from(route('password.change'))->put(route('password.change.update'), ['current_password' => 'Initial-Pass-2026',
        'password' => 'Brand-New-Pass-1', 'password_confirmation' => 'Different-Pass-1'])->assertSessionHasErrors('password');
    $this->from(route('password.change'))->put(route('password.change.update'), ['current_password' => 'Initial-Pass-2026',
        'password' => 'Initial-Pass-2026', 'password_confirmation' => 'Initial-Pass-2026'])->assertSessionHasErrors('password');
    expect($this->user->fresh()->must_change_password)->toBeTrue();
});

it('saves the new password, clears the requirement and lets the user in', function () {
    $this->post(route('login.submit'), ['login' => 'newstaff', 'password' => 'Initial-Pass-2026']);
    $this->put(route('password.change.update'), ['current_password' => 'Initial-Pass-2026',
        'password' => 'Brand-New-Pass-1', 'password_confirmation' => 'Brand-New-Pass-1'])
        ->assertRedirect(route('dashboards'))
        ->assertSessionMissing(EnsurePasswordChanged::SESSION_KEY);
    $user = $this->user->fresh();
    expect($user->must_change_password)->toBeFalse()
        ->and(Hash::check('Brand-New-Pass-1', $user->password))->toBeTrue();
    $this->get(route('patients.index'))->assertStatus(403); // no permission, but no longer redirected

    $this->post(route('logout'));
    $this->post(route('login.submit'), ['login' => 'newstaff', 'password' => 'Brand-New-Pass-1'])
        ->assertRedirect(route('dashboards'));
});

it('does not affect users who do not need a password change', function () {
    $this->post(route('login.submit'), ['login' => 'readystaff', 'password' => 'Ready-Pass-2026'])
        ->assertRedirect(route('dashboards'))
        ->assertSessionMissing(EnsurePasswordChanged::SESSION_KEY);
});

it('requires sign-in for the change page', function () {
    $this->get(route('password.change'))->assertRedirect(route('login'));
});
