<?php

namespace Tests\Feature;

use App\Models\AgentModelRoute;
use App\Models\AiProviderConnection;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use App\Modules\Operations\WorkspaceBackup;
use App\Modules\Orchestration\AI\ClaimAiStage;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Providers\ProviderManagement;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrchestratorDelegationAndErrorsTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'delegation@example.test',
            'password' => 'fixture-password',
        ]);
        $this->actingAs($this->owner);
    }

    #[DataProvider('diagnosticCodes')]
    public function test_provider_http_errors_map_to_clear_secret_free_arabic_messages(int $status, string $expected): void
    {
        $secret = 'sk-fixture-diag-secret-777';
        config([
            'mas_ai.driver' => 'ai',
            'mas_ai.legacy_enabled' => true,
            'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'gpt-4o-mini',
            'mas_ai.openai_key' => $secret,
            'mas_ai.legacy_monthly_request_limit' => 20,
            'mas_ai.legacy_monthly_budget_cents' => 200,
            'mas_ai.legacy_per_request_cents' => 10,
        ]);

        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(['error' => ['message' => "leaked {$secret}"]], $status),
        ]);

        $conversation = $this->owner->conversations()->create(['title' => 'Diag test']);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب خطة', [
            'expected_mode' => 'ai',
            'expected_provider' => 'openai',
            'expected_model' => 'gpt-4o-mini',
            'expected_settings_version' => app(AiConfiguration::class)->publicStatus($this->owner->id)['settings_version'],
        ]);
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, 'openai', 'gpt-4o-mini');

        try {
            app(ProviderGateway::class)->generate('openai', 'gpt-4o-mini', AiStage::Plan, 'Return JSON.', ['brief' => 'x'], $run->id, $claim->token);
            $this->fail('Expected AiFailure to be thrown.');
        } catch (AiFailure $failure) {
            $this->assertSame($expected, $failure->getMessage());
            $this->assertStringNotContainsString($secret, $failure->getMessage());
            $this->assertNull($failure->getPrevious());
        }
    }

    public static function diagnosticCodes(): array
    {
        return [
            '401 auth' => [401, AiFailure::AUTH],
            '403 forbidden' => [403, AiFailure::AUTH],
            '402 credits' => [402, AiFailure::CREDITS],
            '404 model missing' => [404, AiFailure::MODEL_NOT_FOUND],
            '429 rate limit' => [429, AiFailure::RATE_LIMIT],
            '503 server error' => [503, AiFailure::SERVER_ERROR],
        ];
    }

    public function test_token_router_single_key_multi_model_delegation_and_ssrf_guard(): void
    {
        // Reject insecure http:// and localhost / IP base URLs.
        $this->post(route('settings.connections.store'), [
            'label' => 'Bad HTTP',
            'provider_type' => 'openai_compatible',
            'base_url' => 'http://api.tokenrouter.example/v1',
            'api_key' => 'tr-fixture-key-12345',
        ])->assertSessionHasErrors('base_url');

        $this->post(route('settings.connections.store'), [
            'label' => 'Bad Localhost',
            'provider_type' => 'openai_compatible',
            'base_url' => 'https://localhost/v1',
            'api_key' => 'tr-fixture-key-12345',
        ])->assertSessionHasErrors('base_url');

        $this->post(route('settings.connections.store'), [
            'label' => 'Bad IP',
            'provider_type' => 'openai_compatible',
            'base_url' => 'https://127.0.0.1/v1',
            'api_key' => 'tr-fixture-key-12345',
        ])->assertSessionHasErrors('base_url');

        // Store a single Token Router key encrypted at rest.
        $routerKey = 'tr-single-key-token-router-999';
        $this->post(route('settings.connections.store'), [
            'label' => 'Token Router الرئيسي',
            'provider_type' => 'openai_compatible',
            'base_url' => 'https://api.tokenrouter.example/v1',
            'api_key' => $routerKey,
        ])->assertSessionHasNoErrors();

        $conn = AiProviderConnection::query()->firstOrFail();
        $this->assertStringNotContainsString($routerKey, (string) DB::table('ai_provider_connections')->value('api_key'));

        Http::fake([
            'https://api.tokenrouter.example/v1/models' => Http::response([
                'data' => [
                    ['id' => 'anthropic/claude-sonnet-4', 'name' => 'Claude Sonnet 4'],
                    ['id' => 'openai/gpt-4o-mini', 'name' => 'GPT-4o mini'],
                    ['id' => 'google/gemini-2.5-flash', 'name' => 'Gemini 2.5 Flash'],
                ],
            ]),
            'https://api.tokenrouter.example/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-tr-1',
                'model' => 'anthropic/claude-sonnet-4',
                'choices' => [[
                    'index' => 0,
                    'finish_reason' => 'stop',
                    'message' => ['role' => 'assistant', 'content' => '{"plan":"خطة عبر Token Router"}'],
                ]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 10, 'total_tokens' => 20],
            ]),
        ]);

        // Discover 3 models from ONE key.
        $models = $this->postJson(route('settings.connections.models', $conn->id))->assertOk()->json();
        $this->assertSame('live', $models['source']);
        $this->assertCount(3, $models['models']);

        // Delegate 3 different models from that SAME single connection.
        $this->post(route('settings.delegation.save'), ['role_key' => 'cmo', 'connection_id' => $conn->id, 'model' => 'anthropic/claude-sonnet-4'])->assertSessionHasNoErrors();
        $this->post(route('settings.delegation.save'), ['role_key' => 'writer', 'connection_id' => $conn->id, 'model' => 'openai/gpt-4o-mini'])->assertSessionHasNoErrors();
        $this->post(route('settings.delegation.save'), ['role_key' => 'reviewer', 'connection_id' => $conn->id, 'model' => 'google/gemini-2.5-flash'])->assertSessionHasNoErrors();

        config(['mas_ai.driver' => 'ai']);
        app(ProviderManagement::class)->update($this->owner->id, [
            'enabled' => true,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'key_action' => 'replace',
            'api_key' => 'sk-fallback-key-12345',
            'monthly_request_limit' => 20,
            'monthly_budget_cents' => 200,
            'per_request_cents' => 10,
            'expected_revision' => 0,
        ]);

        $conversation = $this->owner->conversations()->create(['title' => 'Router stage']);
        $status = app(AiConfiguration::class)->publicStatus($this->owner->id);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب خطة', [
            'expected_mode' => 'ai',
            'expected_provider' => 'openai',
            'expected_model' => 'gpt-4o-mini',
            'expected_settings_version' => $status['settings_version'],
        ]);
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, 'openai', 'gpt-4o-mini');

        $result = app(ProviderGateway::class)->generate('openai', 'gpt-4o-mini', AiStage::Plan, 'Return strict JSON.', ['brief' => 'hi'], $run->id, $claim->token);
        $this->assertSame(['plan' => 'خطة عبر Token Router'], $result);
        Http::assertSent(fn (Request $req) => $req->url() === 'https://api.tokenrouter.example/v1/chat/completions'
            && ($req->data()['model'] ?? null) === 'anthropic/claude-sonnet-4'
            && $req->hasHeader('Authorization', 'Bearer '.$routerKey));

        // Backup round-trip keeps connection ciphertext and routes intact.
        $path = sys_get_temp_dir().'/mas_d022_backup_'.uniqid().'.json';
        try {
            $backup = app(WorkspaceBackup::class);
            $export = $backup->exportToFile($path);
            $this->assertSame(1, $export['counts']['ai_provider_connections']);
            $this->assertSame(3, $export['counts']['agent_model_routes']);
            $raw = (string) file_get_contents($path);
            $this->assertStringNotContainsString($routerKey, $raw);

            DB::table('agent_model_routes')->delete();
            DB::table('ai_provider_connections')->delete();
            $backup->restoreFromFile($path, true);
            $this->assertSame(1, AiProviderConnection::query()->count());
            $this->assertSame(3, AgentModelRoute::query()->count());
        } finally {
            @unlink($path);
        }
    }
}
