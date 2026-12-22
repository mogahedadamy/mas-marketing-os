<?php

namespace App\Modules\Providers;

final readonly class ResolvedModelTarget
{
    public function __construct(
        public string $provider,
        public string $model,
        #[\SensitiveParameter] public string $apiKey,
        public ?string $baseUrl = null,
        public ?string $connectionLabel = null,
        public bool $routed = false,
    ) {}
}
