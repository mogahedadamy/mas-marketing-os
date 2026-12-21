<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use App\Modules\Orchestration\AI\ClaimAiStage;
use App\Modules\Orchestration\AI\StageClaim;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Providers\AttemptBudget;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AiProviderGatewayTest extends TestCase
{
    use DatabaseMigrations;

    private StageClaim $claim;
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fake-secret-key',
            'mas_ai.legacy_enabled' => true, 'mas_ai.legacy_monthly_request_limit' => 20,
            'mas_ai.legacy_monthly_budget_cents' => 200, 'mas_ai.legacy_per_request_cents' => 10,
        ]);
        Queue::fake();
        $owner = User::create(['name' => 'Gateway fixture', 'email' => 'gateway@example.test', 'password' => 'test-password']);
        $conversation = $owner->conversations()->create(['title' => 'Gateway fixture']);
        $run = app(SubmitWork::class)->submit($conversation, 'Gateway fixture brief', [
            'expected_mode' => 'ai', 'expected_provider' => 'openai', 'expected_model' => 'test-model',
            'expected_settings_version' => app(AiConfiguration::class)->publicStatus($owner->id)['settings_version'],
        ]);
        $this->claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        app(AttemptBudget::class)->dispatch($run->id, $this->claim->token, AiStage::Plan, 'openai', 'test-model');
    }

    public function test_connection_failure_is_sanitized_without_retry(): void
    {
        $count = 0;
        Http::fake(function () use (&$count) {
            $count++;

            return Http::failedConnection('fake-secret-key confidential transport error');
        });
        $this->assertFailure(AiFailure::PROVIDER);
        $this->assertSame(1, $count);
    }

    public function test_redirect_response_cannot_be_treated_as_success_or_followed(): void
    {
        $count = 0;
        Http::fake(function (Request $request) use (&$count) {
            $count++;
            $this->assertSame('https://api.openai.com/v1/responses', $request->url());

            return Http::response($this->response('{"plan":"valid plan"}'), 307, ['Location' => 'https://example.test/redirect']);
        });
        $this->assertFailure(AiFailure::INVALID);
        $this->assertSame(1, $count);
    }

    #[DataProvider('invalidResults')]
    public function test_malformed_truncated_tool_or_credential_outputs_are_rejected(string $text, string $status, bool $tool): void
    {
        $body = $this->response($text, $status);
        if ($tool) {
            array_unshift($body['output'], ['type' => 'function_call', 'name' => 'publish', 'arguments' => '{}', 'id' => 'fc_fake']);
        }
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($body)]);
        $this->assertFailure(AiFailure::INVALID);
        Http::assertSentCount(1);
    }

    public static function invalidResults(): array
    {
        return [
            'malformed JSON' => ['```json {"plan":"unsafe"} ```', 'completed', false],
            'wrong field type' => ['{"plan":["not a string"]}', 'completed', false],
            'oversized text' => [json_encode(['plan' => str_repeat('X', 1601)]), 'completed', false],
            'incomplete response' => ['{"plan":"partial"}', 'incomplete', false],
            'unknown tool' => ['{"plan":"valid"}', 'completed', true],
            'escaped key' => ['{"plan":"fake-\u0073ecret-key"}', 'completed', false],
        ];
    }

    public function test_key_in_input_and_ambient_transaction_are_rejected_before_http(): void
    {
        Http::fake();
        try {
            $this->gateway()->generate('openai', 'test-model', AiStage::Plan, 'instructions', ['request' => ['nested' => 'fake-secret-key']], $this->claim->runId, $this->claim->token);
            $this->fail('Secret must not be sent as user content.');
        } catch (AiFailure $failure) {
            $this->assertSame(AiFailure::INVALID, $failure->getMessage());
        }
        DB::beginTransaction();
        try {
            $this->assertFailure(AiFailure::CONFIGURATION);
        } finally {
            DB::rollBack();
        }
        Http::assertNothingSent();
    }

    public function test_unclaimed_and_replayed_http_dispatches_never_spend(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->response('{"plan":"safe plan"}'))]);
        try {
            $this->gateway()->generate('openai', 'test-model', AiStage::Plan, 'instructions', ['request' => 'brief'], $this->claim->runId, 'wrong-token');
            $this->fail('A call with invalid claim token was allowed.');
        } catch (AiFailure $failure) {
            $this->assertSame(AiFailure::CONFIGURATION, $failure->getMessage());
        }
        Http::assertNothingSent();

        $this->assertSame(['plan' => 'safe plan'], $this->gateway()->generate(
            'openai', 'test-model', AiStage::Plan, 'instructions', ['request' => 'brief'], $this->claim->runId, $this->claim->token,
        ));
        $this->assertFailure(AiFailure::UNCERTAIN);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('provider_attempts', 1);
        $this->assertDatabaseHas('provider_monthly_usage', ['attempts' => 1, 'reserved_cents' => 10]);
    }

    private function assertFailure(string $message): void
    {
        try {
            $this->gateway()->generate('openai', 'test-model', AiStage::Plan, 'instructions', ['request' => 'brief'], $this->claim->runId, $this->claim->token);
            $this->fail('Invalid provider response was accepted.');
        } catch (AiFailure $failure) {
            $this->assertSame($message, $failure->getMessage());
            $this->assertNull($failure->getPrevious());
        }
    }

    private function response(string $text, string $status = 'completed'): array
    {
        return [
            'id' => 'resp_fake', 'model' => 'test-model-snapshot', 'status' => $status,
            'output' => [[
                'id' => 'msg_fake', 'type' => 'message', 'status' => 'completed', 'role' => 'assistant',
                'content' => [['type' => 'output_text', 'text' => $text]],
            ]],
        ];
    }

    private function gateway(): ProviderGateway
    {
        return app(ProviderGateway::class);
    }
}
