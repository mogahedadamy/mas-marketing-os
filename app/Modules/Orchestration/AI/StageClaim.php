<?php

namespace App\Modules\Orchestration\AI;

use App\Modules\AI\AiStage;

/** Captures just one stage's fenced identity, pinned skills and owned text. */
final readonly class StageClaim
{
    public function __construct(
        public int $runId,
        public string $token,
        public AiStage $stage,
        public string $provider,
        public string $model,
        public string $instructions,
        public array $context,
    ) {}
}
