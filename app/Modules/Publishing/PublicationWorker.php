<?php

namespace App\Modules\Publishing;

use App\Models\Draft;
use App\Models\Publication;
use App\Modules\Approval\ApprovalFingerprint;
use App\Modules\Audit\AuditLogService;
use App\Modules\LinkedIn\LinkedInCapabilities;
use App\Modules\LinkedIn\LinkedInDelivery;
use App\Modules\LinkedIn\LinkedInPublishResult;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PublicationWorker
{
    public function __construct(
        private readonly ApprovalFingerprint $fingerprint,
        private readonly GlobalKillSwitch $killSwitch,
        private readonly LinkedInCapabilities $capabilities,
        private readonly LinkedInDelivery $delivery,
        private readonly AuditLogService $audit,
    ) {}

    public function execute(int $publicationId): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new \RuntimeException('PublicationWorker must not execute inside an ambient DB transaction.');
        }

        $claim = $this->claim($publicationId);
        if ($claim === null) {
            return;
        }

        if ($claim['mode'] === 'mock') {
            $this->completeMock($claim);

            return;
        }

        // Phase 2: Execute official LinkedIn API call strictly OUTSIDE any DB transaction or lock.
        $result = $this->delivery->send($claim);

        // Phase 3: Fenced completion guarded by claim_token and cancellation state.
        $this->completeExternal($claim, $result);
    }

    public function handleJobFailure(int $publicationId): void
    {
        DB::transaction(function () use ($publicationId): void {
            [$draft, $pub] = $this->lockPair($publicationId);
            if ($draft === null || $pub === null || ! in_array($pub->status, ['queued', 'executing'], true)) {
                return;
            }

            $isExternalExecuting = $pub->execution_mode === 'linkedin_api' && $pub->status === 'executing';
            $pub->update([
                'status' => $isExternalExecuting ? 'uncertain' : 'failed',
                'failure_code' => $isExternalExecuting ? 'worker_interrupted' : 'job_failed',
                'error_message' => $isExternalExecuting
                    ? 'توقف العامل أثناء إرسال خارجي؛ تحقق من LinkedIn يدويًا قبل أي إعادة نشر.'
                    : 'تعذر إكمال تنفيذ مهمة النشر.',
            ]);
            if (in_array($draft->status, ['publishing', 'scheduled'], true)) {
                $draft->update(['status' => 'publish_failed']);
            }
        }, 3);
    }

    private function claim(int $publicationId): ?array
    {
        return DB::transaction(function () use ($publicationId): ?array {
            [$draft, $pub] = $this->lockPair($publicationId);
            if ($draft === null || $pub === null) {
                return null;
            }

            if ($pub->cancelled_at !== null || ! in_array($pub->status, ['queued', 'scheduled'], true)) {
                return null;
            }

            if ($pub->next_retry_at?->isFuture()) {
                return null;
            }
            // Never execute before scheduled_for UTC.
            if ($pub->scheduled_for !== null && $pub->scheduled_for->utc()->greaterThan(now()->utc())) {
                return null;
            }

            $ownerId = (int) $pub->user_id;

            if ($pub->execution_mode === 'linkedin_api' && $this->killSwitch->isPaused($ownerId)) {
                $this->block($draft, $pub, 'paused', 'kill_switch', GlobalKillSwitch::PAUSED_MESSAGE);

                return null;
            }

            if ($pub->revision !== $draft->revision
                || $pub->approval_hash !== $draft->approval_hash
                || ! $this->fingerprint->isValid($draft, $ownerId)) {
                $this->block($draft, $pub, 'blocked', 'approval_mismatch', 'تغيّرت النسخة أو الوجهة أو الموعد بعد الموافقة؛ أُوقف التنفيذ.');

                return null;
            }

            $credentials = null;
            if ($pub->execution_mode === 'linkedin_api') {
                $check = $this->capabilities->canPublish($ownerId, (string) $draft->destination_account_key);
                if (! $check['allowed']) {
                    $this->block($draft, $pub, 'blocked', $check['code'], $check['reason']);

                    return null;
                }
                $credentials = $this->capabilities->credentialsForAuthorizedCall($ownerId);
                if ($credentials === null) {
                    $this->block($draft, $pub, 'blocked', 'token_expired', 'انتهت صلاحية رمز LinkedIn أو تعذر فك تشفيره؛ استخدم النسخ اليدوي أو جدّد الربط.');

                    return null;
                }
            }

            $claimToken = (string) Str::uuid();
            $pub->update([
                'status' => 'executing',
                'claim_token' => $claimToken,
                'claim_expires_at' => now()->addSeconds($pub->execution_mode === 'linkedin_api' && ($draft->attachments || str_starts_with($draft->destination_account_key, 'linkedin:org:')) ? 95 : 45),
                'attempt_count' => $pub->attempt_count + 1,
                'next_retry_at' => null,
                'failure_code' => null,
                'error_message' => null,
            ]);
            $draft->update(['status' => 'publishing']);

            return [
                'publication_id' => $pub->id,
                'draft_id' => $draft->id,
                'owner_id' => $ownerId,
                'claim_token' => $claimToken,
                'mode' => $pub->execution_mode,
                'content' => $draft->content,
                'target' => $draft->destination_account_key,
                'items' => $draft->attachments ?? [],
                'cipher' => $credentials['cipher'] ?? null,
                'token' => $credentials['token'] ?? '',
                'author_urn' => $credentials['author_urn'] ?? '',
            ];
        }, 3);
    }

    private function completeMock(array $claim): void
    {
        DB::transaction(function () use ($claim): void {
            [$draft, $pub] = $this->lockPair($claim['publication_id']);
            if (! $this->isFencedClaimActive($draft, $pub, $claim['claim_token'])) {
                return;
            }

            $pub->update([
                'status' => 'mock_published',
                'claim_token' => null,
                'claim_expires_at' => null,
                'completed_at' => now(),
                'error_message' => null,
            ]);
            $draft->update(['status' => 'mock_published']);

            $draft->run->conversation->messages()->create([
                'role' => 'cmo',
                'content' => "اكتملت محاكاة النشر المجدولة/الفورية للنسخة {$pub->revision}. لم تُرسل أي بيانات إلى LinkedIn.",
            ]);

            $this->audit->record(
                $claim['owner_id'],
                'publication.mock_completed',
                'completed',
                "اكتملت محاكاة العملية #{$pub->id} دون اتصال خارجي.",
                'publication',
                $pub->id,
                ['draft_id' => $draft->id, 'revision' => $pub->revision],
            );
        }, 3);
    }

    private function completeExternal(array $claim, LinkedInPublishResult $result): void
    {
        DB::transaction(function () use ($claim, $result): void {
            [$draft, $pub] = $this->lockPair($claim['publication_id']);
            if (! $this->isFencedClaimActive($draft, $pub, $claim['claim_token'])) {
                // Late response after cancellation or lease expiration must never overwrite newer state.
                return;
            }

            if ($result->outcome === LinkedInPublishResult::SUCCEEDED) {
                $pub->update([
                    'status' => 'published',
                    'claim_token' => null,
                    'claim_expires_at' => null,
                    'external_post_id' => $result->postId,
                    'external_post_url' => $result->postUrl,
                    'http_status' => $result->httpStatus,
                    'completed_at' => now(),
                    'failure_code' => null,
                    'error_message' => null,
                ]);
                $draft->update(['status' => 'published']);
                $draft->run->conversation->messages()->create([
                    'role' => 'cmo',
                    'content' => "تم نشر النسخة {$pub->revision} عبر واجهة LinkedIn الرسمية. معرّف المنشور: {$result->postId}",
                ]);
                $this->audit->record(
                    $claim['owner_id'],
                    'publication.external_succeeded',
                    'completed',
                    "تم النشر الرسمي للعملية #{$pub->id}.",
                    'publication',
                    $pub->id,
                    ['post_urn' => $result->postId, 'http_status' => $result->httpStatus, 'revision' => $pub->revision],
                );

                return;
            }

            if ($result->outcome === LinkedInPublishResult::RATE_LIMITED && $pub->attempt_count < $pub->max_attempts) {
                $retryAt = now()->addSeconds($result->retryAfterSeconds ?? 300);
                $pub->update([
                    'status' => 'scheduled',
                    'claim_token' => null,
                    'claim_expires_at' => null,
                    'next_retry_at' => $retryAt,
                    'http_status' => $result->httpStatus,
                    'failure_code' => $result->failureCode,
                    'error_message' => $result->safeMessage,
                ]);
                $draft->update(['status' => 'scheduled']);
                $this->audit->record(
                    $claim['owner_id'],
                    'publication.rate_limited',
                    'blocked',
                    "تأجلت محاولة العملية #{$pub->id} احترامًا لحدود LinkedIn (429).",
                    'publication',
                    $pub->id,
                    ['http_status' => 429, 'retry_after' => $result->retryAfterSeconds, 'attempt' => $pub->attempt_count],
                );

                return;
            }

            $terminalStatus = $result->outcome === LinkedInPublishResult::UNCERTAIN ? 'uncertain' : 'failed';
            $pub->update([
                'status' => $terminalStatus,
                'claim_token' => null,
                'claim_expires_at' => null,
                'http_status' => $result->httpStatus,
                'failure_code' => $result->failureCode,
                'error_message' => $result->safeMessage,
            ]);
            $draft->update(['status' => 'publish_failed']);
            $this->audit->record(
                $claim['owner_id'],
                $terminalStatus === 'uncertain' ? 'publication.external_uncertain' : 'publication.external_failed',
                $terminalStatus,
                $result->safeMessage ?? 'تعذر النشر الخارجي.',
                'publication',
                $pub->id,
                ['http_status' => $result->httpStatus, 'failure_code' => $result->failureCode],
            );
        }, 3);
    }

    private function block(Draft $draft, Publication $pub, string $status, string $code, string $message): void
    {
        $pub->update([
            'status' => $status,
            'claim_token' => null,
            'claim_expires_at' => null,
            'failure_code' => $code,
            'error_message' => mb_substr($message, 0, 255),
        ]);
        if (in_array($draft->status, ['publishing', 'scheduled'], true)) {
            $draft->update(['status' => $status === 'paused' ? 'approved' : 'publish_failed']);
        }
        $this->audit->record(
            (int) $pub->user_id,
            'publication.external_blocked',
            'blocked',
            $message,
            'publication',
            $pub->id,
            ['failure_code' => $code, 'revision' => $pub->revision],
        );
    }

    private function isFencedClaimActive(?Draft $draft, ?Publication $pub, string $claimToken): bool
    {
        return $draft !== null
            && $pub !== null
            && $pub->status === 'executing'
            && $pub->cancelled_at === null
            && is_string($pub->claim_token)
            && hash_equals($claimToken, $pub->claim_token);
    }

    private function lockPair(int $publicationId): array
    {
        $draftId = Publication::query()->whereKey($publicationId)->value('draft_id');
        if ($draftId === null) {
            return [null, null];
        }

        return [
            Draft::query()->lockForUpdate()->find($draftId),
            Publication::query()->lockForUpdate()->find($publicationId),
        ];
    }
}
