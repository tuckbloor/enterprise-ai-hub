<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('the first account created through public signup becomes a manager', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseHas('users', ['email' => 'test@example.com', 'factory_role' => 'manager']);
});

test('later signups are operators even if they submit a manager role', function () {
    User::factory()->create();

    $this->post(route('register.store'), [
        'name' => 'New Operator',
        'email' => 'operator@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'factory_role' => 'manager',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertDatabaseHas('users', ['email' => 'operator@example.test', 'factory_role' => 'operator']);
});

test('disabled public registration blocks both the register page and submissions', function () {
    config(['fortify.public_registration' => false]);

    $this->get(route('register'))->assertNotFound();
    $this->post(route('register.store'), [
        'name' => 'Blocked User',
        'email' => 'blocked@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();

    $this->assertDatabaseMissing('users', ['email' => 'blocked@example.test']);
});

test('an administrator can provision a manager from the terminal while public registration is closed', function () {
    config(['fortify.public_registration' => false]);
    $password = 'Seeded-Test-Only-Password-73!';

    $this->artisan('factory:create-user', [
        'email' => 'Manager@Example.test',
        'name' => 'Factory Manager',
        '--manager' => true,
    ])->expectsQuestion('Password', $password)
        ->expectsQuestion('Confirm password', $password)
        ->expectsOutput('Factory manager account created.')
        ->assertSuccessful();

    $manager = User::query()->where('email', 'manager@example.test')->firstOrFail();
    expect($manager->factory_role)->toBe('manager');
    expect(Hash::check($password, $manager->password))->toBeTrue();
});

test('the manager command promotes the specified existing account only', function () {
    $account = User::factory()->create(['email' => 'planner@example.test']);
    $colleague = User::factory()->create();

    $this->artisan('factory:make-manager', ['email' => 'Planner@Example.test'])->assertSuccessful();
    $this->artisan('factory:make-manager', ['email' => 'unknown@example.test'])->assertFailed();

    $this->assertDatabaseHas('users', ['id' => $account->id, 'factory_role' => 'manager']);
    $this->assertDatabaseHas('users', ['id' => $colleague->id, 'factory_role' => 'operator']);
});
