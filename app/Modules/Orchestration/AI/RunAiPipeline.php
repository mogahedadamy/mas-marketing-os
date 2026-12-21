<?php

namespace App\Modules\Orchestration\AI;

use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Safety\GlobalKillSwitch;
use App\Models\PipelineRun;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RunAiPipeline
{
    public function __construct(
        private readonly ClaimAiStage $claims,
        private readonly CompleteAiStage $checkpoints,
        private readonly ProviderGateway $provider,
        private readonly AttemptBudget $budget,
        private readonly BrandMemory $brandMemory,
        private readonly GlobalKillSwitch $killSwitch,
    ) {}

    public function execute(int $runId, ?string $department): void
    {
        $stage = $department === null ? null : AiStage::tryFrom($department);
        if ($stage === null) {
            return;
        }
        if (DB::transactionLevel() !== 0) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        $claim = $this->claims->claim($runId, $stage);
        if ($claim === null) {
            return;
        }
        try {
            // No DB transaction or lock is held while the provider runs.
            $ownerId = (int) PipelineRun::query()->whereKey($claim->runId)
                ->join('conversations', 'conversations.id', '=', 'pipeline_runs.conversation_id')
                ->value('conversations.user_id');
            if ($this->killSwitch->isPaused($ownerId)) {
                $this->checkpoints->fail($claim, GlobalKillSwitch::PAUSED_MESSAGE);

                return;
            }
            $this->brandMemory->assertCanShare($claim->runId);
            $this->budget->dispatch($claim->runId, $claim->token, $stage, $claim->provider, $claim->model);
            $result = $this->provider->generate($claim->provider, $claim->model, $stage, $claim->instructions, $claim->context, $claim->runId, $claim->token);
        } catch (Throwable $exception) {
            // Unknown exceptions may include provider payloads or secrets.
            // No exception causes automatic retry of a paid request.
            $this->checkpoints->fail($claim, AiFailure::safeMessage($exception));

            return;
        }
        try {
            $this->checkpoints->complete($claim, $result);
        } catch (Throwable $exception) {
            $reason = $exception instanceof AiFailure ? AiFailure::safeMessage($exception) : AiFailure::UNCERTAIN;
            $this->checkpoints->fail($claim, $reason);
        }
    }
}
