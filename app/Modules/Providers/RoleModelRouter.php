<?php

namespace App\Modules\Providers;

use App\Models\AgentModelRoute;
use App\Models\AiProviderConnection;
use App\Modules\AI\AiStage;
use App\Modules\Audit\AuditLogService;
use Illuminate\Validation\ValidationException;

/** Maps each internal agency role to a specific vault connection and model (1 key → many models or separate keys). */
final class RoleModelRouter
{
    /** @var list<array{key: string, label: string, description: string}> */
    public const ROLES = [
        ['key' => 'cmo', 'label' => 'مدير الوكالة والتخطيط (CMO)', 'description' => 'يقود التخطيط والاستراتيجية والحوار وتوجيه الفرق.'],
        ['key' => 'writer', 'label' => 'قسم التسويق والكتابة (Writer)', 'description' => 'يكتب النص والكابشن والهاشتاغات التسويقية لكل منصة.'],
        ['key' => 'reviewer', 'label' => 'قسم الجودة والامتثال (Reviewer)', 'description' => 'يراجع المسودة ويتأكد من الدقة والأسلوب قبل عرضها عليك.'],
        ['key' => 'creative_director', 'label' => 'فريق التصميم الجرافيكي (Brief)', 'description' => 'يحوّل الفكرة إلى بريف تصميم بالمقاس واللغة والشرائح.'],
        ['key' => 'poster_designer', 'label' => 'مودل تصميم البوسترات (Images)', 'description' => 'ينتج البوستر النهائي للسوشيال ميديا من البريف (مثل OpenAI Images / Imagen / Router).'],
        ['key' => 'community', 'label' => 'قسم إدارة المجتمع (Community)', 'description' => 'يصنّف التعليقات ويقترح ردودًا متوازنة بانتظار موافقتك.'],
    ];

    public function __construct(
        private readonly ProviderConnectionVault $vault,
        private readonly AuditLogService $audit,
    ) {}

    /** @return list<array{key: string, label: string, description: string}> */
    public static function roles(): array
    {
        return self::ROLES;
    }

    public static function isValidRole(string $key): bool
    {
        return in_array($key, array_column(self::ROLES, 'key'), true);
    }

    /** @return list<array<string, mixed>> */
    public function list(int $ownerId): array
    {
        $saved = AgentModelRoute::query()
            ->where('user_id', $ownerId)
            ->with('connection:id,label,provider_type')
            ->get()
            ->keyBy('role_key');

        return array_map(function (array $role) use ($saved): array {
            /** @var AgentModelRoute|null $route */
            $route = $saved->get($role['key']);

            return [
                'role_key' => $role['key'],
                'label' => $role['label'],
                'description' => $role['description'],
                'connection_id' => $route?->connection_id,
                'connection_label' => $route?->connection?->label,
                'provider_type' => $route?->connection?->provider_type,
                'model' => $route?->model,
                'is_enabled' => $route ? $route->is_enabled : true,
            ];
        }, self::ROLES);
    }

    public function saveRoute(int $ownerId, string $roleKey, ?int $connectionId, ?string $model, bool $isEnabled = true): AgentModelRoute
    {
        if (! self::isValidRole($roleKey)) {
            throw ValidationException::withMessages(['role_key' => 'الدور غير مدعوم.']);
        }
        $cleanModel = null;
        if ($connectionId !== null) {
            $conn = AiProviderConnection::query()->where('user_id', $ownerId)->findOrFail($connectionId);
            $cleanModel = $model !== null && trim($model) !== ''
                ? ProviderPolicy::validModel(trim($model), $this->vault->readKey($conn))
                : $conn->default_model;
            if ($cleanModel === null) {
                throw ValidationException::withMessages(['model' => 'اختر معرّف مودل صالحًا لهذا الدور.']);
            }
        }

        $route = AgentModelRoute::query()->updateOrCreate(
            ['user_id' => $ownerId, 'role_key' => $roleKey],
            ['connection_id' => $connectionId, 'model' => $cleanModel, 'is_enabled' => $isEnabled],
        );

        $this->audit->record(
            $ownerId,
            'ai.role_routed',
            'completed',
            "تم تحديث توكيل الدور ({$roleKey}) إلى المودل ".($cleanModel ?? 'الافتراضي').'.',
            'agent_route',
            $route->id,
            ['role_key' => $roleKey, 'connection_id' => $connectionId, 'model' => $cleanModel],
        );

        return $route;
    }

    public function resolveForRole(int $ownerId, string $roleKey, ?ProviderPolicy $fallback = null): ?ResolvedModelTarget
    {
        $route = AgentModelRoute::query()
            ->where('user_id', $ownerId)
            ->where('role_key', $roleKey)
            ->where('is_enabled', true)
            ->with('connection')
            ->first();

        if ($route !== null && $route->connection !== null && $route->connection->is_active && $route->model !== null) {
            $key = $this->vault->readKey($route->connection);
            if ($key !== null) {
                return new ResolvedModelTarget(
                    provider: $route->connection->provider_type,
                    model: $route->model,
                    apiKey: $key,
                    baseUrl: $route->connection->base_url,
                    connectionLabel: $route->connection->label,
                    routed: true,
                );
            }
        }

        if ($fallback !== null && $fallback->provider !== null && $fallback->model !== null && $fallback->key() !== null) {
            return new ResolvedModelTarget(
                provider: $fallback->provider,
                model: $fallback->model,
                apiKey: $fallback->key(),
                baseUrl: null,
                connectionLabel: 'الإعداد الرئيسي',
                routed: false,
            );
        }

        return null;
    }

    public function resolveForStage(int $ownerId, AiStage $stage, ProviderPolicy $fallback): ResolvedModelTarget
    {
        $roleKey = match ($stage) {
            AiStage::Plan, AiStage::Dialogue => 'cmo',
            AiStage::Write => 'writer',
            AiStage::Review => 'reviewer',
        };

        return $this->resolveForRole($ownerId, $roleKey, $fallback)
            ?? new ResolvedModelTarget((string) $fallback->provider, (string) $fallback->model, (string) $fallback->key());
    }
}
