<?php

namespace App\Modules\Approval;

use App\Models\Draft;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DraftDecisions
{
    public function __construct(
        private readonly ApprovalFingerprint $fingerprint,
        private readonly DraftRevision $revisions,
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

            $draft->update([
                'status' => 'approved',
                'approval_hash' => $this->fingerprint->calculate($draft, $ownerId),
                'approved_revision' => $draft->revision,
                'approved_by' => $ownerId,
                'approved_at' => now(),
            ]);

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
