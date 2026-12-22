<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\Orchestration\AI\ClaimAiStage;
use App\Modules\Orchestration\AI\CompleteAiStage;
use App\Modules\Orchestration\RunPipeline;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class AiPipelineWorkflowTest extends TestCase
{
    use DatabaseMigrations;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $owner = User::create(['name' => 'Owner', 'email' => 'ai-owner@example.test', 'password' => 'fake-password']);
        $this->actingAs($owner);
        $this->conversation = $owner->conversations()->create(['title' => 'AI test']);
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fake-key-no-live',
            'mas_ai.legacy_enabled' => true, 'mas_ai.legacy_monthly_request_limit' => 100,
            'mas_ai.legacy_monthly_budget_cents' => 1000, 'mas_ai.legacy_per_request_cents' => 10,
        ]);
    }

    public function test_real_sdk_one_step_requests_are_pinned_bounded_and_checkpointed(): void
    {
        $other = NonOwnerFixture::create('other-ai@example.test');
        $other->conversations()->create(['title' => 'private conversation'])->messages()->create([
            'role' => 'owner', 'content' => 'second owner private text',
        ]);
        $this->conversation->messages()->create(['role' => 'owner', 'content' => 'previous unrelated text']);
        $calls = [];
        Http::fake(function (Request $request) use (&$calls) {
            $this->assertSame(0, DB::transactionLevel(), 'Network call must hold no transaction.');
            $this->assertSame('https://api.openai.com/v1/responses', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer fake-key-no-live'));
            $this->assertStringNotContainsString('second owner private text', $request->body());
            $this->assertStringNotContainsString('previous unrelated text', $request->body());
            $this->assertSame('test-model', $request['model']);
            $this->assertFalse($request['store']);
            $this->assertSame(3000, $request['max_output_tokens']);
            $this->assertArrayNotHasKey('tools', $request->data());
            $this->assertTrue($request['text']['format']['strict']);
            $this->assertFalse($request['text']['format']['schema']['additionalProperties']);
            $context = json_decode($request['input'][1]['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
            $calls[] = $context;
            $output = match (count($calls)) {
                1 => ['plan' => 'خطة مهنية'],
                2 => ['draft' => 'نص المالك للموافقة'],
                3 => ['feedback' => 'مراجعة تحريرية', 'suitable_for_owner_review' => true],
            };

            return Http::response($this->response($output));
        });
        $run = $this->submit();
        $this->assertSame('ai', $run->ai_mode);
        $this->assertSame('test-model', $run->ai_model);
        $this->assertSame(3, $run->tasks()->where('skill_version', '2.0.0')->count());

        for ($stage = 0; $stage < 3; $stage++) {
            $this->workOnce();
            $this->assertDatabaseCount('drafts', $stage === 2 ? 1 : 0);
        }
        $this->assertSame([
            ['request' => 'طلب المالك فقط'],
            ['request' => 'طلب المالك فقط', 'plan' => 'خطة مهنية'],
            ['request' => 'طلب المالك فقط', 'plan' => 'خطة مهنية', 'draft' => 'نص المالك للموافقة'],
        ], $calls);
        $this->assertSame('completed', $run->fresh()->status);
        $draft = $run->draft()->firstOrFail();
        $this->assertSame('نص المالك للموافقة', $draft->content);
        $this->assertSame('pending', $draft->status);
        $this->assertSame(3, $run->tasks()->where('status', 'completed')->count());
        $this->assertDatabaseCount('mock_publications', 0);

        // Redelivery of every old stage cannot spend an additional request.
        foreach (AiStage::cases() as $stage) {
            app(RunPipeline::class)->execute($run->id, $stage->value);
        }
        Http::assertSentCount(3);
        $this->assertDatabaseCount('drafts', 1);
        $this->assertDatabaseCount('messages', 4);
        $this->post("/drafts/{$draft->id}/mock-publish", ['revision' => 1])->assertSessionHasErrors('draft');
        $this->get("/?conversation={$this->conversation->id}")->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard', false)->where('mode', 'ai')->where('ai.configured', true)
            ->where('activeConversation.drafts.0.ai_mode', 'ai')
            ->where('activeConversation.drafts.0.ai_model', 'test-model')
            ->where('activeConversation.tasks.0.run_status', 'completed')
            ->where('activeConversation.tasks.0.result', 'خطة مهنية')->etc());
        $this->assertStringNotContainsString('fake-key-no-live', $this->get('/')->getContent());
    }

    public function test_consent_and_configuration_are_required_before_any_enqueue(): void
    {
        Http::fake();
        $this->post($this->url(), ['content' => 'legacy request', 'intent' => 'content'])->assertSessionHasErrors('content');
        $this->post($this->url(), [...$this->payload(), 'expected_mode' => 'mock'])->assertSessionHasErrors('content');
        $this->post($this->url(), [...$this->payload(), 'expected_model' => 'stale-model'])->assertSessionHasErrors('content');
        config(['mas_ai.openai_key' => null]);
        $this->post($this->url(), $this->payload())->assertSessionHasErrors('content');
        config(['mas_ai.openai_key' => 'fake-key-no-live', 'mas_ai.provider' => 'unknown']);
        $this->post($this->url(), $this->payload())->assertSessionHasErrors('content');
        config(['mas_ai.provider' => 'openai', 'mas_ai.driver' => 'typo']);
        $this->post($this->url(), $this->payload())->assertSessionHasErrors('content');
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_configuration_changes_never_reroute_queued_runs(): void
    {
        Http::fake();
        $run = $this->submit();
        config(['mas_ai.model' => 'changed-model']);
        $this->workOnce();
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(AiFailure::CONFIGURATION, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);

        config(['mas_ai.driver' => 'mock']);
        $this->post($this->url(), ['content' => 'old mock', 'intent' => 'content'])->assertRedirect();
        $mockRun = PipelineRun::query()->latest('id')->firstOrFail();
        config(['mas_ai.driver' => 'ai']);
        $this->workOnce();
        $this->assertSame('mock', $mockRun->fresh()->ai_mode);
        $this->assertSame('completed', $mockRun->fresh()->status);
        $this->assertDatabaseCount('drafts', 1);
        Http::assertNothingSent();
    }

    public function test_unrecognized_later_skill_prevents_even_first_paid_stage(): void
    {
        Http::fake();
        $run = $this->submit();
        $run->tasks()->where('department', 'Reviewer')->update(['skill_version' => '9.0.0']);
        $this->workOnce();
        $this->assertSame(AiFailure::SKILL, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
        Http::assertNothingSent();
    }

    public function test_provider_error_with_retry_after_is_not_replayed_and_is_sanitized(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([
            'error' => ['message' => 'leaked fake-key-no-live prompt data'],
        ], 503, ['Retry-After' => '1'])]);
        $run = $this->submit();
        $this->workOnce();
        $this->assertSame(AiFailure::SERVER_ERROR, $run->fresh()->error);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        app(RunPipeline::class)->execute($run->id, 'CMO');
        Http::assertSentCount(1);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertStringNotContainsString('fake-key-no-live', $this->get('/')->getContent());
    }

    public function test_unknown_output_fields_block_checkpoint_and_no_followup_call(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->response([
            'plan' => 'plan', 'action' => 'publish',
        ]))]);
        $run = $this->submit();
        $this->workOnce();
        $this->assertSame(AiFailure::INVALID, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
    }

    public function test_reviewer_rejection_never_creates_draft_or_authorizes_publishing(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
            ->push($this->response(['plan' => 'plan']))->push($this->response(['draft' => 'draft']))
            ->push($this->response(['feedback' => 'needs revision', 'suitable_for_owner_review' => false]))]);
        $run = $this->submit();
        $this->workOnce();
        $this->workOnce();
        $this->workOnce();
        $this->assertSame(AiFailure::REVIEW, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('mock_publications', 0);
        Http::assertSentCount(3);
    }

    public function test_queued_checkpoint_recovery_preserves_prior_outputs_and_does_not_replay(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
            ->push($this->response(['plan' => 'saved plan']))->push($this->response(['draft' => 'draft']))
            ->push($this->response(['feedback' => 'ok', 'suitable_for_owner_review' => true]))]);
        $run = $this->submit();
        $this->workOnce();
        DB::table('jobs')->delete();
        $run->fresh()->update(['status' => 'queued']);
        PipelineRun::whereKey($run->id)->update(['updated_at' => now()->subMinutes(10)]);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->workOnce();
        $this->workOnce();
        Http::assertSentCount(3);
        $this->assertSame(['plan' => 'saved plan'], $run->tasks()->where('department', 'CMO')->first()->output);
        $this->assertDatabaseCount('drafts', 1);
    }

    public function test_expired_paid_claim_is_terminal_and_stale_checkpoint_is_fenced(): void
    {
        Http::fake();
        $run = $this->submit();
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        $this->assertNotNull($claim);
        // Simulate death between provider invocation and committing its result.
        $run->fresh()->update(['claim_expires_at' => now()->subSeconds(10)]);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertSame(AiFailure::UNCERTAIN, $run->fresh()->error);
        app(CompleteAiStage::class)->complete($claim, ['plan' => 'late response']);
        $this->workOnce();
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertNull($run->tasks()->where('department', 'CMO')->first()->output);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_writer_checkpoint_tamper_after_reviewer_claim_cannot_create_unreviewed_draft(): void
    {
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()
            ->push($this->response(['plan' => 'plan']))->push($this->response(['draft' => 'original']))]);
        $run = $this->submit();
        $this->workOnce();
        $this->workOnce();
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Review);
        $this->assertNotNull($claim);
        $run->tasks()->where('department', 'Writer')->first()->update(['output' => ['draft' => 'modified']]);
        app(CompleteAiStage::class)->complete($claim, ['feedback' => 'ok', 'suitable_for_owner_review' => true]);
        $this->assertSame(AiFailure::SKILL, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
    }

    private function url(): string
    {
        return "/conversations/{$this->conversation->id}/messages";
    }

    private function payload(): array
    {
        return [
            'content' => 'طلب المالك فقط', 'intent' => 'content', 'expected_mode' => 'ai',
            'expected_provider' => 'openai', 'expected_model' => 'test-model',
            'expected_settings_version' => app(AiConfiguration::class)->publicStatus($this->conversation->user_id)['settings_version'],
        ];
    }

    private function submit(): PipelineRun
    {
        $this->post($this->url(), $this->payload())->assertRedirect("/?conversation={$this->conversation->id}");

        return $this->conversation->pipelineRuns()->latest('id')->firstOrFail();
    }

    private function workOnce(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['--once' => true, '--tries' => 1, '--sleep' => 0]));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function response(array $structured): array
    {
        return [
            'id' => 'resp_fake', 'model' => 'test-model', 'status' => 'completed',
            'output' => [[
                'id' => 'msg_fake', 'type' => 'message', 'status' => 'completed', 'role' => 'assistant',
                'content' => [['type' => 'output_text', 'text' => json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]],
            ]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ];
    }
}
