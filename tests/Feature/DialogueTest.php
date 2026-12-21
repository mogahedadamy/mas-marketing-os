<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\Orchestration\RunPipeline;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DialogueTest extends TestCase
{
    use DatabaseMigrations;

    private Conversation $thread;
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::create(['name' => 'Owner', 'email' => 'ai@example.test', 'password' => 'fixture-password']);
        $this->actingAs($owner);
        $this->thread = $owner->conversations()->create(['title' => 'A']);
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fixture-secret-key',
            'mas_ai.legacy_enabled' => true, 'mas_ai.legacy_monthly_request_limit' => 20,
            'mas_ai.legacy_monthly_budget_cents' => 200, 'mas_ai.legacy_per_request_cents' => 10,
        ]);
    }

    public function test_dialogue_needs_explicit_consent_and_matching_provider_and_rejects_actions(): void
    {
        Http::fake();
        foreach ([['dialogue_consent' => false], ['dialogue_consent' => null], ['expected_settings_version' => 'stale']] as $changes) {
            $this->send('Hello', $changes)->assertSessionHasErrors('content');
        }
        $this->send('انشر الآن')->assertRedirect();
        config(['mas_ai.driver' => 'mock']);
        $this->send('Hello', ['expected_mode' => 'mock', 'expected_provider' => null, 'expected_model' => null])
            ->assertSessionHasErrors('content');
        $this->assertDatabaseCount('pipeline_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_dialogue_uses_only_three_completed_same_thread_exchanges_and_creates_no_draft(): void
    {
        $this->fake();
        $original = $this->thread;
        $this->thread = $original->user->conversations()->create(['title' => 'B']);
        $this->turn('private-other-thread');
        $this->thread = $original;
        $this->send('تذكر أن private-note')->assertRedirect();
        $this->post('/settings/brand', ['profile' => 'private-brand', 'revision' => 0, 'share_with_ai' => true])
            ->assertSessionHasNoErrors();
        $original->messages()->create(['role' => 'owner', 'content' => 'private-content']);
        foreach (['one', 'two', 'three', 'four', 'five'] as $question) {
            $this->turn($question);
        }
        $this->assertSame(['request' => 'one', 'history' => []], $this->calls[1]);
        $this->assertSame(['request' => 'five', 'history' => [
            ['owner' => 'two', 'cmo' => 'answer 3'],
            ['owner' => 'three', 'cmo' => 'answer 4'],
            ['owner' => 'four', 'cmo' => 'answer 5'],
        ]], $this->calls[5]);
        $latest = $original->pipelineRuns()->latest('id')->firstOrFail();
        $this->assertStringNotContainsString('answer 3', $latest->getRawOriginal('dialogue_context'));
        $this->assertNull($latest->brand_snapshot);
        $this->assertSame('cmo-dialogue', $latest->tasks()->sole()->skill_key);
        $this->assertDatabaseHas('messages', ['intent' => 'dialogue', 'role' => 'cmo', 'content' => 'answer 6']);
        app(RunPipeline::class)->execute($latest->id, 'Dialogue');
        Http::assertSentCount(6);
        $this->assertDatabaseCount('provider_attempts', 6);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('mock_publications', 0);
        config(['mas_ai.model' => 'new-model']);
        $this->turn('changed');
        $this->assertSame([], $this->calls[6]['history']);
    }

    public function test_missing_job_can_recover_but_wrong_stage_duplicate_and_over_budget_cannot_spend(): void
    {
        $this->fake();
        config(['mas_ai.legacy_monthly_request_limit' => 1]);
        $this->send('First')->assertSessionHasNoErrors();
        $this->send('Wait')->assertSessionHasErrors('content');
        $run = PipelineRun::query()->sole();
        app(RunPipeline::class)->execute($run->id, 'CMO');
        Http::assertNothingSent();
        DB::table('jobs')->delete();
        $this->travel(10)->minutes();
        Artisan::call('mas:recover-pending', ['--age' => 5]);
        $this->assertDatabaseCount('jobs', 1);
        $this->work();
        $this->assertSame('completed', $run->fresh()->status);
        $this->turn('Second');
        $this->assertSame(AiFailure::BUDGET, PipelineRun::query()->latest('id')->firstOrFail()->error);
        Http::assertSentCount(1);
    }

    private function send(string $text, array $changes = []): \Illuminate\Testing\TestResponse
    {
        $status = app(AiConfiguration::class)->publicStatus($this->thread->user_id);

        return $this->post("/conversations/{$this->thread->id}/messages", [
            'content' => $text, 'intent' => 'dialogue', 'dialogue_consent' => true, 'expected_mode' => 'ai',
            'expected_provider' => $status['provider'], 'expected_model' => $status['model'],
            'expected_settings_version' => $status['settings_version'], ...$changes,
        ]);
    }

    private function turn(string $text): void
    {
        $this->send($text)->assertRedirect()->assertSessionHasNoErrors();
        $this->work();
    }

    private function work(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['--once' => true, '--tries' => 1, '--sleep' => 0]));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function fake(): void
    {
        Http::fake(function (Request $request) {
            $this->assertSame('https://api.openai.com/v1/responses', $request->url());
            $this->assertArrayNotHasKey('tools', $request->data());
            $this->assertSame(0, DB::transactionLevel());
            $this->calls[] = json_decode($request['input'][1]['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);

            return Http::response([
                'id' => 'resp_fake', 'model' => $request['model'], 'status' => 'completed',
                'output' => [[
                    'id' => 'msg_fake', 'type' => 'message', 'status' => 'completed', 'role' => 'assistant',
                    'content' => [['type' => 'output_text', 'text' => json_encode(['reply' => 'answer '.count($this->calls)])]],
                ]],
            ]);
        });
    }
}
