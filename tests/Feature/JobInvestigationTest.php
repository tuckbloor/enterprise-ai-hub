<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('the flagship job combines five departments and retains its job context for a narrower follow-up', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));

    Http::preventStrayRequests();
    Http::fake([
        config('services.ollama.url').'/api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"scope":"overview"}']])
            ->push(['message' => ['content' => '{"scope":"cost"}']]),
    ]);

    $this->get(route('investigation.show'))
        ->assertInertia(fn (Assert $page) => $page->component('JobInvestigation')->where('available', true));

    $this->postJson(route('investigation.questions.store'), ['question' => 'Why is JOB-1042 late and over budget?'])
        ->assertOk()
        ->assertJsonPath('job', 'JOB-1042')
        ->assertJsonCount(5, 'findings')
        ->assertJsonPath('findings.0.records.0.details.Days past due', 5)
        ->assertJsonPath('findings.1.records.0.code', 'PO-2549')
        ->assertJsonPath('findings.1.records.0.details.Days late', 3)
        ->assertJsonPath('findings.2.records.0.details.Downtime hours', 18)
        ->assertJsonPath('findings.3.records.0.details.Parts sent for rework', 3)
        ->assertJsonPath('findings.4.records.0.details.Variance (GBP)', 9800);

    $this->postJson(route('investigation.questions.store'), ['question' => 'How much did rework cost?', 'previous_job' => 'JOB-1042'])
        ->assertOk()
        ->assertJsonPath('job', 'JOB-1042')
        ->assertJsonCount(1, 'findings')
        ->assertJsonPath('findings.0.records.0.code', 'COST-1042')
        ->assertJsonPath('findings.0.records.0.details.Rework (GBP)', 1800);

    $this->get(route('agents.show', ['agent' => 'finance', 'record' => 'COST-1042']))
        ->assertInertia(fn (Assert $page) => $page->where('records.total', 1)->where('records.data.0.job_code', 'JOB-1042'));
});

test('an operator gets production evidence without finance records even through direct MCP', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    Http::preventStrayRequests();
    Http::fake([config('services.ollama.url').'/api/chat' => Http::response(['message' => ['content' => '{"scope":"overview"}']])]);

    $this->postJson(route('investigation.questions.store'), ['question' => 'Why is JOB-1042 late and over budget?'])
        ->assertOk()
        ->assertJsonPath('findings.0.records.0.code', 'JOB-1042')
        ->assertJsonPath('findings.4.status', 'restricted')
        ->assertJsonPath('findings.4.records', [])
        ->assertDontSee('COST-1042');

    $this->postJson(route('mcp.factory'), [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'query-job-records', 'arguments' => ['department' => 'finance', 'job' => 'JOB-1042']],
    ])->assertOk()->assertJsonPath('result.isError', true)->assertDontSee('COST-1042');
});

test('an ambiguous or unsupported job question gets guidance', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    Http::preventStrayRequests();
    Http::fake([
        config('services.ollama.url').'/api/chat' => Http::sequence()
            ->push(['message' => ['content' => '{"scope":"unsupported"}']])
            ->push(['message' => ['content' => '{"scope":"overview"}']]),
    ]);

    $this->postJson(route('investigation.questions.store'), ['question' => 'What happened?'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('question');

    $this->postJson(route('investigation.questions.store'), ['question' => 'Delete JOB-1042'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('question');

    $this->postJson(route('investigation.questions.store'), ['question' => 'Investigate JOB-99999999'])
        ->assertNotFound();
});

test('job counts and late-job results use the full production register even with a previous job selected', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    Http::preventStrayRequests();

    $this->postJson(route('investigation.questions.store'), [
        'question' => 'how many jobs are on the system',
        'previous_job' => 'JOB-1042',
    ])->assertOk()
        ->assertJsonPath('job', null)
        ->assertJsonPath('portfolio.total', 150)
        ->assertJsonPath('portfolio.mode', 'count');

    $this->postJson(route('investigation.questions.store'), ['question' => 'Which jobs finished late?'])
        ->assertOk()
        ->assertJsonPath('portfolio.total', 23)
        ->assertJsonCount(20, 'portfolio.records')
        ->assertJsonPath('portfolio.records.0.code', 'JOB-1042');

    Http::assertNothingSent();
});

test('a comparison shows both requested schedules and identifies missing job codes', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());
    Http::preventStrayRequests();
    Http::fake([config('services.ollama.url').'/api/chat' => Http::response(['message' => ['content' => '{"mode":"compare"}']])]);

    $this->postJson(route('investigation.questions.store'), ['question' => 'Compare JOB-1042, JOB-1100 and JOB-9999'])
        ->assertOk()
        ->assertJsonPath('portfolio.total', 2)
        ->assertJsonPath('portfolio.records.0.code', 'JOB-1042')
        ->assertJsonPath('portfolio.records.0.actual_hours', 92)
        ->assertJsonPath('portfolio.records.1.code', 'JOB-1100')
        ->assertJsonPath('portfolio.records.1.actual_hours', 20)
        ->assertJsonPath('portfolio.missing_jobs', ['JOB-9999']);
});

test('guests cannot submit an investigation', function () {
    Http::preventStrayRequests();

    $this->postJson(route('investigation.questions.store'), ['question' => 'Investigate JOB-1042'])
        ->assertUnauthorized();
});
