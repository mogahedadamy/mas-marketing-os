<?php

namespace App\Modules\Publishing;

use App\Jobs\ExecutePublication;
use App\Models\Draft;
use App\Models\Publication;
use App\Modules\Approval\ApprovalFingerprint;
use App\Modules\Approval\DraftRevision;
use App\Modules\Audit\AuditLogService;
use App\Modules\LinkedIn\LinkedInCapabilities;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SchedulePublication
{
    public function __construct(
        private readonly ApprovalFingerprint $fingerprint,
        private readonly DraftRevision $revisions,
        private readonly GlobalKillSwitch $killSwitch,
        private readonly LinkedInCapabilities $capabilities,
        private readonly AuditLogService $audit,
    ) {}

    public function enqueue(int $draftId, int $ownerId, int $revision): Publication
    {
        return DB::transaction(function () use ($draftId, $ownerId, $revision): Publication {
            $draft = Draft::query()
                ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
                ->lockForUpdate()->findOrFail($draftId);

            $this->revisions->assertCurrent($draft, $revision);

            if (! $this->fingerprint->isValid($draft, $ownerId)) {
                throw ValidationException::withMessages(['draft' => 'يجب اعتماد النسخة الحالية بمطابقة النص والوجهة والموعد أولًا.']);
            }

            $mode = $draft->execution_mode ?: 'mock';
            if ($mode === 'manual') {
                throw ValidationException::withMessages(['draft' => 'هذه المسودة مضبوطة للنشر اليدوي. استخدم زر نسخ النص المعتمد.']);
            }
            if (! in_array($mode, ['mock', 'linkedin_api'], true)) {
                throw ValidationException::withMessages(['draft' => 'وضع التنفيذ غير مدعوم.']);
            }

            if ($mode === 'linkedin_api') {
                if ($this->killSwitch->isPaused($ownerId)) {
                    throw ValidationException::withMessages(['draft' => GlobalKillSwitch::PAUSED_MESSAGE]);
                }
                $check = $this->capabilities->canPublish($ownerId, (string) $draft->destination_account_key);
                if (! $check['allowed']) {
                    throw ValidationException::withMessages(['draft' => $check['reason']]);
                }
            }

            $scheduledUtc = $draft->scheduled_for?->utc();
            if ($scheduledUtc !== null && $scheduledUtc->lessThanOrEqualTo(now()->utc())) {
                throw ValidationException::withMessages(['scheduled_for' => 'انتهى موعد الجدولة المحدد في المسودة. عدّل الموعد وأعد الاعتماد.']);
            }

            $idempotencyKey = $this->idempotencyKey($ownerId, $draft);
            $existing = Publication::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return $existing;
            }

            if (! in_array($draft->status, ['approved', 'scheduled'], true)) {
                throw ValidationException::withMessages(['draft' => 'لا يسمح وضع المسودة الحالي بالجدولة أو النشر.']);
            }

            $isScheduled = $scheduledUtc !== null;
            $publication = Publication::query()->create([
                'user_id' => $ownerId,
                'draft_id' => $draft->id,
                'revision' => $draft->revision,
                'approval_hash' => $draft->approval_hash,
                'idempotency_key' => $idempotencyKey,
                'platform' => $draft->destination_platform ?: 'linkedin',
                'destination_account_key' => $draft->destination_account_key ?: 'mock:linkedin',
                'destination_account_label' => $draft->destination_account_label ?: 'LinkedIn · محاكاة محلية',
                'execution_mode' => $mode,
                'status' => $isScheduled ? 'scheduled' : 'queued',
                'scheduled_for' => $scheduledUtc,
                'schedule_timezone' => $draft->schedule_timezone ?: $this->killSwitch->timezone($ownerId),
                'max_attempts' => 3,
            ]);

            $draft->update(['status' => $isScheduled ? 'scheduled' : 'publishing']);

            if (! $isScheduled) {
                ExecutePublication::dispatch($publication->id)->afterCommit();
            }

            $this->audit->record(
                $ownerId,
                $isScheduled ? 'publication.scheduled' : 'publication.queued',
                'allowed',
                $isScheduled
                    ? "تمت جدولة النسخة {$draft->revision} من المسودة #{$draft->id} ({$mode})."
                    : "تم إدراج النسخة {$draft->revision} من المسودة #{$draft->id} للتنفيذ ({$mode}).",
                'publication',
                $publication->id,
                [
                    'draft_id' => $draft->id,
                    'revision' => $draft->revision,
                    'execution_mode' => $mode,
                    'destination' => $publication->destination_account_key,
                    'scheduled_for' => $scheduledUtc?->toISOString(),
                ],
            );

            return $publication;
        }, 3);
    }

    public function idempotencyKey(int $ownerId, Draft $draft): string
    {
        return hash('sha256', json_encode([
            'owner_id' => $ownerId,
            'draft_id' => $draft->id,
            'revision' => $draft->revision,
            'approval_hash' => $draft->approval_hash,
            'execution_mode' => $draft->execution_mode ?: 'mock',
            'destination' => $draft->destination_account_key ?: 'mock:linkedin',
            'scheduled_for' => $draft->scheduled_for?->utc()->toISOString(),
        ], JSON_THROW_ON_ERROR));
    }
}
