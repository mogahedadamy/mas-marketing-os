<?php

namespace App\Modules\Publishing;

use App\Jobs\PublishMock;
use App\Models\Draft;
use App\Modules\Approval\ApprovalFingerprint;
use App\Modules\Approval\DraftRevision;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RequestMockPublication
{
    public function __construct(
        private readonly ApprovalFingerprint $fingerprint,
        private readonly DraftRevision $revisions,
    ) {}

    public function request(int $draftId, int $ownerId, int $revision): int
    {
        return DB::transaction(function () use ($draftId, $ownerId, $revision): int {
            $draft = Draft::query()
                ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
                ->lockForUpdate()->findOrFail($draftId);
            $this->revisions->assertCurrent($draft, $revision);

            if (! $this->fingerprint->isValid($draft, $ownerId)) {
                throw ValidationException::withMessages(['draft' => 'يجب اعتماد النسخة الحالية أولاً.']);
            }

            // A request replay does not add another queue job or publication.
            if (in_array($draft->status, ['publishing', 'mock_published', 'publish_failed'], true)
                && $draft->publication()->exists()) {
                if ($draft->status === 'publish_failed') {
                    throw ValidationException::withMessages(['draft' => 'تعذرت المحاكاة السابقة. اطلب استعادة المهمة من مسؤول التشغيل.']);
                }

                return $draft->run->conversation_id;
            }

            if ($draft->status !== 'approved') {
                throw ValidationException::withMessages(['draft' => 'لا يسمح وضع المسودة الحالي بمحاكاة النشر.']);
            }

            $publication = $draft->publication()->create([
                'revision' => $draft->revision,
                'approval_hash' => $draft->approval_hash,
                'status' => 'queued',
            ]);

            $draft->update(['status' => 'publishing']);
            PublishMock::dispatch($publication->id)->afterCommit();

            return $draft->run->conversation_id;
        });
    }
}
