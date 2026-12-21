<?php

namespace App\Modules\Analytics;

use App\Models\PostAnalyticsSnapshot;
use App\Models\Publication;
use App\Modules\Audit\AuditLogService;
use App\Modules\LinkedIn\LinkedInAnalyticsAdapter;
use App\Modules\LinkedIn\LinkedInCapabilities;
use Illuminate\Validation\ValidationException;

final class PostAnalyticsService
{
    public function __construct(
        private readonly LinkedInCapabilities $capabilities,
        private readonly LinkedInAnalyticsAdapter $adapter,
        private readonly AuditLogService $audit,
    ) {}

    public function summary(int $ownerId, int $limit = 20): array
    {
        $permission = $this->capabilities->canReadAnalytics($ownerId);
        $snapshots = PostAnalyticsSnapshot::query()
            ->where('user_id', $ownerId)
            ->latest('fetched_at')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (PostAnalyticsSnapshot $snap): array => [
                'id' => $snap->id,
                'publication_id' => $snap->publication_id,
                'platform' => $snap->platform,
                'external_post_id' => $snap->external_post_id,
                'source' => $snap->source,
                'permission_state' => $snap->permission_state,
                'impressions' => $snap->impressions,
                'members_reached' => $snap->members_reached,
                'reactions' => $snap->reactions,
                'comments' => $snap->comments,
                'reshares' => $snap->reshares,
                'saves' => $snap->saves,
                'fetched_at' => $snap->fetched_at?->utc()->toISOString(),
            ])
            ->all();

        return [
            'permission' => [
                'status' => $permission['status'],
                'allowed' => $permission['allowed'],
                'reason' => $permission['reason'],
            ],
            'has_real_metrics' => collect($snapshots)->contains(fn (array $s): bool => $s['source'] === 'linkedin_api'),
            'snapshots' => $snapshots,
        ];
    }

    public function syncPublication(int $publicationId, int $ownerId): PostAnalyticsSnapshot
    {
        $publication = Publication::query()
            ->where('user_id', $ownerId)
            ->findOrFail($publicationId);

        if ($publication->status !== 'published' || ! is_string($publication->external_post_id) || $publication->external_post_id === '') {
            throw ValidationException::withMessages(['analytics' => 'لا تتوفر تحليلات إلا لمنشور خارجي مؤكد له معرّف رسمي.']);
        }

        $permission = $this->capabilities->canReadAnalytics($ownerId);
        if (! $permission['allowed']) {
            $this->audit->record(
                $ownerId,
                'analytics.sync_blocked',
                'blocked',
                $permission['reason'],
                'publication',
                $publication->id,
                ['code' => $permission['code']],
            );
            throw ValidationException::withMessages(['analytics' => $permission['reason']]);
        }

        $credentials = $this->capabilities->credentialsForAuthorizedCall($ownerId);
        if ($credentials === null) {
            throw ValidationException::withMessages(['analytics' => 'انتهت صلاحية رمز LinkedIn؛ جدّد الربط قبل مزامنة التحليلات.']);
        }

        $result = $this->adapter->fetchPostMetrics($credentials['token'], $publication->external_post_id);
        if (! $result['ok']) {
            $this->audit->record(
                $ownerId,
                'analytics.sync_failed',
                'failed',
                'تعذر قراءة مقاييس المنشور من LinkedIn؛ لم تُسجّل أرقام وهمية.',
                'publication',
                $publication->id,
                ['http_status' => $result['http_status']],
            );
            throw ValidationException::withMessages(['analytics' => 'تعذر قراءة تحليلات المنشور من LinkedIn حاليًا.']);
        }

        $snapshot = PostAnalyticsSnapshot::query()->create([
            'user_id' => $ownerId,
            'publication_id' => $publication->id,
            'platform' => $publication->platform,
            'external_post_id' => $publication->external_post_id,
            'source' => 'linkedin_api',
            'permission_state' => 'supported',
            ...$result['metrics'],
            'fetched_at' => now(),
            'created_at' => now(),
        ]);

        $this->audit->record(
            $ownerId,
            'analytics.synced',
            'completed',
            "تم تحديث إحصاءات المنشور {$publication->external_post_id} من LinkedIn.",
            'publication',
            $publication->id,
            ['source' => 'linkedin_api'],
        );

        return $snapshot;
    }

    /**
     * Records explicitly labeled manual or test-fixture metrics; null values remain null.
     */
    public function recordLabeledSnapshot(int $publicationId, int $ownerId, array $metrics, string $source = 'manual_entry'): PostAnalyticsSnapshot
    {
        if (! in_array($source, ['manual_entry', 'test_fixture'], true)) {
            throw ValidationException::withMessages(['source' => 'مصدر المقاييس غير صالح.']);
        }

        $publication = Publication::query()->where('user_id', $ownerId)->findOrFail($publicationId);
        $postId = $publication->external_post_id ?: "mock:{$publication->id}";

        $clean = [];
        foreach (['impressions', 'members_reached', 'reactions', 'comments', 'reshares', 'saves'] as $field) {
            $value = $metrics[$field] ?? null;
            $clean[$field] = is_int($value) && $value >= 0 ? $value : null;
        }

        $snapshot = PostAnalyticsSnapshot::query()->create([
            'user_id' => $ownerId,
            'publication_id' => $publication->id,
            'platform' => $publication->platform,
            'external_post_id' => $postId,
            'source' => $source,
            'permission_state' => $source === 'manual_entry' ? 'manual_only' : 'needs_permission',
            ...$clean,
            'fetched_at' => now(),
            'created_at' => now(),
        ]);

        $this->audit->record(
            $ownerId,
            'analytics.recorded',
            'completed',
            "تم تسجيل لقطة مقاييس موسومة ({$source}) للعملية #{$publication->id}.",
            'publication',
            $publication->id,
            ['source' => $source],
        );

        return $snapshot;
    }
}
