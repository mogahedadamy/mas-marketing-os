<?php

namespace App\Modules\Approval;

use App\Models\Draft;
use App\Modules\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DraftDecisions
{
    public function __construct(
        private readonly ApprovalFingerprint $fingerprint,
        private readonly DraftRevision $revisions,
        private readonly AuditLogService $audit,
    ) {}

    public function approve(int $draftId, int $ownerId, int $revision): int
    {
        return DB::transaction(function () use ($draftId, $ownerId, $revision): int {
            $draft = $this->lockOwnedDraft($draftId, $ownerId);
            $this->revisions->assertCurrent($draft, $revision);

            if ($draft->status === 'approved' && $this->fingerprint->isValid($draft, $ownerId)) {
                return $draft->run->conversation_id;
            }

            $this->requirePending($draft);

            if ($draft->execution_mode === 'linkedin_api'
                && ! str_starts_with((string) $draft->destination_account_key, 'linkedin:org:')
                && $draft->destination_account_key !== app(\App\Modules\LinkedIn\LinkedInCapabilities::class)->personalDestination($ownerId)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['draft' => 'تغيّر الحساب. أعد اختيار الوجهة واحفظ نسخة جديدة.']);
            }
            $hash = $this->fingerprint->calculate($draft, $ownerId);
            $draft->update([
                'status' => 'approved',
                'approval_hash' => $hash,
                'approved_revision' => $draft->revision,
                'approved_by' => $ownerId,
                'approved_at' => now(),
            ]);

            $this->audit->record(
                $ownerId,
                'draft.approved',
                'allowed',
                "تم اعتماد النسخة {$draft->revision} من المسودة #{$draft->id}.",
                'draft',
                $draft->id,
                [
                    'revision' => $draft->revision,
                    'destination' => $draft->destination_account_key ?: 'mock:linkedin',
                    'execution_mode' => $draft->execution_mode ?: 'mock',
                    'scheduled_for' => $draft->scheduled_for?->utc()->toISOString(),
                    'approval_hash_prefix' => substr($hash, 0, 12),
                ],
            );

            return $draft->run->conversation_id;
        });
    }

    public function reject(int $draftId, int $ownerId, int $revision): int
    {
        return DB::transaction(function () use ($draftId, $ownerId, $revision): int {
            $draft = $this->lockOwnedDraft($draftId, $ownerId);
            $this->revisions->assertCurrent($draft, $revision);

            if ($draft->status === 'rejected') {
                return $draft->run->conversation_id;
            }

            $this->requirePending($draft);
            $draft->update([
                'status' => 'rejected',
                'rejected_by' => $ownerId,
                'rejected_at' => now(),
            ]);

            $this->audit->record(
                $ownerId,
                'draft.rejected',
                'blocked',
                "تم رفض النسخة {$draft->revision} من المسودة #{$draft->id}.",
                'draft',
                $draft->id,
                ['revision' => $draft->revision],
            );

            return $draft->run->conversation_id;
        });
    }

    private function lockOwnedDraft(int $draftId, int $ownerId): Draft
    {
        return Draft::query()
            ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->lockForUpdate()->findOrFail($draftId);
    }

    private function requirePending(Draft $draft): void
    {
        if ($draft->status !== 'pending') {
            throw ValidationException::withMessages(['draft' => 'سبق اتخاذ قرار بشأن هذه النسخة.']);
        }
    }
}
