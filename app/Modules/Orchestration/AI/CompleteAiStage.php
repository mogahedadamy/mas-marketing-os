<?php

namespace App\Modules\Orchestration\AI;

use App\Jobs\ProcessPipeline;
use App\Models\PipelineRun;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\StageOutput;
use Illuminate\Support\Facades\DB;

final class CompleteAiStage
{
    public function __construct(
        private readonly StageTasks $tasks,
        private readonly StageFailures $failures,
        private readonly StageOutput $validator,
    ) {}

    public function complete(StageClaim $claim, array $output): void
    {
        $validated = $this->validator->validate($claim->stage, $output);
        DB::transaction(function () use ($claim, $validated): void {
            $run = $this->lockedClaim($claim);
            if ($run === null) {
                return;
            }
            $task = $this->tasks->task($run, $claim->stage);
            if ($task->status !== 'running' || $run->ai_provider !== $claim->provider || $run->ai_model !== $claim->model
                || $this->tasks->skill($task, $claim->stage)->instructions !== $claim->instructions
                || $this->tasks->context($run, $claim->stage) !== $claim->context) {
                $this->failures->stop($run, AiFailure::SKILL);

                return;
            }
            $task->update(['output' => $validated, 'status' => 'completed', 'summary' => $claim->stage->summary()]);
            if ($claim->stage === AiStage::Dialogue) {
                $this->finish($run, $validated['reply'], 'dialogue');
            } elseif ($claim->stage === AiStage::Review) {
                $this->finishReview($run, $validated, $claim->context['draft']);
            } else {
                $run->update(['status' => 'queued', 'claim_token' => null, 'claim_expires_at' => null]);
                ProcessPipeline::dispatch($run->id, $claim->stage->next()->value)->afterCommit();
            }
        }, 3);
    }

    private function finishReview(PipelineRun $run, array $review, string $reviewedDraft): void
    {
        if (! $review['suitable_for_owner_review']) {
            $this->tasks->task($run, AiStage::Review)->update([
                'status' => 'failed', 'summary' => 'المراجعة تحتاج إلى تعديل المحتوى.',
            ]);
            $this->failures->stop($run, AiFailure::REVIEW);

            return;
        }
        $writer = $this->tasks->task($run, AiStage::Write);
        if ($writer->status !== 'completed') {
            throw new AiFailure(AiFailure::SKILL);
        }
        if ($this->validator->validate(AiStage::Write, $writer->output)['draft'] !== $reviewedDraft) {
            throw new AiFailure(AiFailure::SKILL);
        }
        $copy = \App\Modules\Agency\MarketingCopyFormatter::extract($reviewedDraft);
        $run->draft()->create([
            'content' => $reviewedDraft,
            'caption' => $copy['caption'],
            'hashtags' => $copy['hashtags'],
            'revision' => 1,
            'status' => 'pending',
        ]);
        $this->finish($run, 'أنجز الفريق الخطة والكتابة والمراجعة النصية. المسودة بانتظار قرارك. لم يحدث أي نشر.', 'content');
    }

    private function finish(PipelineRun $run, string $reply, string $intent): void
    {
        $run->conversation->messages()->create([
            'role' => 'cmo', 'content' => $reply, 'intent' => $intent, 'source' => 'pipeline',
        ]);
        $run->update(['status' => 'completed', 'error' => null, 'claim_token' => null, 'claim_expires_at' => null]);
        $run->conversation->touch();
    }

    public function fail(StageClaim $claim, string $reason): void
    {
        DB::transaction(function () use ($claim, $reason): void {
            $run = $this->lockedClaim($claim);
            if ($run !== null) {
                $this->failures->stop($run, $reason);
            }
        }, 3);
    }

    private function lockedClaim(StageClaim $claim): ?PipelineRun
    {
        $run = PipelineRun::query()->lockForUpdate()->find($claim->runId);
        if ($run === null || $run->ai_mode !== 'ai' || $run->status !== 'running'
            || $run->claim_token !== $claim->token || $this->failures->expire($run)) {
            return null;
        }

        return $run;
    }
}
