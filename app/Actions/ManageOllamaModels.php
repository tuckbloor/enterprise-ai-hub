<?php

namespace App\Actions;

use App\Models\User;
use Generator;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ManageOllamaModels
{
    public const MODEL_PATTERN = '/^[a-zA-Z0-9][a-zA-Z0-9_.-]*(?:\/[a-zA-Z0-9][a-zA-Z0-9_.-]*)?(?::[a-zA-Z0-9][a-zA-Z0-9_.-]*)?$/D';

    public function activeModel(): string
    {
        $selected = DB::table('factories')->orderBy('code')->value('ollama_model');

        return is_string($selected) ? $selected : config()->string('services.ollama.purchasing_model');
    }

    public function modelFor(User $user): string
    {
        return $user->ollama_model ?? $this->activeModel();
    }

    /** @return list<array{name: string, size: int|null, parameters: string|null}>|null */
    public function installed(): ?array
    {
        try {
            $response = $this->request()->timeout(5)->get('/api/tags');
        } catch (ConnectionException) {
            return null;
        }

        $models = $response->successful() ? $response->json('models') : null;
        if (! is_array($models)) {
            return null;
        }

        $installed = [];
        foreach ($models as $model) {
            if (! is_array($model) || ! is_string($model['name'] ?? null)) {
                continue;
            }

            $installed[] = [
                'name' => $model['name'],
                'size' => is_int($model['size'] ?? null) ? $model['size'] : null,
                'parameters' => is_string($model['details']['parameter_size'] ?? null) ? $model['details']['parameter_size'] : null,
            ];
        }

        usort($installed, static fn (array $first, array $second): int => strnatcasecmp($first['name'], $second['name']));

        return $installed;
    }

    public function canAnswerQuestions(string $model): ?bool
    {
        try {
            $response = $this->request()->timeout(5)->post('/api/show', ['model' => $model]);
        } catch (ConnectionException) {
            return null;
        }

        if (! $response->successful()) {
            return $response->status() === 404 ? false : null;
        }

        $capabilities = $response->json('capabilities');

        return (! is_array($capabilities) || in_array('completion', $capabilities, true))
            && ! $response->json('remote_model') && ! $response->json('remote_host')
            && ! preg_match('/(?:[-:]cloud)(?::|$)/i', $model);
    }

    /** @return Generator<int, string> */
    public function import(string $model): Generator
    {
        $lock = Cache::lock('ollama-model-import', 930);
        if (! $lock->get()) {
            yield $this->event(['error' => 'A model import is already running.']);

            return;
        }

        try {
            yield $this->event(['status' => 'Connecting to Ollama']);
            $response = $this->request()->timeout(900)
                ->withOptions(['stream' => true, 'read_timeout' => 60])
                ->post('/api/pull', ['model' => $model, 'stream' => true]);

            if (! $response->successful()) {
                yield $this->event(['error' => 'Ollama could not import that model. Check the name and try again.']);

                return;
            }

            $body = $response->toPsrResponse()->getBody();
            try {
                while (! $body->eof() && ! connection_aborted()) {
                    $line = Utils::readLine($body, 16384);
                    if ($line === '') {
                        break;
                    }

                    $update = json_decode($line, true);
                    if (! is_array($update)) {
                        continue;
                    }

                    if (isset($update['error'])) {
                        yield $this->event(['error' => 'Ollama could not finish importing that model. Check the name and try again.']);

                        return;
                    }

                    if (is_string($update['status'] ?? null)) {
                        yield $this->event([
                            'status' => $update['status'],
                            'completed' => is_int($update['completed'] ?? null) ? $update['completed'] : null,
                            'total' => is_int($update['total'] ?? null) ? $update['total'] : null,
                        ]);
                        if ($update['status'] === 'success') {
                            return;
                        }
                    }
                }
            } finally {
                $body->close();
            }

            yield $this->event(['error' => 'The import ended before Ollama confirmed completion.']);
        } catch (ConnectionException|RuntimeException) {
            yield $this->event(['error' => 'The connection to Ollama was interrupted. Check the model list before retrying.']);
        } finally {
            $lock->release();
        }
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(config()->string('services.ollama.url'))->connectTimeout(3)
            ->withOptions(['allow_redirects' => false]);
    }

    /** @param array<string, int|string|null> $data */
    private function event(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
    }
}
