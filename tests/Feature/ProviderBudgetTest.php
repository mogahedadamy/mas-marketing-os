<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\AI\AiFailure;
use App\Modules\AI\AiStage;
use App\Modules\Orchestration\AI\ClaimAiStage;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Providers\AttemptBudget;
use App\Modules\Providers\ProviderManagement;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProviderBudgetTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;
    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        Date::setTestNow('2026-12-20T10:00:00Z');
        $this->owner = User::query()->create(['name' => 'Owner', 'email' => 'budget@example.test', 'password' => 'fixture-password']);
        $this->actingAs($this->owner);
        $this->conversation = $this->owner->conversations()->create(['title' => 'Provider budget fixture']);
        Queue::fake();
    }

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_settings_are_revision_checked_encrypted_and_never_fall_back_to_environment(): void
    {
        $this->save();
        $raw = DB::table('provider_settings')->value('api_key');
        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString('fake-budget-secret', $raw);
        $this->assertSame('mock', app(AiConfiguration::class)->mode($this->owner->id));
        $this->assertFalse(app(AiConfiguration::class)->publicStatus($this->owner->id)['configured']);

        config([
            'mas_ai.driver' => 'ai', 'mas_ai.legacy_enabled' => true,
            'mas_ai.provider' => 'openai', 'mas_ai.model' => 'legacy-model', 'mas_ai.openai_key' => 'fake-legacy-key',
            'mas_ai.legacy_monthly_request_limit' => 100, 'mas_ai.legacy_monthly_budget_cents' => 100,
            'mas_ai.legacy_per_request_cents' => 1,
        ]);
        $firstVersion = $this->providerStatus()['settings_version'];
        $this->assertNotNull($firstVersion);
        $this->assertSame('fixture-model', $this->providerStatus()['model']);
        $this->post('/settings/provider', [...$this->settings(), 'key_action' => 'replace', 'api_key' => 'stale-secret-value'])
            ->assertSessionHasErrors('expected_revision')->assertSessionMissing('_old_input');
        $this->assertSame($raw, DB::table('provider_settings')->value('api_key'));

        $this->save(['expected_revision' => 1, 'key_action' => 'keep', 'api_key' => null]);
        $this->assertSame($raw, DB::table('provider_settings')->value('api_key'));
        $this->assertNotSame($firstVersion, $this->providerStatus()['settings_version']);

        $this->save(['expected_revision' => 2, 'key_action' => 'replace', 'api_key' => 'rotated-fixture-key']);
        $this->assertNotSame($raw, DB::table('provider_settings')->value('api_key'));
        $this->save(['expected_revision' => 3, 'key_action' => 'remove', 'api_key' => null, 'enabled' => false]);
        $this->assertNull(DB::table('provider_settings')->value('api_key'));
        $this->assertFalse(app(ProviderManagement::class)->view($this->owner->id)['has_key']);
        $this->assertSame('mock', app(AiConfiguration::class)->mode($this->owner->id));
        $this->assertSame('owner', app(ProviderManagement::class)->view($this->owner->id)['source']);
        Http::assertNothingSent();
    }

    public function test_owner_key_and_positive_bounded_estimate_are_required_for_enabled_settings(): void
    {
        foreach ([
            ['key_action' => 'keep', 'api_key' => null],
            ['monthly_request_limit' => 0], ['monthly_budget_cents' => 0], ['per_request_cents' => 0],
            ['monthly_budget_cents' => 9, 'per_request_cents' => 10],
        ] as $invalid) {
            $this->post('/settings/provider', [...$this->settings(), ...$invalid])->assertSessionHasErrors('enabled');
        }
        $this->post('/settings/provider', [...$this->settings(), 'model' => 'fake-budget-secret'])
            ->assertSessionHasErrors('model');
        $this->post('/settings/provider', [...$this->settings(), 'api_key' => 'unsafe key with spaces'])
            ->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input');
        $this->assertDatabaseCount('provider_settings', 0);
        Http::assertNothingSent();
    }

    public function test_request_quota_counts_uncertain_failures_without_refund_and_resets_in_new_utc_month(): void
    {
        $this->save(['monthly_request_limit' => 1, 'monthly_budget_cents' => 100]);
        config(['mas_ai.driver' => 'ai']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response([], 503)]);
        $first = $this->submit();
        $this->execute($first);
        $this->assertSame(AiFailure::SERVER_ERROR, $first->fresh()->error);
        $this->execute($first);
        $second = $this->submit();
        $this->execute($second);
        $this->assertSame(AiFailure::BUDGET, $second->fresh()->error);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('provider_attempts', 1);
        $usage = app(ProviderManagement::class)->view($this->owner->id)['usage'];
        $this->assertSame([
            'month' => '2026-12', 'attempts' => 1, 'reserved_cents' => 10,
            'remaining_attempts' => 0, 'remaining_cents' => 90,
        ], $usage);

        Date::setTestNow('2027-01-01T00:00:00Z');
        $third = $this->submit();
        $this->execute($third);
        $this->assertSame(AiFailure::SERVER_ERROR, $third->fresh()->error);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('provider_monthly_usage', 2);
        $this->assertDatabaseHas('provider_monthly_usage', ['month' => '2026-12', 'attempts' => 1, 'reserved_cents' => 10]);
        $this->assertDatabaseHas('provider_monthly_usage', ['month' => '2027-01', 'attempts' => 1, 'reserved_cents' => 10]);
    }

    public function test_estimated_money_limit_stops_stages_and_remains_consumed_after_settings_update(): void
    {
        $this->save(['monthly_request_limit' => 100, 'monthly_budget_cents' => 15]);
        config(['mas_ai.driver' => 'ai']);
        Http::fake(['https://api.openai.com/v1/responses' => Http::response($this->planResponse())]);
        $run = $this->submit();
        $this->execute($run);
        $this->assertSame('queued', $run->fresh()->status);
        app(RunPipeline::class)->execute($run->id, AiStage::Write->value);
        $this->assertSame(AiFailure::BUDGET, $run->fresh()->error);
        $this->assertDatabaseCount('drafts', 0);
        $this->save(['expected_revision' => 1, 'key_action' => 'keep', 'api_key' => null, 'monthly_request_limit' => 200, 'monthly_budget_cents' => 15]);
        $new = $this->submit();
        $this->execute($new);
        $this->assertSame(AiFailure::BUDGET, $new->fresh()->error);
        Http::assertSentCount(1);
        $this->assertDatabaseCount('provider_attempts', 1);
        $this->assertDatabaseHas('provider_monthly_usage', ['attempts' => 1, 'reserved_cents' => 10]);
    }

    public function test_rotation_between_reservation_and_dispatch_invalidates_attempt_without_refund(): void
    {
        $this->save();
        config(['mas_ai.driver' => 'ai']);
        $run = $this->submit();
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        $this->assertNotNull($claim);
        $this->save(['expected_revision' => 1, 'api_key' => 'rotated-budget-secret']);
        try {
            app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, $claim->provider, $claim->model);
            $this->fail('Stale credential reservation was authorized.');
        } catch (AiFailure $e) {
            $this->assertSame(AiFailure::CONFIGURATION, $e->getMessage());
        }
        $this->assertDatabaseHas('provider_attempts', ['pipeline_run_id' => $run->id, 'dispatched_at' => null, 'reserved_cents' => 10]);
        $this->assertDatabaseHas('provider_monthly_usage', ['attempts' => 1, 'reserved_cents' => 10]);
        Http::assertNothingSent();
    }

    public function test_reservation_cannot_be_dispatched_across_utc_month_boundary(): void
    {
        Date::setTestNow('2026-12-31T23:59:50Z');
        $this->save();
        config(['mas_ai.driver' => 'ai']);
        $run = $this->submit();
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        $this->assertNotNull($claim);
        Date::setTestNow('2027-01-01T00:00:01Z');
        try {
            app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, $claim->provider, $claim->model);
            $this->fail('Previous-month reservation was reused.');
        } catch (AiFailure $e) {
            $this->assertSame(AiFailure::UNCERTAIN, $e->getMessage());
        }
        $this->assertDatabaseCount('provider_monthly_usage', 1);
        $this->assertDatabaseHas('provider_attempts', ['month' => '2026-12', 'dispatched_at' => null]);
        Http::assertNothingSent();
    }

    public function test_live_worker_rejects_attempt_for_no_longer_canonical_owner(): void
    {
        $this->save();
        config(['mas_ai.driver' => 'ai']);
        $run = $this->submit();
        $claim = app(ClaimAiStage::class)->claim($run->id, AiStage::Plan);
        $this->assertNotNull($claim);
        // Simulate an unexpected DB operator/import change, never a public action.
        DB::table('users')->where('id', $this->owner->id)->update(['owner_slot' => 2]);
        try {
            app(AttemptBudget::class)->dispatch($run->id, $claim->token, AiStage::Plan, $claim->provider, $claim->model);
            $this->fail('Non-owner reservation was authorized.');
        } catch (AiFailure $e) {
            $this->assertSame(AiFailure::CONFIGURATION, $e->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_stale_or_missing_live_settings_version_blocks_enqueue(): void
    {
        $this->save();
        config(['mas_ai.driver' => 'ai']);
        $old = $this->providerStatus()['settings_version'];
        $this->save(['expected_revision' => 1, 'api_key' => 'rotated-budget-secret']);
        $url = "/conversations/{$this->conversation->id}/messages";
        foreach ([null, $old] as $stale) {
            $this->post($url, [
                'content' => 'Write a fixture post', 'intent' => 'content', 'expected_mode' => 'ai',
                'expected_provider' => 'openai', 'expected_model' => 'fixture-model', 'expected_settings_version' => $stale,
            ])->assertSessionHasErrors('content');
        }
        $this->assertDatabaseCount('pipeline_runs', 0);
        Http::assertNothingSent();
    }

    private function settings(): array
    {
        return [
            'expected_revision' => 0, 'enabled' => true, 'model' => 'fixture-model', 'monthly_request_limit' => 10,
            'monthly_budget_cents' => 100, 'per_request_cents' => 10, 'key_action' => 'replace', 'api_key' => 'fake-budget-secret',
        ];
    }

    private function save(array $overrides = []): void
    {
        $this->post('/settings/provider', [...$this->settings(), ...$overrides])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function providerStatus(): array
    {
        return app(AiConfiguration::class)->publicStatus($this->owner->id);
    }

    private function submit(): PipelineRun
    {
        return app(SubmitWork::class)->submit($this->conversation, 'Write a fixture post', [
            'expected_mode' => 'ai', 'expected_provider' => 'openai', 'expected_model' => 'fixture-model',
            'expected_settings_version' => $this->providerStatus()['settings_version'],
        ]);
    }

    private function execute(PipelineRun $run): void
    {
        app(RunPipeline::class)->execute($run->id, AiStage::Plan->value);
    }

    private function planResponse(): array
    {
        return [
            'id' => 'resp_fake', 'model' => 'fixture-model', 'status' => 'completed',
            'output' => [[
                'id' => 'msg_fake', 'type' => 'message', 'status' => 'completed', 'role' => 'assistant',
                'content' => [['type' => 'output_text', 'text' => '{"plan":"safe plan"}']],
            ]],
        ];
    }
}
