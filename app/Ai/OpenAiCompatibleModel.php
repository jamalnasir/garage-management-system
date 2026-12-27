<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Any provider that accepts OpenAI's chat format: OpenAI itself,
 * DeepSeek, and many others, including models run on the garage's own
 * machine. Only the address, key and model name differ.
 */
class OpenAiCompatibleModel implements TextModel
{
    public function __construct(
        private readonly string $provider,
        private readonly string $baseUrl,
        private readonly ?string $key,
        private readonly string $model,
        private readonly string $limitField = 'max_tokens',
    ) {}

    public function reply(string $instructions, string $question, int $maxTokens = 2000): AiReply
    {
        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->when(filled($this->key), fn ($http) => $http->withToken($this->key))
                ->acceptJson()
                ->timeout(45)
                ->post('chat/completions', [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $instructions],
                        ['role' => 'user', 'content' => $question],
                    ],
                    $this->limitField => $maxTokens,
                ]);
        } catch (ConnectionException $e) {
            throw new AiException("{$this->provider} could not be reached. Check the address and the internet connection.", previous: $e);
        }

        if ($response->failed()) {
            throw new AiException(match ($response->status()) {
                401, 403 => "{$this->provider} did not accept the API key.",
                404 => "{$this->provider} does not know the model \"{$this->model}\". Check the model name in Settings.",
                429 => "{$this->provider} is busy or the account is out of credit. Try again in a minute.",
                default => "{$this->provider} could not answer (error {$response->status()}): ".str($response->json('error.message') ?? $response->body())->limit(200),
            });
        }

        $text = $response->json('choices.0.message.content');

        if (! is_string($text) || trim($text) === '') {
            throw new AiException("{$this->provider} sent back an empty answer. Try again.");
        }

        return new AiReply(
            trim($text),
            (string) ($response->json('model') ?? $this->model),
            (int) $response->json('usage.prompt_tokens', 0),
            (int) $response->json('usage.completion_tokens', 0),
        );
    }
}
