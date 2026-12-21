<?php

namespace App\Modules\Publishing;

use App\Models\Draft;
use App\Models\MockPublication;
use App\Modules\Approval\ApprovalFingerprint;
use Illuminate\Support\Facades\DB;

final class MockPublicationWorker
{
    public function __construct(private readonly ApprovalFingerprint $fingerprint) {}

    public function execute(int $publicationId): void
    {
        DB::transaction(function () use ($publicationId): void {
            // Use the same lock order (draft then publication) as the request
            // path. Nothing leaves the database in this simulation.
            [$draft, $publication] = $this->lockRecords($publicationId);

            if ($draft === null || $publication === null || $publication->status !== 'queued') {
                return;
            }

            $ownerId = (int) $draft->run->conversation->user_id;

            if ($draft->status !== 'publishing'
                || $publication->revision !== $draft->revision
                || $publication->approval_hash !== $draft->approval_hash
                || ! $this->fingerprint->isValid($draft, $ownerId)) {
                $publication->update([
                    'status' => 'blocked',
                    'error' => 'النسخة الحالية لا تطابق الموافقة.',
                ]);
                if ($draft->status === 'publishing') {
                    $draft->update(['status' => 'publish_failed']);
                }

                return;
            }

            $publication->update([
                'status' => 'completed',
                'result' => "mock:{$publication->id}",
                'completed_at' => now(),
                'error' => null,
            ]);
            $draft->update(['status' => 'mock_published']);

            $draft->run->conversation->messages()->create([
                'role' => 'cmo',
                'content' => 'اكتملت محاكاة النشر بعد موافقتك. لم تُرسل أي بيانات أو محتوى إلى LinkedIn أو أي منصة خارجية.',
            ]);
        }, 3);
    }

    public function fail(int $publicationId): void
    {
        DB::transaction(function () use ($publicationId): void {
            [$draft, $publication] = $this->lockRecords($publicationId);

            if ($draft === null || $publication === null || $publication->status !== 'queued') {
                return;
            }

            $publication->update(['status' => 'failed', 'error' => 'انتهت محاولات المحاكاة.']);
            if ($draft->status === 'publishing') {
                $draft->update(['status' => 'publish_failed']);
            }
        });
    }

    private function lockRecords(int $publicationId): array
    {
        $draftId = MockPublication::query()->whereKey($publicationId)->value('draft_id');
        if ($draftId === null) {
            return [null, null];
        }

        return [
            Draft::query()->lockForUpdate()->find($draftId),
            MockPublication::query()->lockForUpdate()->find($publicationId),
        ];
    }
}
