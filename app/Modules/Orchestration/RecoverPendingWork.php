<?php

namespace App\Modules\Orchestration;

use App\Jobs\ProcessPipeline;
use App\Jobs\PublishMock;
use App\Models\Draft;
use App\Models\MockPublication;
use App\Models\PipelineRun;
use App\Modules\Approval\ApprovalFingerprint;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RecoverPendingWork
{
    public function __construct(private readonly ApprovalFingerprint $fingerprint) {}

    /**
     * Recover a committed operation even if the process died before its
     * after-commit enqueue. Explicit operator action only; delivery can repeat
     * but the transaction-guarded handlers do not repeat effects.
     */
    public function recover(CarbonInterface $cutoff): array
    {
        $pipelineCount = 0;
        $publicationCount = 0;

        PipelineRun::query()
            ->where(fn (Builder $query) => $this->recoverable($query, $cutoff))
            ->chunkById(100, function ($runs) use ($cutoff, &$pipelineCount): void {
                foreach ($runs as $run) {
                    $pipelineCount += (int) $this->recoverPipeline($run->id, $cutoff);
                }
            });

        MockPublication::query()
            ->where(fn (Builder $query) => $this->recoverable($query, $cutoff))
            ->chunkById(100, function ($publications) use ($cutoff, &$publicationCount): void {
                foreach ($publications as $publication) {
                    $publicationCount += (int) $this->recoverPublication($publication->id, $cutoff);
                }
            });

        return ['pipelines' => $pipelineCount, 'publications' => $publicationCount];
    }

    private function recoverable(Builder $query, CarbonInterface $cutoff): void
    {
        $query->where('status', 'failed')->orWhere(function (Builder $query) use ($cutoff): void {
            $query->where('status', 'queued')->where('updated_at', '<=', $cutoff);
        });
    }

    private function recoverPipeline(int $id, CarbonInterface $cutoff): bool
    {
        return DB::transaction(function () use ($id, $cutoff): bool {
            $run = PipelineRun::query()->lockForUpdate()->find($id);

            if ($run === null || ! $this->isRecoverable($run, $cutoff)) {
                return false;
            }

            $run->update(['status' => 'queued', 'error' => null]);
            $run->touch();
            $run->tasks()->update(['status' => 'queued', 'summary' => 'في انتظار إعادة معالجة المحاكاة.']);
            ProcessPipeline::dispatch($run->id)->afterCommit();

            return true;
        });
    }

    private function recoverPublication(int $id, CarbonInterface $cutoff): bool
    {
        return DB::transaction(function () use ($id, $cutoff): bool {
            $draftId = MockPublication::query()->whereKey($id)->value('draft_id');
            if ($draftId === null) {
                return false;
            }

            $draft = Draft::query()->lockForUpdate()->find($draftId);
            $publication = MockPublication::query()->lockForUpdate()->find($id);

            if ($draft === null || $publication === null || ! $this->isRecoverable($publication, $cutoff)
                || ! in_array($draft->status, ['publish_failed', 'publishing'], true)
                || $publication->revision !== $draft->revision
                || $publication->approval_hash !== $draft->approval_hash
                || ! $this->fingerprint->isValid($draft, (int) $draft->run->conversation->user_id)) {
                return false;
            }

            $publication->update(['status' => 'queued', 'error' => null]);
            $publication->touch();
            $draft->update(['status' => 'publishing']);
            PublishMock::dispatch($publication->id)->afterCommit();

            return true;
        });
    }

    private function isRecoverable(PipelineRun|MockPublication $record, CarbonInterface $cutoff): bool
    {
        return $record->status === 'failed'
            || ($record->status === 'queued' && $record->updated_at->lte($cutoff));
    }
}
