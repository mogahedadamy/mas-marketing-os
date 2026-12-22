<?php

namespace App\Modules\Providers;

final class ProviderCatalog
{
    /** @var array<string, array{id: string, label: string, key_placeholder: string, models_endpoint: string, fallback_models: list<array{id: string, label: string}>}> */
    private const PROVIDERS = [
        'openai' => [
            'id' => 'openai',
            'label' => 'OpenAI',
            'key_placeholder' => 'sk-...',
            'models_endpoint' => 'https://api.openai.com/v1/models',
            'fallback_models' => [
                ['id' => 'gpt-4o-mini', 'label' => 'GPT-4o mini'],
                ['id' => 'gpt-4.1-mini', 'label' => 'GPT-4.1 mini'],
                ['id' => 'gpt-4.1', 'label' => 'GPT-4.1'],
                ['id' => 'gpt-4o', 'label' => 'GPT-4o'],
                ['id' => 'o4-mini', 'label' => 'o4-mini'],
            ],
        ],
        'gemini' => [
            'id' => 'gemini',
            'label' => 'Google Gemini',
            'key_placeholder' => 'AIza...',
            'models_endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
            'fallback_models' => [
                ['id' => 'gemini-2.5-flash', 'label' => 'Gemini 2.5 Flash'],
                ['id' => 'gemini-2.5-pro', 'label' => 'Gemini 2.5 Pro'],
                ['id' => 'gemini-2.0-flash', 'label' => 'Gemini 2.0 Flash'],
            ],
        ],
        'anthropic' => [
            'id' => 'anthropic',
            'label' => 'Anthropic Claude',
            'key_placeholder' => 'sk-ant-...',
            'models_endpoint' => 'https://api.anthropic.com/v1/models',
            'fallback_models' => [
                ['id' => 'claude-sonnet-4-20250514', 'label' => 'Claude Sonnet 4'],
                ['id' => 'claude-3-7-sonnet-latest', 'label' => 'Claude 3.7 Sonnet'],
                ['id' => 'claude-3-5-haiku-latest', 'label' => 'Claude 3.5 Haiku'],
            ],
        ],
        'openrouter' => [
            'id' => 'openrouter',
            'label' => 'OpenRouter',
            'key_placeholder' => 'sk-or-...',
            'models_endpoint' => 'https://openrouter.ai/api/v1/models',
            'fallback_models' => [
                ['id' => 'openai/gpt-4o-mini', 'label' => 'OpenAI: GPT-4o mini'],
                ['id' => 'anthropic/claude-sonnet-4', 'label' => 'Anthropic: Claude Sonnet 4'],
                ['id' => 'google/gemini-2.5-flash', 'label' => 'Google: Gemini 2.5 Flash'],
                ['id' => 'deepseek/deepseek-chat', 'label' => 'DeepSeek: Chat'],
            ],
        ],
        'groq' => [
            'id' => 'groq',
            'label' => 'Groq',
            'key_placeholder' => 'gsk_...',
            'models_endpoint' => 'https://api.groq.com/openai/v1/models',
            'fallback_models' => [
                ['id' => 'llama-3.3-70b-versatile', 'label' => 'Llama 3.3 70B Versatile'],
                ['id' => 'llama-3.1-8b-instant', 'label' => 'Llama 3.1 8B Instant'],
                ['id' => 'mixtral-8x7b-32768', 'label' => 'Mixtral 8x7B'],
            ],
        ],
        'openai_compatible' => [
            'id' => 'openai_compatible',
            'label' => 'مُوجّه مخصص (Token Router / OpenAI-Compatible)',
            'key_placeholder' => 'tr-... أو sk-...',
            'models_endpoint' => '',
            'fallback_models' => [
                ['id' => 'openai/gpt-4o-mini', 'label' => 'openai/gpt-4o-mini'],
                ['id' => 'anthropic/claude-sonnet-4', 'label' => 'anthropic/claude-sonnet-4'],
                ['id' => 'google/gemini-2.5-flash', 'label' => 'google/gemini-2.5-flash'],
            ],
        ],
    ];

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::PROVIDERS);
    }

    public static function isSupported(string $id): bool
    {
        return array_key_exists($id, self::PROVIDERS);
    }

    /** @return list<array{id: string, label: string, key_placeholder: string, models_endpoint: string, fallback_models: list<array{id: string, label: string}>}> */
    public static function all(): array
    {
        return array_values(self::PROVIDERS);
    }

    /** @return list<array{id: string, label: string}> */
    public static function fallbackModels(string $provider): array
    {
        return self::PROVIDERS[$provider]['fallback_models'] ?? [];
    }

    public static function modelsEndpoint(string $provider): ?string
    {
        return self::PROVIDERS[$provider]['models_endpoint'] ?? null;
    }
}
