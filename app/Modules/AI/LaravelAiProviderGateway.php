<?php

namespace App\Modules\AI;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Gateway\StepContext;
use Laravel\Ai\Gateway\TextGenerationOptions;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Providers\OpenAiProvider;
use Laravel\Ai\Responses\Data\FinishReason;
use Throwable;

final class LaravelAiProviderGateway implements ProviderGateway
{
    public function __construct(
        private readonly AiConfiguration $config,
        private readonly StageOutput $output,
        private readonly Dispatcher $events,
    ) {}

    public function generate(string $provider, string $model, AiStage $stage, string $instructions, array $context): array
    {
        if (DB::transactionLevel() !== 0 || ! $this->config->configured() || $provider !== 'openai' || $model !== $this->config->model()) {
            throw new AiFailure(AiFailure::CONFIGURATION);
        }
        $key = $this->config->key();
        $prompt = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (strlen($prompt) > 40000 || str_contains($instructions, $key)
            || collect($context)->contains(fn ($value) => is_string($value) && str_contains($value, $key))) {
            throw new AiFailure(AiFailure::INVALID);
        }
        $gateway = new SingleStepOpenAiGateway($this->events);
        $sdkProvider = new OpenAiProvider($gateway, [
            'name' => 'openai', 'driver' => 'openai', 'key' => $key, 'store' => false,
        ], $this->events);

        try {
            $response = $gateway->generateTextStep(
                $sdkProvider, $model, $instructions, [new UserMessage($prompt)], [],
                $stage->schema(new JsonSchemaTypeFactory),
                new TextGenerationOptions(maxSteps: 1, maxTokens: 3000), 20,
                new StepContext(isFinalStep: true),
            );
        } catch (Throwable) {
            // Do not rethrow provider exceptions or persist request/response
            // content, credentials, response headers or SDK event payloads.
            throw new AiFailure(AiFailure::PROVIDER);
        }
        if (! $response->raw?->successful() || $response->raw->json('status') !== 'completed'
            || $response->finishReason !== FinishReason::Stop || $response->toolCalls !== []
            || $response->providerToolCalls !== [] || $response->pendingApprovals !== []
            || str_contains($response->text, $key)) {
            throw new AiFailure(AiFailure::INVALID);
        }

        $decoded = $this->output->decode($stage, $response->text);
        if (str_contains($decoded[$stage->field()], $key)) {
            throw new AiFailure(AiFailure::INVALID);
        }

        return $decoded;
    }
}
