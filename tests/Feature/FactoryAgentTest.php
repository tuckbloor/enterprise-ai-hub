<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('the repeatable seed gives one factory eight datasets with 150 records each', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->seed(FactoryDemoSeeder::class);

    $this->assertDatabaseCount('factories', 1);
    $this->assertDatabaseCount('factory_agents', 8);
    $this->assertDatabaseCount('factory_records', 1200);

    $counts = DB::table('factory_records')
        ->selectRaw('agent_slug, count(*) as total')
        ->groupBy('agent_slug')
        ->pluck('total', 'agent_slug')
        ->all();

    expect($counts)->toMatchArray([
        'documents' => 150,
        'finance' => 150,
        'hr' => 150,
        'it' => 150,
        'maintenance' => 150,
        'production' => 150,
        'purchasing' => 150,
        'quality' => 150,
    ]);
});

test('a manager can browse the linked evidence for the flagship job', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')
        ->where('factory.code', 'FAC-001')
        ->has('agents', 8)
    );

    $this->get(route('agents.show', 'finance'))->assertInertia(fn (Assert $page) => $page
        ->component('FactoryAgent')
        ->where('records.total', 150)
        ->where('records.data.0.code', 'COST-1042')
        ->where('records.data.0.job_code', 'JOB-1042')
        ->where('records.data.0.details.Variance (GBP)', 9800)
    );

    $this->get(route('agents.show', 'purchasing'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.job_code', 'JOB-1042')
        ->where('records.data.0.details.Days late', 3)
    );

    $this->get(route('agents.show', 'maintenance'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.job_code', 'JOB-1042')
        ->where('records.data.0.details.Downtime hours', 18)
    );

    $this->get(route('agents.show', 'quality'))->assertInertia(fn (Assert $page) => $page
        ->where('records.data.0.job_code', 'JOB-1042')
        ->where('records.data.0.details.Parts sent for rework', 3)
    );
});

test('an operator can inspect shared data but cannot open restricted datasets', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create());

    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('agents.1.slug', 'finance')
        ->where('agents.1.accessible', false)
        ->where('agents.1.record_count', null)
    );

    $this->get(route('agents.show', 'finance'))->assertForbidden();
    $this->get(route('agents.show', 'hr'))->assertForbidden();
    $this->get(route('agents.show', 'unknown'))->assertNotFound();
    $this->get(route('agents.show', ['agent' => 'purchasing', 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('records.current_page', 2)
            ->has('records.data', 20)
        );
});
