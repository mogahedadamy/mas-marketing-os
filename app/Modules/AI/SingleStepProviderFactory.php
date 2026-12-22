<?php

namespace App\Modules\AI;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Contracts\Gateway\StepTextGateway;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Gateway\Anthropic\AnthropicGateway;
use Laravel\Ai\Gateway\Gemini\GeminiGateway;
use Laravel\Ai\Gateway\Groq\GroqGateway;
use Laravel\Ai\Gateway\OpenAiCompatible\OpenAiCompatibleGateway;
use Laravel\Ai\Gateway\OpenRouter\OpenRouterGateway;
use Laravel\Ai\Providers\AnthropicProvider;
use Laravel\Ai\Providers\GeminiProvider;
use Laravel\Ai\Providers\GroqProvider;
use Laravel\Ai\Providers\OpenAiCompatibleProvider;
use Laravel\Ai\Providers\OpenAiProvider;
use Laravel\Ai\Providers\OpenRouterProvider;
use Laravel\Ai\Providers\Provider;
use App\Modules\Providers\SafeExternalUrl;

/** Builds single-step, non-retrying, redirect-free SDK adapters for supported providers. */
final class SingleStepProviderFactory
{
    public function __construct(private readonly Dispatcher $events) {}

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    public function make(string $provider, #[\SensitiveParameter] string $key, ?string $baseUrl = null): array
    {
        return match ($provider) {
            'openai' => $this->openAi($key),
            'gemini' => $this->gemini($key),
            'anthropic' => $this->anthropic($key),
            'openrouter' => $this->openRouter($key),
            'groq' => $this->groq($key),
            'openai_compatible' => $this->openAiCompatible($key, (string) $baseUrl),
            default => throw new AiFailure(AiFailure::INVALID),
        };
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function openAiCompatible(#[\SensitiveParameter] string $key, string $baseUrl): array
    {
        $safeBase = SafeExternalUrl::validateHttpsBaseUrl($baseUrl);
        $gateway = new class($this->events, $safeBase) extends OpenAiCompatibleGateway
        {
            public function __construct(Dispatcher $events, private readonly string $safeBase)
            {
                parent::__construct($events);
            }

            protected function client(Provider $provider, ?int $timeout = null): PendingRequest
            {
                return Http::baseUrl($this->safeBase)
                    ->acceptJson()
                    ->withToken($provider->providerCredentials()['key'])
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->connectTimeout(5)->timeout($timeout ?? 20)
                    ->throw();
            }

            protected function withErrorHandling(string $providerName, Closure $callback): mixed
            {
                return $callback();
            }
        };
        $sdkProvider = new OpenAiCompatibleProvider([
            'name' => 'openai_compatible', 'driver' => 'openai_compatible', 'key' => $key, 'url' => $safeBase,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function openAi(#[\SensitiveParameter] string $key): array
    {
        $gateway = new SingleStepOpenAiGateway($this->events);
        $sdkProvider = new OpenAiProvider($gateway, [
            'name' => 'openai', 'driver' => 'openai', 'key' => $key, 'store' => false,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function gemini(#[\SensitiveParameter] string $key): array
    {
        $gateway = new class($this->events) extends GeminiGateway
        {
            protected function client(Provider $provider, ?int $timeout = null): PendingRequest
            {
                return Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
                    ->acceptJson()
                    ->withHeaders(['x-goog-api-key' => $provider->providerCredentials()['key']])
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->connectTimeout(5)->timeout($timeout ?? 20)
                    ->throw();
            }

            protected function withErrorHandling(string $providerName, Closure $callback): mixed
            {
                return $callback();
            }
        };
        $sdkProvider = new GeminiProvider($gateway, [
            'name' => 'gemini', 'driver' => 'gemini', 'key' => $key,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function anthropic(#[\SensitiveParameter] string $key): array
    {
        $gateway = new class($this->events) extends AnthropicGateway
        {
            protected function client(Provider $provider, ?int $timeout = null): PendingRequest
            {
                return Http::baseUrl('https://api.anthropic.com/v1')
                    ->acceptJson()
                    ->withHeaders([
                        'x-api-key' => $provider->providerCredentials()['key'],
                        'anthropic-version' => '2023-06-01',
                    ])
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->connectTimeout(5)->timeout($timeout ?? 20)
                    ->throw();
            }

            protected function withErrorHandling(string $providerName, Closure $callback): mixed
            {
                return $callback();
            }
        };
        $sdkProvider = new AnthropicProvider($gateway, [
            'name' => 'anthropic', 'driver' => 'anthropic', 'key' => $key,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function openRouter(#[\SensitiveParameter] string $key): array
    {
        $gateway = new class($this->events) extends OpenRouterGateway
        {
            protected function client(Provider $provider, ?int $timeout = null): PendingRequest
            {
                return Http::baseUrl('https://openrouter.ai/api/v1')
                    ->acceptJson()
                    ->withToken($provider->providerCredentials()['key'])
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->connectTimeout(5)->timeout($timeout ?? 20)
                    ->throw();
            }

            protected function withErrorHandling(string $providerName, Closure $callback): mixed
            {
                return $callback();
            }
        };
        $sdkProvider = new OpenRouterProvider([
            'name' => 'openrouter', 'driver' => 'openrouter', 'key' => $key,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }

    /** @return array{0: StepTextGateway, 1: TextProvider} */
    private function groq(#[\SensitiveParameter] string $key): array
    {
        $gateway = new class($this->events) extends GroqGateway
        {
            protected function client(Provider $provider, ?int $timeout = null): PendingRequest
            {
                return Http::baseUrl('https://api.groq.com/openai/v1')
                    ->acceptJson()
                    ->withToken($provider->providerCredentials()['key'])
                    ->withOptions(['allow_redirects' => false, 'verify' => true])
                    ->connectTimeout(5)->timeout($timeout ?? 20)
                    ->throw();
            }

            protected function withErrorHandling(string $providerName, Closure $callback): mixed
            {
                return $callback();
            }
        };
        $sdkProvider = new GroqProvider([
            'name' => 'groq', 'driver' => 'groq', 'key' => $key,
        ], $this->events);

        return [$gateway, $sdkProvider];
    }
}
