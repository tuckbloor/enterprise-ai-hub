<?php

use App\Models\User;
use Database\Seeders\FactoryDemoSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('a manager can select an installed model used by subsequent factory questions', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));
    $ollama = config('services.ollama.url');

    Http::preventStrayRequests();
    Http::fake([
        "$ollama/api/tags" => Http::response(['models' => [['name' => 'llama3.2:3b', 'size' => 2000000000]]]),
        "$ollama/api/show" => Http::response(['capabilities' => ['completion']]),
        "$ollama/api/chat" => Http::response(['message' => ['content' => '{"scope":"overview"}']]),
    ]);

    $this->get(route('ollama.edit'))->assertInertia(fn (Assert $page) => $page
        ->component('settings/Ollama')
        ->where('models.0.name', 'llama3.2:3b')
        ->where('auth.canManageOllama', true));

    $this->patchJson(route('ollama.update'), ['model' => 'llama3.2:3b'])
        ->assertOk()
        ->assertJsonPath('activeModel', 'llama3.2:3b');
    $this->getJson(route('ollama.catalog'))
        ->assertOk()
        ->assertJsonPath('activeModel', 'llama3.2:3b')
        ->assertJsonPath('models.0.name', 'llama3.2:3b');
    $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('activeOllamaModel', 'llama3.2:3b')
        ->has('factoryNavigation', 8));
    $this->assertDatabaseHas('factories', ['code' => 'FAC-001', 'ollama_model' => 'llama3.2:3b']);

    $this->postJson(route('investigation.questions.store'), ['question' => 'Investigate JOB-1042'])->assertOk();
    Http::assertSent(fn (Request $request) => $request->url() === "$ollama/api/chat" && $request['model'] === 'llama3.2:3b');
});

test('an uninstalled or embedding model cannot be activated', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));
    $ollama = config('services.ollama.url');

    Http::preventStrayRequests();
    Http::fake([
        "$ollama/api/tags" => Http::response(['models' => [['name' => 'nomic-embed-text:latest']]]),
        "$ollama/api/show" => Http::response(['capabilities' => ['embedding']]),
    ]);

    foreach (['uninstalled:latest', 'nomic-embed-text:latest'] as $model) {
        $this->patchJson(route('ollama.update'), ['model' => $model])->assertJsonValidationErrors('model');
    }

    $this->assertDatabaseHas('factories', ['code' => 'FAC-001', 'ollama_model' => null]);
});

test('a manager can stream model import progress without activating it', function () {
    $this->seed(FactoryDemoSeeder::class);
    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));
    $ollama = config('services.ollama.url');

    Http::preventStrayRequests();
    Http::fake([
        "$ollama/api/pull" => Http::response(
            "{\"status\":\"pulling layer\",\"total\":100,\"completed\":50}\n{\"status\":\"success\"}\n",
            headers: ['Content-Type' => 'application/x-ndjson'],
        ),
    ]);

    $response = $this->postJson(route('ollama.import'), ['model' => 'llama3.2:3b'])->assertOk();
    expect($response->streamedContent())->toContain('"completed":50', '"status":"success"');
    $this->assertDatabaseHas('factories', ['code' => 'FAC-001', 'ollama_model' => null]);
});

test('model settings are manager-only and downloads accept model names instead of URLs', function () {
    $this->seed(FactoryDemoSeeder::class);
    Http::preventStrayRequests();

    $this->actingAs(User::factory()->create());
    $this->get(route('ollama.edit'))->assertForbidden();
    $this->patchJson(route('ollama.update'), ['model' => 'llama3.2:3b'])->assertForbidden();
    $this->postJson(route('ollama.import'), ['model' => 'llama3.2:3b'])->assertForbidden();

    $this->actingAs(User::factory()->create(['factory_role' => 'manager']));
    $this->postJson(route('ollama.import'), ['model' => 'https://example.test/model'])->assertJsonValidationErrors('model');
    Http::assertNothingSent();
});

test('an operator can choose a personal model and return to the factory default', function () {
    $this->seed(FactoryDemoSeeder::class);
    $operator = User::factory()->create();
    $colleague = User::factory()->create();
    $this->actingAs($operator);
    $ollama = config('services.ollama.url');
    $factoryDefault = config('services.ollama.purchasing_model');

    Http::preventStrayRequests();
    Http::fake([
        "$ollama/api/tags" => Http::response(['models' => [['name' => 'llama3.2:3b']]]),
        "$ollama/api/show" => Http::response(['capabilities' => ['completion']]),
        "$ollama/api/chat" => Http::response(['message' => ['content' => '{"scope":"overview"}']]),
    ]);

    $this->getJson(route('ollama.catalog'))->assertOk()
        ->assertJsonPath('preferredModel', null)
        ->assertJsonPath('defaultModel', $factoryDefault)
        ->assertJsonPath('models.0.name', 'llama3.2:3b');

    $this->patchJson(route('ollama.preference'), ['model' => 'llama3.2:3b'])->assertOk()
        ->assertJsonPath('activeModel', 'llama3.2:3b');
    $this->get(route('investigation.show'))->assertInertia(fn (Assert $page) => $page
        ->where('auth.canManageOllama', false)
        ->where('activeOllamaModel', 'llama3.2:3b'));
    $this->postJson(route('investigation.questions.store'), ['question' => 'Investigate JOB-1042'])->assertOk();
    Http::assertSent(fn (Request $request) => $request->url() === "$ollama/api/chat" && $request['model'] === 'llama3.2:3b');

    $this->assertDatabaseHas('factories', ['code' => 'FAC-001', 'ollama_model' => null]);
    $this->assertDatabaseHas('users', ['id' => $colleague->id, 'ollama_model' => null]);

    $this->patchJson(route('ollama.preference'), ['model' => null])->assertOk()
        ->assertJsonPath('activeModel', $factoryDefault);
    $this->assertDatabaseHas('users', ['id' => $operator->id, 'ollama_model' => null]);
});
