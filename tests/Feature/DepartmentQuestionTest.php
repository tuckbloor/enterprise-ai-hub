<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('a manager can find forklift qualifications expiring in the demo reporting window', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));
    Http::preventStrayRequests();
    Http::fake([config('services.ollama.url').'/api/chat' => Http::response([
        'message' => ['content' => '{"mode":"expiry"}'],
    ])]);

    $this->postJson(route('departments.questions.store', 'hr'), [
        'question' => 'Which forklift qualifications expire in the next 30 days?',
    ])->assertOk()
        ->assertJsonPath('from', '2026-12-01')
        ->assertJsonPath('to', '2026-12-30')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('records.0.code', 'TRN-1200')
        ->assertJsonPath('records.0.details.Employee', 'EMP-001');
});

test('an operator cannot obtain HR training evidence through the portal or MCP', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    Http::preventStrayRequests();

    $this->postJson(route('departments.questions.store', 'hr'), ['question' => 'Show EMP-001 training.'])
        ->assertForbidden();

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'query-department-records', 'arguments' => ['department' => 'hr', 'mode' => 'lookup', 'reference' => 'EMP-001']],
    ])->assertOk()->assertJsonPath('result.isError', true)->assertDontSee('TRN-1200');
});

test('IT downtime uses the full requested quarter and provides incident evidence', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    Http::preventStrayRequests();
    Http::fake([config('services.ollama.url').'/api/chat' => Http::response([
        'message' => ['content' => '{"mode":"downtime"}'],
    ])]);

    $this->postJson(route('departments.questions.store', 'it'), [
        'question' => 'Which services caused the most downtime last quarter?',
    ])->assertOk()
        ->assertJsonPath('from', '2026-07-01')
        ->assertJsonPath('to', '2026-09-30')
        ->assertJsonCount(3, 'groups')
        ->assertJsonCount(20, 'records')
        ->assertJsonPath('records.0.status', 'Resolved')
        ->assertJsonStructure(['groups' => [['service', 'minutes']]]);
});

test('a job document question returns the approved revision and a browsable source record', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    $copy = (array) DB::table('factory_records')->where('code', 'DOC-8849')->first();
    DB::table('factory_records')->insert([
        ...$copy,
        'code' => 'DOC-9999',
        'status' => 'Superseded',
    ]);
    Http::preventStrayRequests();
    Http::fake([config('services.ollama.url').'/api/chat' => Http::response([
        'message' => ['content' => '{"mode":"lookup"}'],
    ])]);

    $this->postJson(route('departments.questions.store', 'documents'), [
        'question' => 'Which approved inspection instruction applies to job JOB-1042?',
    ])->assertOk()
        ->assertJsonPath('mode', 'approved')
        ->assertJsonPath('total', 1)
        ->assertJsonPath('records.0.code', 'DOC-8849')
        ->assertJsonPath('records.0.details.Current revision', 'C');

    $this->get(route('agents.show', ['agent' => 'documents', 'record' => 'DOC-8849']))
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.job_code', 'JOB-1042'));
});

test('a job department provides a usable investigation starter question', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    $question = 'Which machine stopped while running JOB-1042?';

    $this->get(route('agents.show', 'maintenance'))
        ->assertInertia(fn (Assert $page) => $page->where('agent.starter_question', $question));

    $this->get(route('investigation.show', ['question' => $question]))
        ->assertInertia(fn (Assert $page) => $page->where('starterQuestion', $question));
});
