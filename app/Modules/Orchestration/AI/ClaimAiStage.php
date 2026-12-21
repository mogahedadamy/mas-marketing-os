<?php

namespace App\Modules\Orchestration\AI;

use App\Models\PipelineRun;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Safety\GlobalKillSwitch;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ClaimAiStage
{
    public function __construct(
        private readonly StageTasks $tasks,
        private readonly StageFailures $failures,
        private readonly AttemptBudget $budget,
        private readonly GlobalKillSwitch $killSwitch,
    ) {}

    public function claim(int $runId, AiStage $stage): ?StageClaim
    {
        return DB::transaction(function () use ($runId, $stage): ?StageClaim {
            $run = PipelineRun::query()->lockForUpdate()->find($runId);
            if ($run === null || $run->ai_mode !== 'ai' || $this->failures->expire($run) || $run->status !== 'queued') {
                return null;
            }
            $ownerId = (int) $run->conversation()->value('user_id');
            if ($this->killSwitch->isPaused($ownerId)) {
                $this->failures->stop($run, GlobalKillSwitch::PAUSED_MESSAGE);

                return null;
            }
            try {
                if ($this->tasks->next($run) !== $stage) {
                    return null;
                }
                $task = $this->tasks->task($run, $stage);
                $skill = $this->tasks->skill($task, $stage);
                $context = $this->tasks->context($run, $stage);
                $this->budget->reserve($run, $stage);
            } catch (AiFailure $failure) {
                $this->failures->stop($run, AiFailure::safeMessage($failure));

                return null;
            }
            $token = (string) Str::uuid();
            $run->update([
                'status' => 'running', 'claim_token' => $token,
                // Job timeout is 30s and provider timeout is 20s. No expired
                // lease is ever re-claimed to spend another API request.
                'claim_expires_at' => now()->addSeconds(60),
            ]);
            $task->update(['status' => 'running', 'summary' => 'قيد المعالجة النصية.']);

            return new StageClaim($run->id, $token, $stage, $run->ai_provider, $run->ai_model, $skill->instructions, $context);
        }, 3);
    }
}
