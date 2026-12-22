<?php

namespace App\Modules\Providers;

use App\Models\ProviderSetting;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProviderModelDiscovery
{
    public function __construct(private readonly GlobalKillSwitch $killSwitch) {}

    /**
     * @return array{provider: string, models: list<array{id: string, label: string}>, source: string, message: string}
     */
    public function discover(int $ownerId, string $provider, #[\SensitiveParameter] ?string $providedKey = null): array
    {
        if (! ProviderCatalog::isSupported($provider)) {
            throw ValidationException::withMessages(['provider' => 'مزوّد الذكاء الاصطناعي غير مدعوم.']);
        }
        $fallback = ProviderCatalog::fallbackModels($provider);
        if ($this->killSwitch->isPaused($ownerId)) {
            return $this->fallbackResult($provider, $fallback, GlobalKillSwitch::PAUSED_MESSAGE);
        }

        $key = $this->resolveKey($ownerId, $provider, $providedKey);
        if ($key === null) {
            return $this->fallbackResult(
                $provider,
                $fallback,
                'أدخل مفتاح المزوّد لجلب النماذج المتاحة مباشرة من حسابك. هذه قائمة افتراضية مقترحة.',
            );
        }

        try {
            $response = $this->requestModels($provider, $key);
        } catch (Throwable) {
            return $this->fallbackResult(
                $provider,
                $fallback,
                'تعذّر الاتصال بالمزوّد حالياً. يمكنك الاختيار من القائمة الافتراضية أو إدخال المعرّف يدوياً.',
            );
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw ValidationException::withMessages([
                'api_key' => 'رفض المزوّد المفتاح ('.$response->status().'). تأكد من صحة المفتاح ونوع المزوّد المختار.',
            ]);
        }
        if (! $response->successful()) {
            return $this->fallbackResult(
                $provider,
                $fallback,
                'لم يُعِد المزوّد قائمة النماذج (HTTP '.$response->status().'). يمكنك الاختيار من القائمة الافتراضية أو الإدخال يدوياً.',
            );
        }

        $models = $this->parseModels($provider, $response->json(), $key);
        if ($models === []) {
            return $this->fallbackResult(
                $provider,
                $fallback,
                'لم يُعثر على نماذج نصية متاحة في الاستجابة. تم عرض القائمة الافتراضية.',
            );
        }

        return [
            'provider' => $provider,
            'models' => $models,
            'source' => 'live',
            'message' => 'تم جلب '.count($models).' نموذجاً متاحاً من حسابك لدى المزوّد.',
        ];
    }

    /** @return array{provider: string, models: list<array{id: string, label: string}>, source: string, message: string} */
    public function discoverForEndpoint(int $ownerId, string $provider, #[\SensitiveParameter] string $key, ?string $baseUrl = null): array
    {
        if (! ProviderCatalog::isSupported($provider)) {
            throw ValidationException::withMessages(['provider' => 'مزوّد الذكاء الاصطناعي غير مدعوم.']);
        }
        $fallback = ProviderCatalog::fallbackModels($provider);
        if ($this->killSwitch->isPaused($ownerId)) {
            return $this->fallbackResult($provider, $fallback, GlobalKillSwitch::PAUSED_MESSAGE);
        }
        $endpoint = $provider === 'openai_compatible'
            ? SafeExternalUrl::validateHttpsBaseUrl((string) $baseUrl).'/models'
            : ProviderCatalog::modelsEndpoint($provider);

        try {
            $response = $this->requestModels($provider, $key, $endpoint);
        } catch (Throwable) {
            return $this->fallbackResult($provider, $fallback, 'تعذّر الاتصال بالمزوّد حالياً. يمكنك الاختيار من القائمة الافتراضية أو إدخال المعرّف يدوياً.');
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw ValidationException::withMessages([
                'api_key' => 'رفض المزوّد المفتاح ('.$response->status().'). تأكد من صحة المفتاح ونوع المزوّد المختار.',
            ]);
        }
        if (! $response->successful()) {
            return $this->fallbackResult($provider, $fallback, 'لم يُعِد المزوّد قائمة النماذج (HTTP '.$response->status().').');
        }

        $models = $this->parseModels($provider, $response->json(), $key);
        if ($models === []) {
            return $this->fallbackResult($provider, $fallback, 'لم يُعثر على نماذج متاحة في الاستجابة. تم عرض القائمة الافتراضية.');
        }

        return [
            'provider' => $provider,
            'models' => $models,
            'source' => 'live',
            'message' => 'تم جلب '.count($models).' نموذجاً متاحاً من الاتصال.',
        ];
    }

    private function resolveKey(int $ownerId, string $provider, #[\SensitiveParameter] ?string $providedKey): ?string
    {
        if ($providedKey !== null && $providedKey !== '') {
            $valid = ProviderPolicy::validKey($providedKey);
            if ($valid === null) {
                throw ValidationException::withMessages(['api_key' => 'صيغة مفتاح المزوّد غير صالحة.']);
            }

            return $valid;
        }

        $setting = ProviderSetting::query()->where('user_id', $ownerId)->first();
        if ($setting === null || ($setting->provider ?: 'openai') !== $provider) {
            return null;
        }

        try {
            return ProviderPolicy::validKey($setting->api_key);
        } catch (DecryptException) {
            return null;
        }
    }

    private function requestModels(string $provider, #[\SensitiveParameter] string $key, ?string $endpointOverride = null): Response
    {
        $endpoint = $endpointOverride ?? ProviderCatalog::modelsEndpoint($provider);
        $client = Http::acceptJson()
            ->withoutRedirecting()
            ->withOptions(['verify' => true])
            ->connectTimeout(4)
            ->timeout(10);

        return match ($provider) {
            'gemini' => $client->withHeaders(['x-goog-api-key' => $key])->get($endpoint),
            'anthropic' => $client->withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => '2023-06-01',
            ])->get($endpoint),
            default => $client->withToken($key)->get($endpoint),
        };
    }

    /** @return list<array{id: string, label: string}> */
    private function parseModels(string $provider, mixed $payload, #[\SensitiveParameter] string $key): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $items = match ($provider) {
            'openai' => $this->parseOpenAi($payload),
            'gemini' => $this->parseGemini($payload),
            'anthropic' => $this->parseSimpleList($payload, 'display_name'),
            'openrouter' => $this->parseOpenRouter($payload),
            'groq' => $this->parseGroq($payload),
            'openai_compatible' => $this->parseCompatible($payload),
            default => [],
        };

        $clean = [];
        $seen = [];
        $limit = $provider === 'openai_compatible' ? 80 : 60;
        foreach ($items as $item) {
            $id = ProviderPolicy::validModel($item['id'], $key);
            if ($id === null || isset($seen[$id])) {
                continue;
            }
            $label = trim($item['label']);
            if ($label === '' || str_contains($label, $key)) {
                $label = $id;
            }
            $seen[$id] = true;
            $clean[] = ['id' => $id, 'label' => mb_substr($label, 0, 80)];
        }

        return array_slice($clean, 0, $limit);
    }

    /** @return list<array{id: string, label: string}> */
    private function parseCompatible(array $payload): array
    {
        $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $excluded = ['whisper', 'tts', 'embedding', 'moderation', 'audio-'];
        $models = [];
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            if ($id === '' || $this->containsAny(strtolower($id), $excluded)) {
                continue;
            }
            $label = is_string($row['name'] ?? null) ? $row['name']
                : (is_string($row['display_name'] ?? null) ? $row['display_name'] : $id);
            $models[] = ['id' => $id, 'label' => $label];
            if (count($models) >= 80) {
                break;
            }
        }

        return $models;
    }

    /** @return list<array{id: string, label: string}> */
    private function parseOpenAi(array $payload): array
    {
        $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        usort($rows, fn ($a, $b) => (int) ($b['created'] ?? 0) <=> (int) ($a['created'] ?? 0));
        $excluded = ['realtime', 'audio', 'tts', 'whisper', 'embedding', 'image', 'moderation', 'dall-e', 'transcribe', 'search-preview'];
        $allowedPrefixes = ['gpt-', 'o1', 'o3', 'o4', 'chatgpt-'];

        $models = [];
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            $lower = strtolower($id);
            if (! $this->startsWithAny($lower, $allowedPrefixes) || $this->containsAny($lower, $excluded)) {
                continue;
            }
            $models[] = ['id' => $id, 'label' => $id];
        }

        return $models;
    }

    /** @return list<array{id: string, label: string}> */
    private function parseGemini(array $payload): array
    {
        $rows = is_array($payload['models'] ?? null) ? $payload['models'] : [];
        $excluded = ['embedding', 'imagen', 'veo', 'tts', 'aqa'];
        $models = [];
        foreach ($rows as $row) {
            $methods = is_array($row['supportedGenerationMethods'] ?? null) ? $row['supportedGenerationMethods'] : [];
            if (! in_array('generateContent', $methods, true)) {
                continue;
            }
            $name = is_string($row['name'] ?? null) ? $row['name'] : '';
            $id = str_starts_with($name, 'models/') ? substr($name, 7) : $name;
            if ($this->containsAny(strtolower($id), $excluded)) {
                continue;
            }
            $label = is_string($row['displayName'] ?? null) ? $row['displayName'] : $id;
            $models[] = ['id' => $id, 'label' => $label];
        }

        return $models;
    }

    /** @return list<array{id: string, label: string}> */
    private function parseSimpleList(array $payload, string $labelKey): array
    {
        $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $models = [];
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            $label = is_string($row[$labelKey] ?? null) ? $row[$labelKey] : $id;
            $models[] = ['id' => $id, 'label' => $label];
        }

        return $models;
    }

    /** @return list<array{id: string, label: string}> */
    private function parseOpenRouter(array $payload): array
    {
        $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $models = [];
        foreach ($rows as $row) {
            $outputs = $row['architecture']['output_modalities'] ?? null;
            if (is_array($outputs) && ! in_array('text', $outputs, true)) {
                continue;
            }
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            $label = is_string($row['name'] ?? null) ? $row['name'] : $id;
            $models[] = ['id' => $id, 'label' => $label];
            if (count($models) >= 60) {
                break;
            }
        }

        return $models;
    }

    /** @return list<array{id: string, label: string}> */
    private function parseGroq(array $payload): array
    {
        $rows = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $excluded = ['whisper', 'tts', 'guard', 'playai'];
        $models = [];
        foreach ($rows as $row) {
            $id = is_string($row['id'] ?? null) ? $row['id'] : '';
            if ($this->containsAny(strtolower($id), $excluded)) {
                continue;
            }
            $models[] = ['id' => $id, 'label' => $id];
        }

        return $models;
    }

    /** @param list<string> $needles */
    private function startsWithAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_starts_with($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $needles */
    private function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{id: string, label: string}>  $models
     * @return array{provider: string, models: list<array{id: string, label: string}>, source: string, message: string}
     */
    private function fallbackResult(string $provider, array $models, string $message): array
    {
        return ['provider' => $provider, 'models' => $models, 'source' => 'fallback', 'message' => $message];
    }
}
