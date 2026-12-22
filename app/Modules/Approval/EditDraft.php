<?php

namespace App\Modules\Approval;

use App\Models\Draft;
use App\Models\DraftVersion;
use App\Models\Publication;
use App\Modules\Audit\AuditLogService;
use App\Modules\LinkedIn\LinkedInConnection;
use App\Modules\Platforms\PlatformRegistry;
use App\Modules\Publishing\ScheduleParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EditDraft
{
    public function __construct(
        private readonly DraftRevision $revisions,
        private readonly ScheduleParser $schedules,
        private readonly LinkedInConnection $linkedin,
        private readonly PlatformRegistry $platforms,
        private readonly AuditLogService $audit,
    ) {}

    public function update(int $draftId, int $ownerId, array $input): int
    {
        return DB::transaction(function () use ($draftId, $ownerId, $input): int {
            $draft = Draft::query()
                ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
                ->lockForUpdate()->findOrFail($draftId);

            $this->revisions->assertCurrent($draft, (int) $input['revision']);

            if ($draft->publications()->whereIn('status', ['claiming', 'executing'])->exists()) {
                throw ValidationException::withMessages(['draft' => 'لا يمكن تعديل المسودة أثناء تنفيذ إرسال جارٍ حاليًا.']);
            }

            $platform = (string) ($input['destination_platform'] ?? $draft->destination_platform ?? 'linkedin');
            if (! $this->platforms->isSupported($platform)) {
                throw ValidationException::withMessages(['destination_platform' => 'المنصة غير مدعومة.']);
            }
            $adapter = $this->platforms->get($platform);

            $content = trim((string) ($input['content'] ?? ''));
            $maxChars = $adapter->maxCharacters();
            if ($content === '' || mb_strlen($content) > $maxChars) {
                throw ValidationException::withMessages(['content' => "نص المسودة مطلوب ويجب ألا يتجاوز {$maxChars} حرفًا لمنصة {$adapter->label()}."]);
            }

            $mode = (string) ($input['execution_mode'] ?? $draft->execution_mode ?? 'mock');
            if (! in_array($mode, ['mock', 'linkedin_api', 'manual'], true)) {
                throw ValidationException::withMessages(['execution_mode' => 'وضع التنفيذ غير صالح.']);
            }
            if ($mode === 'linkedin_api' && $platform !== 'linkedin') {
                throw ValidationException::withMessages(['execution_mode' => 'النشر الرسمي المباشر متاح حاليًا لـ LinkedIn فقط؛ اختر النسخ اليدوي أو المحاكاة لهذه المنصة.']);
            }

            $timezone = $this->schedules->validateTimezone((string) ($input['schedule_timezone'] ?? $draft->schedule_timezone ?? 'UTC'));
            $scheduledUtc = $this->schedules->parseFutureUtc($input['scheduled_for'] ?? null, $timezone);
            [$accountKey, $accountLabel] = $this->resolveDestination($ownerId, $platform, $mode, $input['destination_account_key'] ?? null);

            $caption = array_key_exists('caption', $input) ? trim((string) ($input['caption'] ?? '')) : $draft->caption;
            $caption = $caption === '' ? null : ($caption !== null ? mb_substr($caption, 0, 2200) : null);
            $hashtags = array_key_exists('hashtags', $input)
                ? \App\Modules\Agency\MarketingCopyFormatter::parseHashtagsInput($input['hashtags'])
                : ($draft->hashtags ?? null);

            $items = array_key_exists('media', $input)
                ? app(\App\Modules\LinkedIn\MediaLibrary::class)->items($ownerId, $input['media'])
                : ($draft->attachments ?? []);
            if ($items && $platform !== 'linkedin') {
                throw ValidationException::withMessages(['media' => 'أزل المرفقات قبل تغيير المنصة.']);
            }
            $changed = $items != ($draft->attachments ?? []) || $content !== $draft->content
                || $caption !== $draft->caption
                || $hashtags !== ($draft->hashtags ?? null)
                || $platform !== ($draft->destination_platform ?: 'linkedin')
                || $mode !== ($draft->execution_mode ?: 'mock')
                || $accountKey !== ($draft->destination_account_key ?: 'mock:linkedin')
                || $timezone !== ($draft->schedule_timezone ?: 'UTC')
                || $scheduledUtc?->toISOString() !== $draft->scheduled_for?->utc()->toISOString();

            if (! $changed) {
                return $draft->run->conversation_id;
            }

            $this->snapshotIfMissing($draft, $ownerId, 'النسخة السابقة قبل التعديل');

            $nextRevision = $draft->revision + 1;
            $cancelledCount = $this->invalidatePendingPublications($draft);

            $draft->update([
                'attachments' => $items,
                'content' => $content,
                'caption' => $caption,
                'hashtags' => $hashtags,
                'revision' => $nextRevision,
                'status' => 'pending',
                'destination_platform' => $platform,
                'destination_account_key' => $accountKey,
                'destination_account_label' => $accountLabel,
                'execution_mode' => $mode,
                'scheduled_for' => $scheduledUtc,
                'schedule_timezone' => $timezone,
                'approval_hash' => null,
                'approved_revision' => null,
                'approved_by' => null,
                'approved_at' => null,
                'rejected_by' => null,
                'rejected_at' => null,
            ]);

            $this->recordVersion($draft, $ownerId, $input['change_note'] ?? 'تعديل المسودة أو إعدادات النشر');

            $this->audit->record(
                $ownerId,
                'draft.edited',
                'completed',
                "تم حفظ النسخة {$nextRevision} وإلغاء صلاحية الموافقة السابقة.",
                'draft',
                $draft->id,
                [
                    'revision' => $nextRevision,
                    'platform' => $platform,
                    'destination' => $accountKey,
                    'execution_mode' => $mode,
                    'scheduled_for' => $scheduledUtc?->toISOString(),
                    'cancelled_publications' => $cancelledCount,
                ],
            );

            return $draft->run->conversation_id;
        }, 3);
    }

    private function resolveDestination(int $ownerId, string $platform, string $mode, ?string $requestedKey): array
    {
        $label = $this->platforms->get($platform)->label();
        if ($mode === 'mock') {
            return ["mock:{$platform}", "{$label} · محاكاة محلية"];
        }
        if ($mode === 'manual') {
            return ["manual:{$platform}", "{$label} · نسخ ونشر يدوي"];
        }

        $view = $this->linkedin->view($ownerId);
        $name = is_string($view['name'] ?? null) && $view['name'] !== '' ? $view['name'] : 'حسابك الشخصي';
        if (is_string($requestedKey) && preg_match('/^linkedin:org:([1-9][0-9]{0,18})$/D', $requestedKey, $match)) {
            return [$requestedKey, 'LinkedIn · صفحة الشركة رقم '.$match[1]];
        }
        $key = app(\App\Modules\LinkedIn\LinkedInCapabilities::class)->personalDestination($ownerId);
        if ($requestedKey && $requestedKey !== 'linkedin:personal' && $requestedKey !== $key) {
            throw ValidationException::withMessages(['draft' => 'راجع وجهة LinkedIn.']);
        }

        return [$key, "LinkedIn · {$name}"];
    }

    private function snapshotIfMissing(Draft $draft, int $ownerId, string $note): void
    {
        if (! DraftVersion::query()->where('draft_id', $draft->id)->where('revision', $draft->revision)->exists()) {
            $this->recordVersion($draft, $ownerId, $note);
        }
    }

    private function recordVersion(Draft $draft, int $ownerId, ?string $note): void
    {
        DraftVersion::query()->create([
            'draft_id' => $draft->id,
            'revision' => $draft->revision,
            'content' => $draft->content,
            'attachments' => $draft->attachments,
            'content_hash' => hash('sha256', $draft->content),
            'destination_platform' => $draft->destination_platform ?: 'linkedin',
            'destination_account_key' => $draft->destination_account_key ?: 'mock:linkedin',
            'execution_mode' => $draft->execution_mode ?: 'mock',
            'scheduled_for' => $draft->scheduled_for,
            'schedule_timezone' => $draft->schedule_timezone ?: 'UTC',
            'change_note' => $note !== null ? mb_substr(trim($note), 0, 160) : null,
            'created_by' => $ownerId,
            'created_at' => now(),
        ]);
    }

    private function invalidatePendingPublications(Draft $draft): int
    {
        return Publication::query()
            ->where('draft_id', $draft->id)
            ->whereIn('status', ['scheduled', 'queued', 'paused'])
            ->update([
                'status' => 'cancelled',
                'failure_code' => 'approval_invalidated',
                'error_message' => 'أُلغيت العملية لتعديل المسودة أو الوجهة أو الموعد؛ يلزم اعتماد النسخة الجديدة.',
                'cancelled_at' => now(),
            ]);
    }
}
