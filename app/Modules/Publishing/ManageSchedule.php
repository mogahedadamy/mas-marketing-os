<?php

namespace App\Modules\Publishing;

use App\Models\Draft;
use App\Models\Publication;
use App\Modules\Approval\DraftRevision;
use App\Modules\Approval\EditDraft;
use App\Modules\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageSchedule
{
    public function __construct(
        private readonly EditDraft $editor,
        private readonly DraftRevision $revisions,
        private readonly AuditLogService $audit,
    ) {}

    /**
     * Rescheduling changes a material approval parameter, so it increments draft revision,
     * cancels the pending publication, and requires fresh owner approval.
     */
    public function reschedule(int $publicationId, int $ownerId, string $scheduledForLocal, string $timezone): int
    {
        $publication = Publication::query()
            ->where('user_id', $ownerId)
            ->with('draft')
            ->findOrFail($publicationId);

        if (in_array($publication->status, ['claiming', 'executing', 'published', 'mock_published', 'uncertain'], true)) {
            throw ValidationException::withMessages(['publication' => 'لا يمكن إعادة جدولة عملية قيد التنفيذ أو مكتملة أو غير مؤكدة.']);
        }

        $draft = $publication->draft;
        $conversationId = $this->editor->update($draft->id, $ownerId, [
            'revision' => $draft->revision,
            'content' => $draft->content,
            'execution_mode' => $draft->execution_mode ?: 'mock',
            'destination_account_key' => $draft->destination_account_key,
            'scheduled_for' => $scheduledForLocal,
            'schedule_timezone' => $timezone,
            'change_note' => 'إعادة جدولة الموعد (تتطلب موافقة جديدة)',
        ]);

        $this->audit->record(
            $ownerId,
            'publication.rescheduled',
            'completed',
            "أُلغيت العملية #{$publication->id} وعُدّل الموعد ليتطلب موافقة جديدة.",
            'publication',
            $publication->id,
            ['draft_id' => $draft->id, 'timezone' => $timezone],
        );

        return $conversationId;
    }

    /**
     * Always available even when GlobalKillSwitch is active.
     */
    public function cancel(int $publicationId, int $ownerId): int
    {
        return DB::transaction(function () use ($publicationId, $ownerId): int {
            $draftId = Publication::query()
                ->where('user_id', $ownerId)
                ->whereKey($publicationId)
                ->value('draft_id');

            if ($draftId === null) {
                throw ValidationException::withMessages(['publication' => 'العملية غير موجودة.']);
            }

            $draft = Draft::query()->lockForUpdate()->findOrFail($draftId);
            $publication = Publication::query()
                ->where('user_id', $ownerId)
                ->lockForUpdate()
                ->findOrFail($publicationId);

            if ($publication->status === 'cancelled') {
                return $draft->run->conversation_id;
            }

            if (in_array($publication->status, ['claiming', 'executing', 'published', 'mock_published', 'uncertain'], true)) {
                throw ValidationException::withMessages(['publication' => 'لا يمكن إلغاء عملية بدأ إرسالها بالفعل أو اكتملت.']);
            }

            $publication->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'failure_code' => 'owner_cancelled',
                'error_message' => 'أُلغيت الجدولة بناءً على طلب المالك قبل الإرسال.',
            ]);

            if (in_array($draft->status, ['scheduled', 'publishing'], true) && $draft->revision === $publication->revision) {
                $draft->update(['status' => 'approved']);
            }

            $this->audit->record(
                $ownerId,
                'publication.cancelled',
                'cancelled',
                "تم إلغاء عملية النشر #{$publication->id} قبل الإرسال.",
                'publication',
                $publication->id,
                ['draft_id' => $draft->id, 'revision' => $publication->revision],
            );

            return $draft->run->conversation_id;
        }, 3);
    }

    /**
     * Records manual copy for audit transparency without ever claiming external publication.
     */
    public function recordManualCopy(int $draftId, int $ownerId, int $revision): int
    {
        $draft = Draft::query()
            ->whereHas('run.conversation', fn ($query) => $query->where('user_id', $ownerId))
            ->findOrFail($draftId);

        $this->revisions->assertCurrent($draft, $revision);

        $this->audit->record(
            $ownerId,
            'publication.manual_copied',
            'manual',
            "نسخ المالك النسخة {$draft->revision} من المسودة #{$draft->id} للنشر اليدوي (لم يتم نشر خارجي عبر النظام).",
            'draft',
            $draft->id,
            ['revision' => $draft->revision, 'published_externally' => false],
        );

        return $draft->run->conversation_id;
    }
}
