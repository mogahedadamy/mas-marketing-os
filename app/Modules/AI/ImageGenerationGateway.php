<?php

namespace App\Modules\AI;

use App\Modules\Providers\ResolvedModelTarget;
use App\Modules\Providers\SafeExternalUrl;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Official image generation adapter (OpenAI, OpenRouter/Token Router, Gemini Imagen). Zero retries/redirects. */
final class ImageGenerationGateway
{
    /** @return array{bytes: string, mime: string, ext: string} */
    public function generate(ResolvedModelTarget $target, string $prompt, string $dimensions): array
    {
        $size = match ($dimensions) {
            '1080x1350', '1080x1920' => '1024x1536',
            '1200x627' => '1536x1024',
            default => '1024x1024',
        };

        try {
            $b64 = match ($target->provider) {
                'gemini' => $this->callGemini($target, $prompt),
                'openai', 'openrouter', 'openai_compatible' => $this->callOpenAiCompatible($target, $prompt, $size),
                default => throw new AiFailure(AiFailure::INVALID),
            };
        } catch (Throwable $exception) {
            throw AiFailure::fromProviderException($exception);
        }

        $bytes = base64_decode($b64, true);
        if (! is_string($bytes) || $bytes === '' || strlen($bytes) > 8 * 1024 * 1024) {
            throw new AiFailure(AiFailure::INVALID);
        }

        [$mime, $ext] = $this->detectImageType($bytes);

        return ['bytes' => $bytes, 'mime' => $mime, 'ext' => $ext];
    }

    private function callOpenAiCompatible(ResolvedModelTarget $target, string $prompt, string $size): string
    {
        $base = match ($target->provider) {
            'openai' => 'https://api.openai.com/v1',
            'openrouter' => 'https://openrouter.ai/api/v1',
            default => SafeExternalUrl::validateHttpsBaseUrl((string) $target->baseUrl),
        };

        $response = Http::baseUrl($base)
            ->acceptJson()
            ->withToken($target->apiKey)
            ->withOptions(['allow_redirects' => false, 'verify' => true])
            ->connectTimeout(5)
            ->timeout(45)
            ->post('images/generations', [
                'model' => $target->model,
                'prompt' => $prompt,
                'n' => 1,
                'size' => $size,
                'response_format' => 'b64_json',
            ])
            ->throw();

        $b64 = $response->json('data.0.b64_json');
        if (! is_string($b64) || $b64 === '') {
            throw new AiFailure(AiFailure::INVALID);
        }

        return $b64;
    }

    private function callGemini(ResolvedModelTarget $target, string $prompt): string
    {
        $model = urlencode($target->model);
        $response = Http::baseUrl('https://generativelanguage.googleapis.com/v1beta')
            ->acceptJson()
            ->withHeaders(['x-goog-api-key' => $target->apiKey])
            ->withOptions(['allow_redirects' => false, 'verify' => true])
            ->connectTimeout(5)
            ->timeout(45)
            ->post("models/{$model}:predict", [
                'instances' => [['prompt' => $prompt]],
                'parameters' => ['sampleCount' => 1],
            ])
            ->throw();

        $b64 = $response->json('predictions.0.bytesBase64Encoded');
        if (! is_string($b64) || $b64 === '') {
            throw new AiFailure(AiFailure::INVALID);
        }

        return $b64;
    }

    /** @return array{0: string, 1: string} */
    private function detectImageType(string $bytes): array
    {
        if (str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return ['image/png', 'png'];
        }
        if (str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return ['image/jpeg', 'jpg'];
        }
        if (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }

        throw new AiFailure(AiFailure::INVALID);
    }
}
