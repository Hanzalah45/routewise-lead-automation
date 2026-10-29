<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\Http;

/** Anthropic Messages API. Written from the public API docs and tested with faked responses only. */
class AnthropicQualification implements QualificationProvider
{
    use BuildsQualificationPrompt;

    public function __construct(private readonly string $key, private readonly string $model, private readonly string $url = 'https://api.anthropic.com/v1') {}

    public function qualify(array $input): array
    {
        $response = Http::withHeaders(['x-api-key' => $this->key, 'anthropic-version' => '2023-06-01'])->acceptJson()
            ->timeout((int) config('routewise.ai.timeout_seconds'))
            ->post(rtrim($this->url, '/').'/messages', [
                'model' => $this->model, 'max_tokens' => 400, 'temperature' => 0,
                'system' => $this->systemPrompt(),
                'messages' => [['role' => 'user', 'content' => $this->userPrompt($input)]],
            ]);

        if (! $response->successful()) {
            throw new \RuntimeException("Anthropic answered {$response->status()}.");
        }

        return $this->jsonFrom((string) $response->json('content.0.text'));
    }

    public function label(): string
    {
        return "Anthropic {$this->model}";
    }

    public function isAi(): bool
    {
        return true;
    }
}
