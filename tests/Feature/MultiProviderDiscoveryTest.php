<?php

namespace Tests\Feature;

use App\Models\ProviderSetting;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiStage;
use App\Modules\AI\ProviderGateway;
use App\Modules\Orchestration\AI\ClaimAiStage;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Providers\ProviderManagement;
use App\Modules\Providers\ProviderPolicy;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class MultiProviderDiscoveryTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'multiprovider@example.test',
            'password' => 'fixture-password',
        ]);
        $this->actingAs($this->owner);
    }

    public function test_discovers_and_filters_models_for_all_five_providers(): void
    {
        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'gpt-4o-mini', 'created' => 100],
                    ['id' => 'gpt-4.1', 'created' => 200],
                    ['id' => 'whisper-1', 'created' => 300],
                    ['id' => 'text-embedding-3-small', 'created' => 350],
                    ['id' => 'gpt-4o-realtime-preview', 'created' => 400],
                ],
            ]),
            'https://generativelanguage.googleapis.com/v1beta/models' => Http::response([
                'models' => [
                    ['name' => 'models/gemini-2.5-flash', 'displayName' => 'Gemini 2.5 Flash', 'supportedGenerationMethods' => ['generateContent']],
                    ['name' => 'models/text-embedding-004', 'displayName' => 'Embedding', 'supportedGenerationMethods' => ['embedContent']],
                    ['name' => 'models/imagen-3.0', 'displayName' => 'Imagen', 'supportedGenerationMethods' => ['generateContent']],
                ],
            ]),
            'https://api.anthropic.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'claude-sonnet-4-20250514', 'display_name' => 'Claude Sonnet 4'],
                ],
            ]),
            'https://openrouter.ai/api/v1/models' => Http::response([
                'data' => [
                    ['id' => 'openai/gpt-4o-mini', 'name' => 'OpenAI: GPT-4o mini', 'architecture' => ['output_modalities' => ['text']]],
                    ['id' => 'stability/image-gen', 'name' => 'Image Gen', 'architecture' => ['output_modalities' => ['image']]],
                ],
            ]),
            'https://api.groq.com/openai/v1/models' => Http::response([
                'data' => [
                    ['id' => 'llama-3.3-70b-versatile'],
                    ['id' => 'whisper-large-v3'],
                    ['id' => 'llama-guard-3-8b'],
                ],
            ]),
        ]);

        $openai = $this->postJson(route('settings.provider.models'), ['provider' => 'openai', 'api_key' => 'sk-fixture-openai-12345'])->assertOk()->json();
        $this->assertSame('live', $openai['source']);
        $this->assertSame(['gpt-4.1', 'gpt-4o-mini'], array_column($openai['models'], 'id'));

        $gemini = $this->postJson(route('settings.provider.models'), ['provider' => 'gemini', 'api_key' => 'AIza.fixture:key-12345'])->assertOk()->json();
        $this->assertSame(['gemini-2.5-flash'], array_column($gemini['models'], 'id'));

        $anthropic = $this->postJson(route('settings.provider.models'), ['provider' => 'anthropic', 'api_key' => 'sk-ant-fixture-12345'])->assertOk()->json();
        $this->assertSame(['claude-sonnet-4-20250514'], array_column($anthropic['models'], 'id'));
        $this->assertSame('Claude Sonnet 4', $anthropic['models'][0]['label']);

        $openrouter = $this->postJson(route('settings.provider.models'), ['provider' => 'openrouter', 'api_key' => 'sk-or-fixture-12345'])->assertOk()->json();
        $this->assertSame(['openai/gpt-4o-mini'], array_column($openrouter['models'], 'id'));

        $groq = $this->postJson(route('settings.provider.models'), ['provider' => 'groq', 'api_key' => 'gsk_fixture_12345'])->assertOk()->json();
        $this->assertSame(['llama-3.3-70b-versatile'], array_column($groq['models'], 'id'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage.googleapis.com') && $r->hasHeader('x-goog-api-key', 'AIza.fixture:key-12345'));
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'api.anthropic.com') && $r->hasHeader('x-api-key', 'sk-ant-fixture-12345') && $r->hasHeader('anthropic-version', '2023-06-01'));
    }

    public function test_discovery_returns_422_without_key_leak_on_auth_error_and_fallback_on_network_failure(): void
    {
        $secret = 'sk-fixture-do-not-leak-99999';
        Http::fake([
            'https://api.openai.com/v1/models' => Http::response(['error' => ['message' => "Invalid key {$secret}"]], 401),
            'https://api.groq.com/openai/v1/models' => fn () => Http::failedConnection('timeout'),
        ]);

        $res = $this->postJson(route('settings.provider.models'), ['provider' => 'openai', 'api_key' => $secret])->assertStatus(422);
        $this->assertStringNotContainsString($secret, $res->getContent());

        $fallback = $this->postJson(route('settings.provider.models'), ['provider' => 'groq', 'api_key' => 'gsk_fixture_12345'])->assertOk()->json();
        $this->assertSame('fallback', $fallback['source']);
        $this->assertNotEmpty($fallback['models']);
    }

    public function test_discovery_respects_missing_key_and_global_kill_switch_with_zero_http(): void
    {
        Http::fake();

        $noKey = $this->postJson(route('settings.provider.models'), ['provider' => 'gemini'])->assertOk()->json();
        $this->assertSame('fallback', $noKey['source']);
        Http::assertNothingSent();

        app(GlobalKillSwitch::class)->pause($this->owner->id, 'test pause');
        $paused = $this->postJson(route('settings.provider.models'), ['provider' => 'openai', 'api_key' => 'sk-fixture-key-12345'])->assertOk()->json();
        $this->assertSame('fallback', $paused['source']);
        $this->assertSame(GlobalKillSwitch::PAUSED_MESSAGE, $paused['message']);
        Http::assertNothingSent();
    }

    public function test_switching_provider_requires_new_key_and_openrouter_slash_model_is_allowed(): void
    {
        $management = app(ProviderManagement::class);
        $management->update($this->owner->id, [
            'enabled' => true,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'key_action' => 'replace',
            'api_key' => 'sk-fixture-openai-12345',
            'monthly_request_limit' => 50,
            'monthly_budget_cents' => 500,
            'per_request_cents' => 10,
            'expected_revision' => 0,
        ]);

        // Switching provider with keep while a key exists must fail validation.
        $this->post(route('settings.provider'), [
            'enabled' => true,
            'provider' => 'gemini',
            'model' => 'gemini-2.5-flash',
            'key_action' => 'keep',
            'monthly_request_limit' => 50,
            'monthly_budget_cents' => 500,
            'per_request_cents' => 10,
            'expected_revision' => 1,
        ])->assertSessionHasErrors('api_key');

        // Replacing key and using OpenRouter slash model ID succeeds.
        $this->post(route('settings.provider'), [
            'enabled' => true,
            'provider' => 'openrouter',
            'model' => 'openai/gpt-4o-mini',
            'key_action' => 'replace',
            'api_key' => 'sk-or-v1-fixture-12345',
            'monthly_request_limit' => 50,
            'monthly_budget_cents' => 500,
            'per_request_cents' => 10,
            'expected_revision' => 1,
        ])->assertSessionHasNoErrors();

        $view = $management->view($this->owner->id);
        $this->assertSame('openrouter', $view['provider']);
        $this->assertSame('openai/gpt-4o-mini', $view['model']);
        $this->assertCount(6, $view['providers']);
        $this->assertNull(ProviderPolicy::validModel('sk-secret-model'));
        $this->assertNull(ProviderPolicy::validModel('openai/sk-key-inside', 'sk-key-inside'));
    }

    public function test_existing_row_defaults_to_openai(): void
    {
        DB::table('provider_settings')->insert([
            'user_id' => $this->owner->id,
            'enabled' => false,
            'model' => 'gpt-4o-mini',
            'monthly_request_limit' => 0,
            'monthly_budget_cents' => 0,
            'per_request_cents' => 0,
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame('openai', ProviderSetting::query()->firstOrFail()->provider);
        $this->assertSame('openai', app(ProviderManagement::class)->view($this->owner->id)['provider']);
    }

    public function test_non_openai_provider_executes_stage_via_single_step_factory(): void
    {
        config(['mas_ai.driver' => 'ai']);
        app(ProviderManagement::class)->update($this->owner->id, [
            'enabled' => true,
            'provider' => 'groq',
            'model' => 'llama-3.3-70b-versatile',
            'key_action' => 'replace',
            'api_key' => 'gsk_fixture_stage_key_123',
            'monthly_request_limit' => 20,
            'monthly_budget_cents' => 200,
            'per_request_cents' => 10,
            'expected_revision' => 0,
        ]);

        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'id' => 'chatcmpl-fixture',
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [[
                    'index' => 0,
                    'finish_reason' => 'stop',
                    'message' => ['role' => 'assistant', 'content' => '{"plan":"خطة تسويق تجريبية عبر Groq"}'],
                ]],
                'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 12, 'total_tokens' => 22],
            ]),
        ]);

        $conversation = $this->owner->conversations()->create(['title' => 'Groq stage test']);
        $status = app(AiConfiguration::class)->publicStatus($this->owner->id);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب خطة LinkedIn', [
            'expected_mode' => 'ai',
            'expected_provider' => 'groq',
            'expected_model' => 'llama-3.3-70b-versatile',
            'expected_settings_version' => $status['settings_version'],
        ]);
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, 'groq', 'llama-3.3-70b-versatile');

        $result = app(ProviderGateway::class)->generate('groq', 'llama-3.3-70b-versatile', AiStage::Plan, 'Return strict JSON.', ['brief' => 'test'], $run->id, $claim->token);
        $this->assertSame(['plan' => 'خطة تسويق تجريبية عبر Groq'], $result);
        Http::assertSentCount(1);
    }
}
