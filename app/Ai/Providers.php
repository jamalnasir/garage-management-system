<?php

namespace App\Ai;

use Anthropic\Client;

/**
 * The AI providers a garage can choose between, and the one in use.
 * The provider and model are chosen in Settings; the keys live in the
 * server's environment, like the Stripe and Twilio keys.
 */
class Providers
{
    /**
     * @return array<string, array{label: string, model: ?string, hint: string}>
     */
    public static function all(): array
    {
        return [
            'anthropic' => [
                'label' => 'Anthropic (Claude)',
                'model' => 'claude-opus-5-6',
                'hint' => 'Set ANTHROPIC_API_KEY.',
            ],
            'openai' => [
                'label' => 'OpenAI',
                'model' => null,
                'hint' => 'Set OPENAI_API_KEY and enter a model name from your OpenAI account.',
            ],
            'deepseek' => [
                'label' => 'DeepSeek',
                'model' => 'deepseek-chat',
                'hint' => 'Set DEEPSEEK_API_KEY.',
            ],
            'custom' => [
                'label' => 'Another OpenAI-compatible service',
                'model' => null,
                'hint' => 'Set AI_CUSTOM_URL and, if it needs one, AI_CUSTOM_KEY. Enter the model name the service expects. This is also how to use a model on your own machine.',
            ],
        ];
    }

    /**
     * The provider chosen in Settings, or null when the assistant is off.
     */
    public static function chosen(): ?string
    {
        $provider = config('garage.ai_provider');

        return array_key_exists((string) $provider, self::all()) ? $provider : null;
    }

    public static function model(): ?string
    {
        $provider = self::chosen();

        return $provider === null ? null : (config('garage.ai_model') ?: self::all()[$provider]['model']);
    }

    /**
     * What is still missing before the chosen provider can be used, in
     * words for the Settings page; null when it is ready.
     */
    public static function missing(): ?string
    {
        $provider = self::chosen();

        if ($provider === null) {
            return 'No provider is chosen.';
        }

        $settings = config("services.ai.{$provider}");

        return match (true) {
            $provider === 'custom' && blank($settings['url']) => 'AI_CUSTOM_URL is not set on the server.',
            $provider !== 'custom' && blank($settings['key']) => strtoupper($provider).'_API_KEY is not set on the server.',
            self::model() === null => 'Enter a model name.',
            default => null,
        };
    }

    public static function make(): ?TextModel
    {
        if (self::missing() !== null) {
            return null;
        }

        $provider = self::chosen();
        $settings = config("services.ai.{$provider}");
        $label = self::all()[$provider]['label'];

        return match ($provider) {
            'anthropic' => new AnthropicModel(new Client(apiKey: $settings['key']), self::model()),
            // OpenAI's newer models only take the newer name for the length limit.
            'openai' => new OpenAiCompatibleModel($label, $settings['url'], $settings['key'], self::model(), 'max_completion_tokens'),
            default => new OpenAiCompatibleModel($label, $settings['url'], $settings['key'], self::model()),
        };
    }
}
