<?php

namespace App\Modules\AI;

/** Text only: neither tools nor side-effecting actions are part of the contract. */
interface ProviderGateway
{
    /** The returned array is untrusted until validated against the selected stage. */
    public function generate(string $provider, string $model, AiStage $stage, string $instructions, array $context, int $runId, string $claimToken): array;
}
