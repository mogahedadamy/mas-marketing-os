<?php

namespace App\Modules\Providers;

final readonly class ProviderPolicy
{
    public const MAX_REQUESTS = 1000000;
    public const MAX_CENTS = 100000000;

    public function __construct(
        public ?int $ownerId,
        public string $source,
        public bool $enabled,
        public ?string $provider,
        public ?string $model,
        #[\SensitiveParameter] private ?string $apiKey,
        public int $requestLimit,
        public int $budgetCents,
        public int $perRequestCents,
        public int $revision,
    ) {}

    public function mode(): string
    {
        if (config('mas_ai.driver') === 'mock' || ($this->source === 'owner' && ! $this->enabled)) {
            return 'mock';
        }

        return 'ai';
    }

    public function ready(): bool
    {
        return config('mas_ai.driver') === 'ai' && $this->enabled && ProviderCatalog::isSupported((string) $this->provider)
            && $this->model !== null && $this->apiKey !== null
            && $this->requestLimit > 0 && $this->requestLimit <= self::MAX_REQUESTS
            && $this->budgetCents > 0 && $this->budgetCents <= self::MAX_CENTS
            && $this->perRequestCents > 0 && $this->perRequestCents <= $this->budgetCents
            && is_string(config('app.key')) && config('app.key') !== '';
    }

    public function key(): ?string
    {
        return $this->apiKey;
    }

    public function version(): ?string
    {
        if (! $this->ready() || $this->mode() !== 'ai') {
            return null;
        }

        // Pins settings and exact credential without storing a secret or plain
        // credential hash in jobs, the database, or browser state.
        return hash_hmac('sha256', json_encode([
            $this->ownerId, $this->source, $this->enabled, $this->provider, $this->model,
            $this->apiKey, $this->requestLimit, $this->budgetCents, $this->perRequestCents, $this->revision,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public static function validKey(mixed $key): ?string
    {
        return is_string($key) && preg_match('/\A[A-Za-z0-9_.:-]{8,512}\z/', $key) === 1 ? $key : null;
    }

    public static function validModel(mixed $model, ?string $key = null): ?string
    {
        return is_string($model) && ! str_starts_with(strtolower($model), 'sk-')
            && ($key === null || ! str_contains($model, $key))
            && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:\/-]{0,99}\z/', $model) === 1 ? $model : null;
    }
}
