<?php

namespace App\Modules\Orchestration\AI;

use App\Models\PipelineRun;
use App\Modules\AI\AiFailure;

final class StageFailures
{
    /** Caller holds the run lock. Never requeue any failed or uncertain AI call. */
    public function stop(PipelineRun $run, string $reason): void
    {
        $run->tasks()->whereIn('status', ['running', 'queued'])->update([
            'status' => 'failed',
            'summary' => 'توقفت المعالجة. لا إعادة إرسال تلقائي.',
        ]);
        $run->update([
            'status' => 'failed', 'error' => $reason,
            'claim_token' => null, 'claim_expires_at' => null,
        ]);
    }

    public function expire(PipelineRun $run): bool
    {
        if ($run->ai_mode !== 'ai' || $run->status !== 'running'
            || ($run->claim_expires_at !== null && $run->claim_expires_at->isFuture())) {
            return false;
        }
        $this->stop($run, AiFailure::UNCERTAIN);

        return true;
    }
}
