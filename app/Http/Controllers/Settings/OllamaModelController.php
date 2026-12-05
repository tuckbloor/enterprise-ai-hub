<?php

namespace App\Http\Controllers\Settings;

use App\Actions\ManageOllamaModels;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OllamaModelController extends Controller
{
    public function edit(ManageOllamaModels $models): Response
    {
        return Inertia::render('settings/Ollama', [
            'activeModel' => $models->activeModel(),
            'models' => $models->installed(),
            'factoryReady' => DB::table('factories')->exists(),
        ]);
    }

    public function update(Request $request, ManageOllamaModels $models): JsonResponse
    {
        $model = $request->validate(['model' => ['required', 'string', 'max:160']])['model'];
        $factory = DB::table('factories')->orderBy('code')->value('code');
        abort_if($factory === null, 409);

        $this->validateModel($models, $model);
        DB::table('factories')->where('code', $factory)->update(['ollama_model' => $model]);

        return response()->json(['activeModel' => $model]);
    }

    public function catalog(Request $request, ManageOllamaModels $models): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $installed = $models->installed();

        return $installed === null
            ? response()->json(['message' => 'Ollama is unavailable.'], 503)
            : response()->json([
                'activeModel' => $models->modelFor($user),
                'preferredModel' => $user->ollama_model,
                'defaultModel' => $models->activeModel(),
                'models' => $installed,
            ]);
    }

    public function preference(Request $request, ManageOllamaModels $models): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $model = $request->validate(['model' => ['present', 'nullable', 'string', 'max:160']])['model'];
        if ($model !== null) {
            $this->validateModel($models, $model);
        }

        $user->ollama_model = $model;
        $user->save();

        return response()->json(['activeModel' => $models->modelFor($user)]);
    }

    public function import(Request $request, ManageOllamaModels $models): StreamedResponse
    {
        $model = $request->validate(['model' => ['required', 'string', 'max:160', 'regex:'.ManageOllamaModels::MODEL_PATTERN]])['model'];

        if (preg_match('/(?:[-:]cloud)(?::|$)/i', $model)) {
            throw ValidationException::withMessages(['model' => 'Enter the name of a local Ollama model.']);
        }

        return response()->stream(function () use ($models, $model): \Generator {
            set_time_limit(920);

            yield from $models->import($model);
        }, 200, [
            'Content-Type' => 'application/x-ndjson',
            'Cache-Control' => 'no-store',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function validateModel(ManageOllamaModels $models, string $model): void
    {
        $installed = $models->installed();
        abort_if($installed === null, 503, 'Ollama is unavailable.');

        if (! in_array($model, array_column($installed, 'name'), true)) {
            throw ValidationException::withMessages(['model' => 'Choose an installed Ollama model.']);
        }

        $supported = $models->canAnswerQuestions($model);
        abort_if($supported === null, 503, 'Ollama could not verify that model.');

        if (! $supported) {
            throw ValidationException::withMessages(['model' => 'Choose a local model that supports text generation.']);
        }
    }
}
