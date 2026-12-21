<?php

namespace Tests\Feature;

use App\Models\BrandProfile;
use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class BrandMemoryTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;
    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->newOwner('brand-owner@example.test');
        $this->actingAs($this->owner);
        $this->conversation = $this->owner->conversations()->create(['title' => 'Brand test']);
    }

    public function test_brand_defaults_are_empty_and_updates_are_encrypted_and_owner_scoped(): void
    {
        $other = NonOwnerFixture::create('other-brand@example.test');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Dashboard', false)
            ->where('brand.profile', '')->where('brand.share_with_ai', false)->where('brand.revision', 0)->etc());
        $this->post('/settings/brand', [
            'profile' => 'Private professional identity', 'share_with_ai' => false,
            'revision' => 0, 'user_id' => $other->id,
        ])->assertRedirect('/');
        $profile = BrandProfile::query()->firstOrFail();
        $this->assertSame($this->owner->id, $profile->user_id);
        $this->assertSame('Private professional identity', $profile->profile_data['profile']);
        $this->assertStringNotContainsString('Private professional identity', DB::table('brand_profiles')->value('profile_data'));
        $this->assertArrayNotHasKey('profile_data', $profile->toArray());

        // Direct domain calls preserve isolation checks on synthetic DB rows,
        // but the application never authenticates the non-owner fixture.
        $memory = app(BrandMemory::class);
        $this->assertSame('', $memory->view($other)['profile']);
        $this->assertSame(0, $memory->view($other)['revision']);
        $memory->save($other, ['profile' => 'Other organization', 'share_with_ai' => true, 'revision' => 0]);
        $this->assertDatabaseCount('brand_profiles', 2);
        $this->assertSame('Private professional identity', $profile->fresh()->profile_data['profile']);

        $this->actingAs($other);
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
        $this->post('/settings/brand', ['profile' => 'unauthorized', 'share_with_ai' => true, 'revision' => 1])
            ->assertRedirect('/login');
        $this->assertDatabaseCount('brand_profiles', 2);
    }

    public function test_revision_and_invalid_or_credential_like_profile_are_rejected_without_flash(): void
    {
        $this->save('Original identity');
        $this->from('/')->post('/settings/brand', ['profile' => 'stale overwrite', 'revision' => 0, 'share_with_ai' => false])
            ->assertSessionHasErrors('revision');
        $this->post('/settings/brand', ['profile' => str_repeat('x', 301), 'revision' => 1, 'share_with_ai' => false])
            ->assertSessionHasErrors('profile');
        $this->post('/settings/brand', ['profile' => 'sk-test-example-only-abcdefghijk', 'revision' => 1, 'share_with_ai' => false])
            ->assertSessionHasErrors('profile')->assertSessionMissing('_old_input');
        $this->post('/settings/brand', ['profile' => 'new text', 'revision' => 1])
            ->assertSessionHasErrors('share_with_ai');
        $this->assertSame('Original identity', app(BrandMemory::class)->view($this->owner)['profile']);
        $this->assertSame(1, app(BrandMemory::class)->view($this->owner)['revision']);
    }

    public function test_mock_run_uses_only_frozen_owned_context_and_never_calls_external_provider(): void
    {
        Http::fake();
        $this->save('Frozen founder identity');
        $run = app(SubmitWork::class)->submit($this->conversation, 'Write a fixture post', ['expected_brand_revision' => 1]);
        $this->assertSame('Frozen founder identity', $run->brand_snapshot['profile_data']['profile']);
        $this->assertStringNotContainsString('Frozen founder identity', DB::table('pipeline_runs')->where('id', $run->id)->value('brand_snapshot'));
        $this->assertArrayNotHasKey('brand_snapshot', $run->toArray());
        $this->save('New identity', false, 1);

        app(RunPipeline::class)->execute($run->id);
        $draft = $run->draft()->firstOrFail();
        $this->assertStringContainsString('Frozen founder identity', $draft->content);
        $this->assertStringNotContainsString('New identity', $draft->content);
        $this->assertSame('pending', $draft->status);
        Http::assertNothingSent();
    }

    public function test_no_brand_data_is_transmitted_when_consent_was_off_at_submit(): void
    {
        $this->enableFakeAi();
        $this->save('Private memory', false);
        $run = $this->submitAi(1);
        $this->save('Private memory', true, 1);
        Http::fake(function (Request $request) {
            $context = $this->context($request);
            $this->assertArrayNotHasKey('brand_memory', $context);
            $this->assertStringNotContainsString('Private memory', $request->body());

            return Http::response($this->response(['plan' => 'local checkpoint']));
        });
        $this->workOnce();
        $this->assertSame('completed', $run->tasks()->where('department', 'CMO')->firstOrFail()->status);
        Http::assertSentCount(1);

        // Stale sessions cannot unexpectedly opt a new run into sharing.
        $this->post($this->messageUrl(), [...$this->aiPayload(), 'expected_brand_revision' => 1])
            ->assertSessionHasErrors('content');
        $this->post($this->messageUrl(), $this->aiPayload())->assertSessionHasErrors('content');
        $this->assertDatabaseCount('pipeline_runs', 1);
    }

    public function test_opted_in_context_is_frozen_across_all_stages_and_excludes_other_owners(): void
    {
        $this->enableFakeAi();
        $this->save('Original public positioning', true);
        $other = NonOwnerFixture::create('second-memory@example.test');
        app(BrandMemory::class)->save($other, ['profile' => 'Second owner profile', 'revision' => 0, 'share_with_ai' => true]);
        $run = $this->submitAi(1);
        $this->save('Edited positioning', true, 1);
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            $context = $this->context($request);
            $memory = json_decode($context['brand_memory'], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('Original public positioning', $memory['profile']);
            $this->assertArrayNotHasKey('owner_id', $memory);
            $this->assertArrayNotHasKey('share_with_ai', $memory);
            $this->assertStringNotContainsString('Edited positioning', $request->body());
            $this->assertStringNotContainsString('Second owner profile', $request->body());
            $output = match (++$calls) {
                1 => ['plan' => 'plan'],
                2 => ['draft' => 'draft'],
                3 => ['feedback' => 'approved for owner review', 'suitable_for_owner_review' => true],
            };

            return Http::response($this->response($output));
        });
        $this->workOnce();
        $this->workOnce();
        $this->workOnce();
        Http::assertSentCount(3);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame('pending', $run->draft()->firstOrFail()->status);
        $this->assertDatabaseCount('mock_publications', 0);
    }

    public function test_revoked_sharing_stops_pending_followup_even_after_new_opt_in(): void
    {
        $this->enableFakeAi();
        $this->save('Approved brand snapshot', true);
        $run = $this->submitAi(1);
        Http::fake(['https://api.openai.com/v1/responses' => Http::sequence()->push($this->response(['plan' => 'plan']))]);
        $this->workOnce();
        $this->save('Approved brand snapshot', false, 1);
        $this->save('Newly approved identity', true, 2);
        $this->workOnce();
        Http::assertSentCount(1);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(AiFailure::CONFIGURATION, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
    }

    private function newOwner(string $email): User
    {
        return User::query()->create(['name' => 'Brand owner', 'email' => $email, 'password' => 'test-password']);
    }

    private function save(string $profile, bool $share = false, int $revision = 0): void
    {
        $this->post('/settings/brand', ['profile' => $profile, 'share_with_ai' => $share, 'revision' => $revision])
            ->assertRedirect('/')->assertSessionHasNoErrors();
    }

    private function enableFakeAi(): void
    {
        config([
            'mas_ai.driver' => 'ai', 'mas_ai.provider' => 'openai',
            'mas_ai.model' => 'test-model', 'mas_ai.openai_key' => 'fake-brand-tests-only',
            'mas_ai.legacy_enabled' => true,
            'mas_ai.legacy_monthly_request_limit' => 20,
            'mas_ai.legacy_monthly_budget_cents' => 100,
            'mas_ai.legacy_per_request_cents' => 1,
        ]);
    }

    private function messageUrl(): string
    {
        return "/conversations/{$this->conversation->id}/messages";
    }

    private function aiPayload(): array
    {
        $status = app(AiConfiguration::class)->publicStatus($this->owner->id);

        return [
            'content' => 'Write a fixture post', 'intent' => 'content', 'expected_mode' => 'ai',
            'expected_provider' => 'openai', 'expected_model' => 'test-model',
            'expected_settings_version' => $status['settings_version'] ?? null,
        ];
    }

    private function submitAi(int $revision): PipelineRun
    {
        $this->post($this->messageUrl(), [...$this->aiPayload(), 'expected_brand_revision' => $revision])
            ->assertRedirect()->assertSessionHasNoErrors();

        return $this->conversation->pipelineRuns()->latest('id')->firstOrFail();
    }

    private function workOnce(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', ['--once' => true, '--tries' => 1, '--sleep' => 0]));
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    private function context(Request $request): array
    {
        return json_decode($request['input'][1]['content'][0]['text'], true, flags: JSON_THROW_ON_ERROR);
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
