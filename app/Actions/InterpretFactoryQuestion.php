<?php

namespace App\Actions;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

class InterpretFactoryQuestion
{
    public function __construct(private ManageOllamaModels $models) {}

    /**
     * @param  array<string, array{type: string, enum?: list<string>}>  $properties
     * @return array<string, mixed>|null
     */
    public function __invoke(string $instructions, string $question, array $properties): ?array
    {
        $user = Auth::user();

        try {
            $result = Http::baseUrl(config()->string('services.ollama.url'))
                ->connectTimeout(3)
                ->timeout(45)
                ->withOptions(['allow_redirects' => false])
                ->post('/api/chat', [
                    'model' => $user instanceof User ? $this->models->modelFor($user) : $this->models->activeModel(),
                    'stream' => false,
                    'think' => false,
                    'options' => ['temperature' => 0, 'num_predict' => 180],
                    'messages' => [
                        ['role' => 'system', 'content' => $instructions],
                        ['role' => 'user', 'content' => $question],
                    ],
                    'format' => [
                        'type' => 'object',
                        'properties' => $properties,
                        'required' => array_keys($properties),
                        'additionalProperties' => false,
                    ],
                ]);
        } catch (ConnectionException) {
            return null;
        }

        $content = $result->json('message.content');
        $response = $result->successful() && is_string($content) ? json_decode($content, true) : null;

        return is_array($response) ? $response : null;
    }
}
