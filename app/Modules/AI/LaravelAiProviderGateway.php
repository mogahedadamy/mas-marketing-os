<?php

namespace App\Modules\AI;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Providers\RoleModelRouter;
use App\Modules\BrandMemory\BrandMemory;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\FinishReason;
use Throwable;

final class LaravelAiProviderGateway implements ProviderGateway
{
    public function __construct(
        private readonly AttemptBudget $budget,
        private readonly BrandMemory $brandMemory,
        private readonly StageOutput $output,
        private readonly RoleModelRouter $router,
        private readonly Dispatcher $events,
    ) {}

    public function generate(string $provider, string $model, AiStage $stage, string $instructions, array $context, int $runId, string $claimToken): array
    {
        $policy = $this->budget->authorizeHttp($runId, $claimToken, $stage, $provider, $model);
        $this->brandMemory->assertCanShare($runId);
        $target = $this->router->resolveForStage((int) $policy->ownerId, $stage, $policy);
        $fallbackKey = (string) $policy->key();
        $activeKey = $target->apiKey;
        $prompt = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($prompt) > 40000
            || str_contains($instructions, $fallbackKey) || str_contains($prompt, $fallbackKey)
            || str_contains($instructions, $activeKey) || str_contains($prompt, $activeKey)) {
            throw new AiFailure(AiFailure::INVALID);
        }
        [$gateway, $sdkProvider] = (new SingleStepProviderFactory($this->events))->make($target->provider, $activeKey, $target->baseUrl);

        try {
            $response = $gateway->generateTextStep(
                $sdkProvider, $target->model, $instructions, [new UserMessage($prompt)], [],
                $stage->schema(new JsonSchemaTypeFactory),
                new TextGenerationOptions(maxSteps: 1, maxTokens: 3000), 20,
                new StepContext(isFinalStep: true),
            );
        } catch (Throwable $exception) {
            // Do not rethrow provider exceptions or leak payloads/keys; emit fixed Arabic diagnosis only.
            throw AiFailure::fromProviderException($exception);
        }
        $statusOk = $target->provider === 'openai' ? $response->raw?->json('status') === 'completed' : true;
        if (! $response->raw?->successful() || ! $statusOk
            || $response->finishReason !== FinishReason::Stop || $response->toolCalls !== []
            || $response->providerToolCalls !== [] || $response->pendingApprovals !== []
            || str_contains($response->text, $fallbackKey) || str_contains($response->text, $activeKey)) {
            throw new AiFailure(AiFailure::INVALID);
        }

        $decoded = $this->output->decode($stage, $response->text);
        if (str_contains($decoded[$stage->field()], $fallbackKey) || str_contains($decoded[$stage->field()], $activeKey)) {
            throw new AiFailure(AiFailure::INVALID);
        }

        return $decoded;
    }
}
