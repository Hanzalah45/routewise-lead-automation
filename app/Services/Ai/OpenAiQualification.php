<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

/** OpenAI Chat Completions with JSON mode. Written from the public API docs and tested with faked responses only. */
class OpenAiQualification implements QualificationProvider
{
    use BuildsQualificationPrompt;

    public function __construct(private readonly string $key, private readonly string $model, private readonly string $url = 'https://api.openai.com/v1') {}

    public function qualify(array $input): array
    {
        $response = Http::withToken($this->key)->acceptJson()->timeout((int) config('routewise.ai.timeout_seconds'))
            ->post(rtrim($this->url, '/').'/chat/completions', [
                'model' => $this->model, 'temperature' => 0, 'max_tokens' => 400,
                'response_format' => ['type' => 'json_object'],
                'messages' => [['role' => 'system', 'content' => $this->systemPrompt()], ['role' => 'user', 'content' => $this->userPrompt($input)]],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException("OpenAI answered {$response->status()}.");   // the key is never put in a message
        }

        return $this->jsonFrom((string) $response->json('choices.0.message.content'));
    }

    public function label(): string
    {
        return "OpenAI {$this->model}";
    }

    public function isAi(): bool
    {
        return true;
    }
}
