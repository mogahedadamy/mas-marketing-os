<?php

namespace App\Modules\Publishing;

use App\Jobs\ExecutePublication;
use App\Models\Draft;
use App\Models\Publication;
use App\Modules\Audit\AuditLogService;
use App\Modules\Operations\SystemReadiness;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Support\Facades\DB;

final class PublicationDispatcher
{
    public function __construct(
        private readonly GlobalKillSwitch $killSwitch,
        private readonly AuditLogService $audit,
        private readonly SystemReadiness $readiness,
    ) {}

    /**
     * Evaluates due scheduled/retry publications, enforces missed-window & kill-switch policies,
     * and expires stuck executing claims safely without auto-retrying uncertain external calls.
     */
    public function dispatchDue(): array
    {
        $this->readiness->recordSchedulerHeartbeat();
        $counts = ['queued' => 0, 'missed' => 0, 'paused' => 0, 'expired_uncertain' => 0];
        $graceMinutes = max(1, (int) config('linkedin.schedule_grace_minutes', 15));

        Publication::query()
            ->where('status', 'scheduled')
            ->whereNull('cancelled_at')
            ->where(function ($query): void {
                $now = now()->utc();
                $query->where(function ($q) use ($now): void {
                    $q->whereNotNull('next_retry_at')->where('next_retry_at', '<=', $now);
                })->orWhere(function ($q) use ($now): void {
                    $q->whereNull('next_retry_at')->whereNotNull('scheduled_for')->where('scheduled_for', '<=', $now);
                });
            })
            ->orderBy('id')
            ->limit(100)
            ->pluck('id')
            ->each(function (int $id) use ($graceMinutes, &$counts): void {
                $outcome = $this->processScheduled($id, $graceMinutes);
                if (isset($counts[$outcome])) {
                    $counts[$outcome]++;
                }
            });

        Publication::query()
            ->where('status', 'executing')
            ->whereNotNull('claim_expires_at')
            ->where('claim_expires_at', '<=', now())
            ->pluck('id')
            ->each(function (int $id) use (&$counts): void {
                if ($this->expireStuckClaim($id)) {
                    $counts['expired_uncertain']++;
                }
            });

        return $counts;
    }

    private function processScheduled(int $publicationId, int $graceMinutes): string
    {
        return DB::transaction(function () use ($publicationId, $graceMinutes): string {
            $draftId = Publication::query()->whereKey($publicationId)->value('draft_id');
            if ($draftId === null) {
                return 'skip';
            }

            $draft = Draft::query()->lockForUpdate()->find($draftId);
            $pub = Publication::query()->lockForUpdate()->find($publicationId);
            if ($draft === null || $pub === null || $pub->status !== 'scheduled' || $pub->cancelled_at !== null) {
                return 'skip';
            }

            $now = now()->utc();
            $dueAt = ($pub->next_retry_at ?? $pub->scheduled_for)?->utc();
            if ($dueAt === null || $dueAt->greaterThan($now)) {
                return 'skip';
            }

            if ($pub->execution_mode === 'linkedin_api' && $this->killSwitch->isPaused((int) $pub->user_id)) {
                $pub->update([
                    'status' => 'paused',
                    'failure_code' => 'kill_switch',
                    'error_message' => 'أُوقف الموعد بسبب مفتاح الإيقاف العام؛ لن يُرسل تلقائيًا عند الاستئناف.',
                ]);
                if ($draft->status === 'scheduled') {
                    $draft->update(['status' => 'approved']);
                }

                return 'paused';
            }

            // Missed-schedule policy: never auto-burst overdue posts after prolonged downtime.
            if ($pub->next_retry_at === null && $dueAt->lessThan($now->copy()->subMinutes($graceMinutes))) {
                $pub->update([
                    'status' => 'missed',
                    'failure_code' => 'missed_window',
                    'error_message' => "فات موعد النشر المجدول بأكثر من {$graceMinutes} دقيقة. أعد الجدولة يدويًا بدل الإرسال المتأخر التلقائي.",
                ]);
                if ($draft->status === 'scheduled') {
                    $draft->update(['status' => 'approved']);
                }
                $this->audit->record(
                    (int) $pub->user_id,
                    'publication.missed',
                    'blocked',
                    "توقف الموعد الفائت للعملية #{$pub->id} دون إرسال متأخر تلقائي.",
                    'publication',
                    $pub->id,
                    ['scheduled_for' => $dueAt->toISOString()],
                );

                return 'missed';
            }

            $pub->update(['status' => 'queued', 'next_retry_at' => null]);
            $draft->update(['status' => 'publishing']);
            ExecutePublication::dispatch($pub->id)->afterCommit();

            return 'queued';
        }, 3);
    }

    private function expireStuckClaim(int $publicationId): bool
    {
        return DB::transaction(function () use ($publicationId): bool {
            $draftId = Publication::query()->whereKey($publicationId)->value('draft_id');
            if ($draftId === null) {
                return false;
            }

            $draft = Draft::query()->lockForUpdate()->find($draftId);
            $pub = Publication::query()->lockForUpdate()->find($publicationId);
            if ($draft === null || $pub === null || $pub->status !== 'executing'
                || $pub->claim_expires_at === null || $pub->claim_expires_at->isFuture()) {
                return false;
            }

            $status = $pub->execution_mode === 'linkedin_api' ? 'uncertain' : 'failed';
            $pub->update([
                'status' => $status,
                'claim_token' => null,
                'claim_expires_at' => null,
                'failure_code' => 'claim_expired',
                'error_message' => $status === 'uncertain'
                    ? 'انتهت مهلة حجز العامل لعملية خارجية؛ تحقق من LinkedIn يدويًا قبل أي إعادة نشر.'
                    : 'انتهت مهلة تنفيذ المحاكاة.',
            ]);
            if ($draft->status === 'publishing') {
                $draft->update(['status' => 'publish_failed']);
            }
            $this->audit->record(
                (int) $pub->user_id,
                'publication.claim_expired',
                $status,
                "أُوقف حجز منتهي الصلاحية للعملية #{$pub->id} دون إعادة إرسال تلقائي.",
                'publication',
                $pub->id,
                ['execution_mode' => $pub->execution_mode],
            );

            return true;
        }, 3);
    }
}
