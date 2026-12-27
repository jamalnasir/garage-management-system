<?php

namespace App\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Throwable;

/**
 * Claude, through Anthropic's own PHP library.
 */
class AnthropicModel implements TextModel
{
    public function __construct(private readonly Client $client, private readonly string $model) {}

    public function reply(string $instructions, string $question, int $maxTokens = 2000): AiReply
    {
        try {
            $message = $this->client->beta->messages->create(
                maxTokens: $maxTokens,
                messages: [['role' => 'user', 'content' => $question]],
                model: $this->model,
                system: $instructions,
                // These are short drafting jobs, so the model need not think for long.
                outputConfig: ['effort' => 'low'],
                // If the model declines for policy reasons, let Anthropic retry on its default substitute.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (APIStatusException $e) {
            throw new AiException(match ($e->getType()) {
                'authentication_error', 'permission_error' => 'Anthropic did not accept the API key. Check ANTHROPIC_API_KEY.',
                'rate_limit_error', 'overloaded_error' => 'Anthropic is busy right now. Try again in a minute.',
                'not_found_error' => "Anthropic does not know the model \"{$this->model}\". Check the model name in Settings.",
                default => 'Anthropic could not answer: '.$e->getMessage(),
            }, previous: $e);
        } catch (APIConnectionException $e) {
            throw new AiException('Anthropic could not be reached. Check the internet connection and try again.', previous: $e);
        } catch (Throwable $e) {
            throw new AiException('The assistant failed: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AiException('The assistant declined to answer this one. Write it by hand.');
        }

        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return new AiReply(trim($text), $message->model, $message->usage->inputTokens, $message->usage->outputTokens);
    }
}
