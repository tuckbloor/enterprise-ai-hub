<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('only managers can open the permissions screen or change access', function () {
    $this->seed(FactoryDemoSeeder::class);
    $operator = User::factory()->create();
    $this->get(route('permissions.index'))->assertRedirect(route('login'));
    $this->actingAs($operator);

    $this->get(route('permissions.index'))->assertForbidden();
    $this->patchJson(route('permissions.users.update', $operator), ['role' => 'manager'])->assertForbidden();
    $this->patchJson(route('permissions.departments.update', 'finance'), ['manager_only' => false])->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $operator->id, 'factory_role' => 'operator']);
    $this->assertDatabaseHas('factory_agents', ['slug' => 'finance', 'manager_only' => true]);
});

test('a manager can change their own role once another manager exists', function () {
    $this->seed(FactoryDemoSeeder::class);
    $manager = User::factory()->create(['factory_role' => 'manager']);
    $operator = User::factory()->create();

    $this->actingAs($manager)->get(route('permissions.index'))->assertInertia(fn (Assert $page) => $page
        ->component('FactoryPermissions')->has('departments', 8)->has('users', 2));
    $this->patchJson(route('permissions.users.update', $manager), ['role' => 'operator'])->assertJsonValidationErrors('role');
    $this->patchJson(route('permissions.users.update', $operator), ['role' => 'admin'])->assertJsonValidationErrors('role');

    $this->patchJson(route('permissions.users.update', $operator), ['role' => 'manager'])->assertOk();
    $this->assertDatabaseHas('users', ['id' => $operator->id, 'factory_role' => 'manager']);
    $this->patchJson(route('permissions.users.update', $manager), ['role' => 'operator'])->assertOk();
    $this->assertDatabaseHas('users', ['id' => $manager->id, 'factory_role' => 'operator']);
    $this->actingAs($manager->refresh())->get(route('permissions.index'))->assertForbidden();
    $this->actingAs($operator->refresh())->get(route('permissions.index'))->assertOk();
});

test('department permissions apply to source pages and MCP and survive a demo reseed', function () {
    $this->seed(FactoryDemoSeeder::class);
    $manager = User::factory()->create(['factory_role' => 'manager']);
    $operator = User::factory()->create();

    $this->actingAs($manager)->patchJson(route('permissions.departments.update', 'maintenance'), ['manager_only' => true])->assertOk();
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs($operator)->get(route('agents.show', 'maintenance'))->assertForbidden();

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'query-job-records', 'arguments' => ['department' => 'maintenance', 'job' => 'JOB-1042']],
    ])->assertOk()->assertJsonPath('result.isError', true)->assertDontSee('WO-3249');

    $this->actingAs($manager)->patchJson(route('permissions.departments.update', 'maintenance'), ['manager_only' => false])->assertOk();
    $this->actingAs($operator)->get(route('agents.show', 'maintenance'))->assertOk();
});

test('the all-users page includes accounts beyond the former page limit', function () {
    $manager = User::factory()->create(['factory_role' => 'manager']);
    User::factory()->count(21)->create();

    $this->actingAs($manager)->get(route('permissions.index'))
        ->assertInertia(fn (Assert $page) => $page->has('users', 22));
});
