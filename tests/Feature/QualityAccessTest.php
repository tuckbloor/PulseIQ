<?php

use App\Models\User;

it('sets up the configured local administrator through browser registration', function () {
    $this->app->instance('env', 'local');
    config(['quality.local_setup_email' => 'admin@example.com']);
    $this->withSession(['_token' => 'test-csrf-token']);

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post(route('register.store'), [
        '_token' => 'test-csrf-token',
        'name' => 'Workspace Admin',
        'email' => 'admin@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'quality_role' => 'reader',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    expect(User::where('email', 'admin@example.com')->sole()->quality_role)->toBe('manager');
    $this->get(route('quality-access.index'))->assertOk();
});

it('keeps ordinary registration unprivileged even when a role is submitted', function () {
    $this->app->instance('env', 'local');
    config(['quality.local_setup_email' => 'admin@example.com']);
    $this->withSession(['_token' => 'test-csrf-token']);

    $this->post(route('register.store'), [
        '_token' => 'test-csrf-token',
        'name' => 'Team Member',
        'email' => 'member@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'quality_role' => 'manager',
    ])->assertRedirect();

    expect(User::where('email', 'member@example.com')->sole()->quality_role)->toBeNull();
    $this->get(route('quality-access.index'))->assertForbidden();
});

it('only allows the configured bootstrap registration from local loopback', function () {
    $this->app->instance('env', 'local');
    config(['quality.local_setup_email' => 'admin@example.com']);
    $this->withSession(['_token' => 'test-csrf-token']);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->post(route('register.store'), [
        '_token' => 'test-csrf-token',
        'name' => 'Remote User',
        'email' => 'admin@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(User::where('email', 'admin@example.com')->exists())->toBeFalse();
});

it('keeps an active administrator account from being deleted through profile settings', function () {
    $admin = User::factory()->create(['quality_role' => 'manager']);

    $this->actingAs($admin)->delete(route('profile.destroy'), ['password' => 'password'])->assertForbidden();

    expect($admin->fresh())->not->toBeNull();
});
