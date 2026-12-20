<?php

namespace App\Modules\Orchestration\AI;

use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RunAiPipeline
{
    public function __construct(
        private readonly ClaimAiStage $claims,
        private readonly CompleteAiStage $checkpoints,
        private readonly ProviderGateway $provider,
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
            $result = $this->provider->generate($claim->provider, $claim->model, $stage, $claim->instructions, $claim->context);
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
