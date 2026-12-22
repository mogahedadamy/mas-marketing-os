<?php

namespace App\Modules\Providers;

use App\Models\AiProviderConnection;
use App\Modules\Audit\AuditLogService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Validation\ValidationException;

/** Encrypted vault storing multiple named AI provider keys (including Token Router / custom routers). */
final class ProviderConnectionVault
{
    public const MAX_CONNECTIONS = 15;

    public function __construct(
        private readonly ProviderModelDiscovery $discovery,
        private readonly AuditLogService $audit,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(int $ownerId): array
    {
        return AiProviderConnection::query()
            ->where('user_id', $ownerId)
            ->orderBy('label')
            ->get()
            ->map(fn (AiProviderConnection $conn): array => [
                'id' => $conn->id,
                'label' => $conn->label,
                'provider_type' => $conn->provider_type,
                'base_url' => $conn->base_url,
                'has_key' => $this->readKey($conn) !== null,
                'default_model' => $conn->default_model,
                'models' => ! empty($conn->discovered_models)
                    ? $conn->discovered_models
                    : ProviderCatalog::fallbackModels($conn->provider_type),
                'is_active' => $conn->is_active,
                'revision' => $conn->revision,
            ])->all();
    }

    public function create(int $ownerId, #[\SensitiveParameter] array $input): AiProviderConnection
    {
        if (AiProviderConnection::query()->where('user_id', $ownerId)->count() >= self::MAX_CONNECTIONS) {
            throw ValidationException::withMessages(['label' => 'وصلت للحد الأقصى للاتصالات المحفوظة (15 اتصالًا).']);
        }
        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '' || mb_strlen($label) > 120) {
            throw ValidationException::withMessages(['label' => 'اسم الاتصال مطلوب ولا يتجاوز 120 حرفًا.']);
        }
        $type = (string) ($input['provider_type'] ?? '');
        if (! ProviderCatalog::isSupported($type)) {
            throw ValidationException::withMessages(['provider_type' => 'نوع المزوّد غير مدعوم.']);
        }
        $key = ProviderPolicy::validKey($input['api_key'] ?? null);
        if ($key === null) {
            throw ValidationException::withMessages(['api_key' => 'أدخل مفتاح API صالحًا.']);
        }
        $rawBaseUrl = isset($input['base_url']) && trim((string) $input['base_url']) !== ''
            ? trim((string) $input['base_url'])
            : null;
        if ($type === 'openai_compatible' && $rawBaseUrl === null) {
            throw ValidationException::withMessages(['base_url' => 'أدخل رابط HTTPS للخادم المخصص (مثل https://api.tokenrouter.com/v1).']);
        }
        $baseUrl = $rawBaseUrl !== null ? SafeExternalUrl::validateHttpsBaseUrl($rawBaseUrl) : null;
        $defaultModel = isset($input['default_model']) && trim((string) $input['default_model']) !== ''
            ? ProviderPolicy::validModel(trim((string) $input['default_model']), $key)
            : null;

        $conn = AiProviderConnection::query()->create([
            'user_id' => $ownerId,
            'label' => $label,
            'provider_type' => $type,
            'base_url' => $baseUrl,
            'api_key' => $key,
            'default_model' => $defaultModel,
            'discovered_models' => ProviderCatalog::fallbackModels($type),
            'is_active' => true,
            'revision' => 1,
        ]);

        $this->audit->record(
            $ownerId,
            'ai.connection_created',
            'completed',
            "تمت إضافة اتصال مزوّد ({$label} · {$type}) بمفتاح مشفّر.",
            'ai_connection',
            $conn->id,
            ['provider_type' => $type],
        );

        return $conn;
    }

    public function delete(int $ownerId, int $connectionId): void
    {
        $conn = AiProviderConnection::query()->where('user_id', $ownerId)->findOrFail($connectionId);
        $label = $conn->label;
        $conn->delete();

        $this->audit->record($ownerId, 'ai.connection_deleted', 'completed', "تم حذف اتصال المزوّد ({$label}).", 'ai_connection', $connectionId);
    }

    /** @return array{provider: string, models: list<array{id: string, label: string}>, source: string, message: string} */
    public function discoverModels(int $ownerId, int $connectionId): array
    {
        $conn = AiProviderConnection::query()->where('user_id', $ownerId)->findOrFail($connectionId);
        $key = $this->readKey($conn);
        if ($key === null) {
            throw ValidationException::withMessages(['api_key' => 'تعذّر فك تشفير مفتاح هذا الاتصال. أعد إضافته.']);
        }

        $result = $this->discovery->discoverForEndpoint($ownerId, $conn->provider_type, $key, $conn->base_url);
        if ($result['source'] === 'live' && $result['models'] !== []) {
            $conn->update(['discovered_models' => $result['models'], 'revision' => $conn->revision + 1]);
        }

        return $result;
    }

    public function readKey(AiProviderConnection $conn): ?string
    {
        try {
            return ProviderPolicy::validKey($conn->api_key);
        } catch (DecryptException) {
            return null;
        }
    }
}
