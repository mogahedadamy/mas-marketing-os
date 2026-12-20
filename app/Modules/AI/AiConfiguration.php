<?php

namespace App\Modules\AI;

use App\Models\PipelineRun;
use Illuminate\Validation\ValidationException;

final class AiConfiguration
{
    public function mode(): string
    {
        // Unknown modes fail closed, rather than pretending to be mock.
        return config('mas_ai.driver') === 'mock' ? 'mock' : 'ai';
    }

    public function provider(): ?string
    {
        return config('mas_ai.provider') === 'openai' ? 'openai' : null;
    }

    public function model(): ?string
    {
        $model = config('mas_ai.model');

        return is_string($model) && ! str_starts_with(strtolower($model), 'sk-') && ($this->key() === null || ! str_contains($model, $this->key())) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,99}\z/', $model) === 1
            ? $model : null;
    }

    public function key(): ?string
    {
        $key = config('mas_ai.openai_key');

        return is_string($key) && preg_match('/\A[A-Za-z0-9_-]{8,512}\z/', $key) === 1 ? $key : null;
    }

    public function configured(): bool
    {
        return config('mas_ai.driver') === 'ai' && $this->provider() !== null
            && $this->model() !== null && $this->key() !== null;
    }

    public function publicStatus(): array
    {
        return [
            'configured' => $this->configured(),
            'provider' => $this->mode() === 'ai' ? $this->provider() : null,
            'model' => $this->mode() === 'ai' ? $this->model() : null,
        ];
    }

    /** @return array{ai_mode:string,ai_provider:?string,ai_model:?string} */
    public function capture(array $expected): array
    {
        $ai = $this->mode() === 'ai';
        $provider = $ai ? $this->provider() : null;
        $model = $ai ? $this->model() : null;

        if ($ai && ! $this->configured()) {
            throw ValidationException::withMessages(['content' => 'إعدادات مزود الذكاء الاصطناعي غير مكتملة. راجع مسؤول النظام.']);
        }
        if (($ai || isset($expected['expected_mode'])) && (($expected['expected_mode'] ?? null) !== $this->mode()
            || ($expected['expected_provider'] ?? null) !== $provider
            || ($expected['expected_model'] ?? null) !== $model)) {
            throw ValidationException::withMessages(['content' => 'تغيّرت إعدادات المعالجة. حدّث الصفحة وراجع وضع الإرسال قبل المحاولة.']);
        }

        return ['ai_mode' => $this->mode(), 'ai_provider' => $provider, 'ai_model' => $model];
    }

    public function matches(PipelineRun $run): bool
    {
        return $run->ai_mode === 'ai' && $this->configured()
            && $run->ai_provider === $this->provider() && $run->ai_model === $this->model();
    }
}
