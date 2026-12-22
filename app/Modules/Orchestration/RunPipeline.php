<?php

namespace App\Modules\Orchestration;

use App\Models\PipelineRun;
use App\Models\Task;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Orchestration\AI\RunAiPipeline;
use App\Modules\Skills\SkillsCatalog;
use Illuminate\Support\Facades\DB;

final class RunPipeline
{
    public function __construct(
        private readonly MockContentWriter $writer,
        private readonly SkillsCatalog $skills,
        private readonly RunAiPipeline $ai,
        private readonly BrandMemory $brandMemory,
    ) {}

    public function execute(int $runId, ?string $department = null): void
    {
        $mode = PipelineRun::query()->whereKey($runId)->value('ai_mode');
        if ($mode === 'ai') {
            $this->ai->execute($runId, $department);

            return;
        }
        if ($mode !== 'mock' || $department !== null) {
            return;
        }
        DB::transaction(function () use ($runId): void {
            $run = PipelineRun::query()->lockForUpdate()->find($runId);

            if ($run === null || $run->ai_mode !== 'mock' || $run->status !== 'queued') {
                return;
            }

            // All mock stages and their outputs commit together. A retried
            // delivery can never create a second draft or second CMO response.
            $planner = $this->requireTask($run, 'CMO', 'mock.plan');
            $writer = $this->requireTask($run, 'Writer', 'mock.write-draft');
            $reviewer = $this->requireTask($run, 'Reviewer', 'mock.review-draft');

            $planner->update([
                'status' => 'completed',
                'summary' => 'الخطة التجريبية: صياغة نص ثم مراجعته.',
            ]);

            $draftContent = $this->writer->write($run->message->content, $this->brandMemory->forMock($run));
            $copy = \App\Modules\Agency\MarketingCopyFormatter::extract($draftContent);
            $run->draft()->create([
                'content' => $draftContent,
                'caption' => $copy['caption'],
                'hashtags' => $copy['hashtags'],
                'revision' => 1,
                'status' => 'pending',
            ]);

            $writer->update([
                'status' => 'completed',
                'summary' => 'تم إعداد المسودة التجريبية دون استدعاء خارجي.',
            ]);

            $reviewer->update([
                'status' => 'completed',
                'summary' => 'المسودة محاكاة محلية وتنتظر موافقة المالك.',
            ]);

            $run->conversation->messages()->create([
                'role' => 'cmo',
                'content' => 'أنجز فريق المحاكاة مهام الخطة والكتابة والمراجعة. المسودة بانتظار قرارك. لم يحدث أي نشر.',
            ]);

            $run->update(['status' => 'completed', 'error' => null]);
            $run->conversation->touch();
        }, 3);
    }

    private function requireTask(PipelineRun $run, string $department, string $action): Task
    {
        $task = $run->tasks()->where('department', $department)->firstOrFail();
        $this->skills->assertAllowedAction($task->skill_key, $task->skill_version, $department, $action);

        return $task;
    }

    public function fail(int $runId): void
    {
        DB::transaction(function () use ($runId): void {
            $run = PipelineRun::query()->lockForUpdate()->find($runId);

            if ($run === null || $run->ai_mode !== 'mock' || $run->status !== 'queued') {
                return;
            }

            $run->update(['status' => 'failed', 'error' => 'انتهت محاولات معالجة المحاكاة.']);
            $run->tasks()->where('status', 'queued')->update([
                'status' => 'failed',
                'summary' => 'تعذرت معالجة المهمة. يمكن لمسؤول التشغيل إعادة المحاولة.',
            ]);
        });
    }
}
