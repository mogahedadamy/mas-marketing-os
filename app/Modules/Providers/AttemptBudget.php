<?php

namespace App\Modules\Providers;

use App\Models\PipelineRun;
use App\Models\ProviderAttempt;
use App\Models\ProviderMonthlyUsage;
use App\Models\User;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use Illuminate\Support\Facades\DB;

final class AttemptBudget
{
    public function __construct(
        private readonly ProviderManagement $management,
        private readonly BudgetUsage $usage,
    ) {}

    /** Caller already holds a fenced run lock; reservation joins its transaction. */
    public function reserve(PipelineRun $run, AiStage $stage): void
    {
        if (DB::transactionLevel() < 1) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        $ownerId = (int) $run->conversation->user_id;
        $policy = $this->lockedPolicy($ownerId, $run);
        if (ProviderAttempt::query()->where('pipeline_run_id', $run->id)->where('stage', $stage->value)->lockForUpdate()->first()) {
            throw new AiFailure(AiFailure::UNCERTAIN);
        }
        $month = $this->usage->month();
        // Current locking read, not a repeatable-read aggregate/snapshot. Same
        // owner row lock serializes distinct runs, updates, and first inserts.
        $counter = ProviderMonthlyUsage::query()->where('user_id', $ownerId)
            ->where('month', $month)->lockForUpdate()->first();
        $attempts = (int) $counter?->attempts;
        $cents = (int) $counter?->reserved_cents;
        if ($attempts >= $policy->requestLimit || $cents > $policy->budgetCents - $policy->perRequestCents) {
            throw new AiFailure(AiFailure::BUDGET);
        }

        ProviderAttempt::query()->create([
            'user_id' => $ownerId, 'pipeline_run_id' => $run->id, 'stage' => $stage->value,
            'month' => $month, 'reserved_cents' => $policy->perRequestCents,
        ]);
        ($counter ?? new ProviderMonthlyUsage(['user_id' => $ownerId, 'month' => $month]))->fill([
            'attempts' => $attempts + 1, 'reserved_cents' => $cents + $policy->perRequestCents,
        ])->save();
    }

    /** Validates the reservation again and fences the one HTTP dispatch, then releases every DB lock. */
    public function dispatch(int $runId, string $token, AiStage $stage, string $provider, string $model): void
    {
        $this->fence($runId, $token, $stage, $provider, $model, false);
    }

    /** The adapter must consume an authorized dispatch exactly once before real HTTP. */
    public function authorizeHttp(int $runId, string $token, AiStage $stage, string $provider, string $model): ProviderPolicy
    {
        return $this->fence($runId, $token, $stage, $provider, $model, true);
    }

    private function fence(int $runId, string $token, AiStage $stage, string $provider, string $model, bool $http): ProviderPolicy
    {
        if (DB::transactionLevel() !== 0) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }

        return DB::transaction(function () use ($runId, $token, $stage, $provider, $model, $http): ProviderPolicy {
            $run = PipelineRun::query()->lockForUpdate()->find($runId);
            if ($run === null || $run->status !== 'running' || $run->claim_token !== $token
                || ! $run->claim_expires_at?->isFuture() || $run->ai_provider !== $provider || $run->ai_model !== $model) {
                throw new AiFailure(AiFailure::CONFIGURATION);
            }
            $ownerId = (int) $run->conversation->user_id;
            $policy = $this->lockedPolicy($ownerId, $run);
            $attempt = ProviderAttempt::query()->where('pipeline_run_id', $runId)->where('stage', $stage->value)
                ->where('user_id', $ownerId)->lockForUpdate()->first();
            if ($attempt === null || $attempt->month !== $this->usage->month()
                || ($http ? ($attempt->dispatched_at === null || $attempt->http_started_at !== null) : $attempt->dispatched_at !== null)) {
                // Never reuse a prior month reservation or retry an uncertain dispatch.
                throw new AiFailure(AiFailure::UNCERTAIN);
            }
            $attempt->update([$http ? 'http_started_at' : 'dispatched_at' => now()]);

            return $policy;
        }, 3);
    }

    private function lockedPolicy(int $ownerId, PipelineRun $run): ProviderPolicy
    {
        if (! User::query()->where('owner_slot', User::OWNER_SLOT)->lockForUpdate()->find($ownerId)) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        $policy = $this->management->policy($ownerId, true);
        if ($run->ai_mode !== 'ai' || ! $policy->ready() || $run->ai_settings_version === null
            || $run->ai_settings_version !== $policy->version() || $run->ai_provider !== $policy->provider
            || $run->ai_model !== $policy->model) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }

        return $policy;
    }
}
