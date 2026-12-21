<?php

namespace App\Modules\Providers;

use App\Models\ProviderSetting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProviderManagement
{
    public function __construct(private readonly BudgetUsage $usage) {}

    public function policy(?int $ownerId = null, bool $locked = false): ProviderPolicy
    {
        $setting = $ownerId === null ? null : ProviderSetting::query()->where('user_id', $ownerId)->when($locked, fn ($query) => $query->lockForUpdate())->first();
        if ($setting !== null) {
            $key = $this->readKey($setting);
            $provider = $setting->provider ?: 'openai';

            return new ProviderPolicy(
                $ownerId, 'owner', $setting->enabled, ProviderCatalog::isSupported($provider) ? $provider : null,
                ProviderPolicy::validModel($setting->model, $key), $key,
                $setting->monthly_request_limit, $setting->monthly_budget_cents, $setting->per_request_cents, $setting->revision,
            );
        }

        $legacy = config('mas_ai.legacy_enabled') === true;
        $legacyProvider = config('mas_ai.provider');
        $key = $legacy ? ProviderPolicy::validKey(config('mas_ai.openai_key')) : null;

        return new ProviderPolicy(
            $ownerId, $legacy ? 'legacy' : 'none', $legacy,
            $legacy && is_string($legacyProvider) && ProviderCatalog::isSupported($legacyProvider) ? $legacyProvider : null,
            $legacy ? ProviderPolicy::validModel(config('mas_ai.model'), $key) : null,
            $key, $legacy ? (int) config('mas_ai.legacy_monthly_request_limit') : 0,
            $legacy ? (int) config('mas_ai.legacy_monthly_budget_cents') : 0,
            $legacy ? (int) config('mas_ai.legacy_per_request_cents') : 0, 0,
        );
    }

    public function view(int $ownerId): array
    {
        $policy = $this->policy($ownerId);
        $provider = $policy->provider ?? 'openai';

        return [
            'enabled' => $policy->enabled, 'has_key' => $policy->key() !== null,
            'model' => $policy->model, 'provider' => $provider,
            'providers' => ProviderCatalog::all(),
            'fallback_models' => ProviderCatalog::fallbackModels($provider),
            'monthly_request_limit' => $policy->requestLimit, 'monthly_budget_cents' => $policy->budgetCents,
            'per_request_cents' => $policy->perRequestCents,
            'server_allows_live' => config('mas_ai.driver') === 'ai',
            'source' => $policy->source, 'revision' => $policy->revision, 'usage' => $this->usage->view($ownerId, $policy),
        ];
    }

    public function update(int $ownerId, #[\SensitiveParameter] array $data): void
    {
        DB::transaction(function () use ($ownerId, $data): void {
            // Same stable owner row lock used by budget claims, even if no settings row exists yet.
            User::query()->lockForUpdate()->findOrFail($ownerId);
            $setting = ProviderSetting::query()->where('user_id', $ownerId)->lockForUpdate()->first()
                ?? new ProviderSetting(['user_id' => $ownerId]);
            if ((int) $data['expected_revision'] !== (int) $setting->revision) {
                throw ValidationException::withMessages(['expected_revision' => 'تغيّرت إعدادات المزود. حدّث الصفحة قبل الحفظ.']);
            }
            $previousProvider = $setting->exists ? ($setting->provider ?: 'openai') : null;
            $provider = isset($data['provider']) && $data['provider'] !== ''
                ? (string) $data['provider']
                : ($previousProvider ?? 'openai');
            if (! ProviderCatalog::isSupported($provider)) {
                throw ValidationException::withMessages(['provider' => 'مزوّد الذكاء الاصطناعي غير مدعوم.']);
            }
            $key = $setting->exists ? $this->readKey($setting) : null;
            if ($previousProvider !== null && $previousProvider !== $provider && $data['key_action'] === 'keep' && $key !== null) {
                throw ValidationException::withMessages(['api_key' => 'عند تغيير نوع المزوّد، اختر استبدال المفتاح بمفتاح المزوّد الجديد أو حذف المفتاح القديم.']);
            }
            if ($data['key_action'] === 'replace') {
                $key = ProviderPolicy::validKey($data['api_key'] ?? null);
                if ($key === null) {
                    throw ValidationException::withMessages(['api_key' => 'أدخل مفتاح مزود صالحاً عند اختيار الاستبدال.']);
                }
            } elseif ($data['key_action'] === 'remove') {
                $key = null;
            }
            $model = ProviderPolicy::validModel($data['model'] ?? null, $key);
            if (($data['model'] ?? null) !== null && $model === null) {
                throw ValidationException::withMessages(['model' => 'معرّف النموذج غير صالح.']);
            }
            $enabled = (bool) $data['enabled'];
            if ($enabled && ($key === null || $model === null || (int) $data['monthly_request_limit'] === 0
                || (int) $data['monthly_budget_cents'] === 0 || (int) $data['per_request_cents'] === 0
                || (int) $data['per_request_cents'] > (int) $data['monthly_budget_cents'])) {
                throw ValidationException::withMessages(['enabled' => 'يلزم مفتاح ونموذج وحدود تكلفة وطلبات موجبة قبل التفعيل.']);
            }
            $setting->fill([
                'enabled' => $enabled, 'provider' => $provider, 'model' => $model,
                'monthly_request_limit' => $data['monthly_request_limit'],
                'monthly_budget_cents' => $data['monthly_budget_cents'],
                'per_request_cents' => $data['per_request_cents'],
                'revision' => (int) $setting->revision + 1,
            ]);
            // Do not silently erase or rotate existing ciphertext on keep.
            if ($data['key_action'] !== 'keep') {
                $setting->api_key = $key;
            }
            $setting->save();
        }, 3);
    }

    private function readKey(ProviderSetting $setting): ?string
    {
        try {
            return ProviderPolicy::validKey($setting->api_key);
        } catch (DecryptException) {
            // Wrong/rotated encryption key cannot transparently fall back to env.
            return null;
        }
    }
}
