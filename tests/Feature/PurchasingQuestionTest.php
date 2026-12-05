<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('an operator can ask about a job and open its source purchase order', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    Http::preventStrayRequests();
    Http::fake([
        config('services.ollama.url').'/api/chat' => Http::response([
            'message' => ['content' => '{"mode":"orders","reference":"JOB-1042","from":"2026-09-01","to":"2026-11-30"}'],
        ]),
    ]);

    $this->postJson(route('purchasing.questions.store'), [
        'question' => 'Was the material for JOB-1042 delivered late?',
    ])->assertOk()
        ->assertJsonPath('order_count', 1)
        ->assertJsonPath('late_count', 1)
        ->assertJsonPath('from', null)
        ->assertJsonPath('to', null)
        ->assertJsonPath('evidence.0.code', 'PO-2549')
        ->assertJsonPath('evidence.0.days_late', 3);

    $this->get(route('agents.show', ['agent' => 'purchasing', 'record' => 'PO-2549']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedRecord', 'PO-2549')
            ->where('records.total', 1)
            ->where('records.data.0.job_code', 'JOB-1042'));
});

test('the MCP server returns ranked late suppliers for an inclusive receipt window', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'query-purchase-orders',
            'arguments' => ['mode' => 'late', 'from' => '2026-11-23', 'to' => '2026-11-23'],
        ],
    ])->assertOk()
        ->assertJsonPath('result.structuredContent.late_count', 1)
        ->assertJsonPath('result.structuredContent.suppliers.0.code', 'SUP-014')
        ->assertJsonPath('result.structuredContent.suppliers.0.late_orders', 1)
        ->assertJsonPath('result.structuredContent.evidence.0.value_gbp', 46000);
});

test('the MCP tool totals only orders matching the supplier and dates', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => [
            'name' => 'query-purchase-orders',
            'arguments' => ['mode' => 'value', 'reference' => 'SUP-014', 'from' => '2026-11-23'],
        ],
    ])->assertOk()
        ->assertJsonPath('result.structuredContent.order_count', 1)
        ->assertJsonPath('result.structuredContent.order_value_gbp', 46000);
});

test('guests cannot call the question endpoint or MCP tool', function () {
    Http::preventStrayRequests();

    $this->postJson(route('purchasing.questions.store'), ['question' => 'Show purchase orders.'])
        ->assertUnauthorized();

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'query-purchase-orders', 'arguments' => ['mode' => 'orders']],
    ])->assertUnauthorized();
});

test('a restricted purchasing registry entry also restricts direct MCP calls', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    DB::table('factory_agents')->where('slug', 'purchasing')->update(['manager_only' => true]);
    Http::preventStrayRequests();

    $this->postJson(route('purchasing.questions.store'), ['question' => 'Show purchase orders.'])
        ->assertForbidden();

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'query-purchase-orders', 'arguments' => ['mode' => 'orders']],
    ])->assertOk()->assertJsonPath('result.isError', true);
});

test('unsupported questions and unavailable AI get recoverable messages', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    Http::preventStrayRequests();
    Http::fake([
        config('services.ollama.url').'/api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"mode":"unsupported","reference":"","from":"","to":""}']])
            ->pushStatus(503),
    ]);

    $this->postJson(route('purchasing.questions.store'), ['question' => 'Delete all orders.'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('question');

    $this->postJson(route('purchasing.questions.store'), ['question' => 'Show purchase orders.'])
        ->assertServiceUnavailable();
});
