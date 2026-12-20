<?php

namespace App\Modules\AI;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Gateway\OpenAi\OpenAiGateway;
use Laravel\Ai\Providers\Provider;

/** SDK 1.6 gateway, no redirects or transparent retry of a billable request. */
final class SingleStepOpenAiGateway extends OpenAiGateway
{
    protected function client(Provider $provider, ?int $timeout = null): PendingRequest
    {
        return Http::baseUrl('https://api.openai.com/v1')
            ->withToken($provider->providerCredentials()['key'])
            ->withOptions(['allow_redirects' => false, 'verify' => true])
            ->connectTimeout(5)->timeout($timeout ?? 20)
            ->throw();
    }

    protected function withErrorHandling(string $providerName, Closure $callback): mixed
    {
        // The SDK default may retry overload responses. This adapter must
        // never replay a call whose cost or outcome is not known.
        return $callback();
    }

    protected function buildSchemaFormat(array $schema, bool $strict): array
    {
        return parent::buildSchemaFormat($schema, true);
    }
}
