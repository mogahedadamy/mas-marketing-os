<?php

namespace App\Modules\AI;

use App\Models\PipelineRun;
use App\Modules\Providers\ProviderManagement;
use Illuminate\Validation\ValidationException;

final class AiConfiguration
{
    public function __construct(private readonly ProviderManagement $management) {}

    public function mode(?int $ownerId = null): string
    {
        return $this->management->policy($ownerId)->mode();
    }

    public function publicStatus(?int $ownerId = null): array
    {
        $policy = $this->management->policy($ownerId);
        $ai = $policy->mode() === 'ai';

        return [
            'configured' => $policy->ready(),
            'provider' => $ai ? $policy->provider : null,
            'model' => $ai ? $policy->model : null,
            'settings_version' => $policy->version(),
        ];
    }

    /** Capture server-owned settings, never accept credentials or arbitrary routing from browser. */
    public function capture(array $expected, ?int $ownerId = null): array
    {
        $policy = $this->management->policy($ownerId, $ownerId !== null);
        $mode = $policy->mode();
        $ai = $mode === 'ai';
        $provider = $ai ? $policy->provider : null;
        $model = $ai ? $policy->model : null;
        $version = $policy->version();

        if ($ai && ! $policy->ready()) {
            throw ValidationException::withMessages(['content' => 'إعدادات مزود الذكاء الاصطناعي أو الميزانية غير مكتملة.']);
        }
        $versionRequired = $ai;
        if (($ai || isset($expected['expected_mode'])) && (
            ($expected['expected_mode'] ?? null) !== $mode
            || ($expected['expected_provider'] ?? null) !== $provider
            || ($expected['expected_model'] ?? null) !== $model
            || (($versionRequired || isset($expected['expected_settings_version'])) && ($expected['expected_settings_version'] ?? null) !== $version)
        )) {
            throw ValidationException::withMessages(['content' => 'تغيّرت إعدادات المعالجة. حدّث الصفحة وراجع وضع الإرسال قبل المحاولة.']);
        }

        return ['ai_mode' => $mode, 'ai_provider' => $provider, 'ai_model' => $model, 'ai_settings_version' => $ai ? $version : null];
    }
}
