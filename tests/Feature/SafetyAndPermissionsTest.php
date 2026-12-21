<?php

namespace Tests\Feature;

use App\Jobs\ProcessPipeline;
use App\Models\AuditLog;
use App\Models\User;
use App\Modules\AI\AiConfiguration;
use App\Modules\Audit\AuditLogService;
use App\Modules\LinkedIn\LinkedInCapabilities;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class SafetyAndPermissionsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_kill_switch_blocks_live_ai_submission_and_queued_claims_without_spending(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $this->enableFakeLiveAi();
        $conversation = $owner->conversations()->create(['title' => 'Kill switch check']);
        $status = app(AiConfiguration::class)->publicStatus($owner->id);

        // Enqueue one AI run BEFORE enabling kill switch.
        $queuedRun = app(SubmitWork::class)->submit($conversation, 'Write a LinkedIn post', [
            'expected_mode' => 'ai',
            'expected_provider' => 'openai',
            'expected_model' => 'fixture-model',
            'expected_settings_version' => $status['settings_version'],
        ]);

        // Enable kill switch via authenticated HTTP endpoint.
        $this->actingAs($owner)
            ->post('/safety/kill-switch', ['paused' => true, 'reason' => 'مراجعة أمنية'])
            ->assertRedirect();

        $this->assertTrue(app(GlobalKillSwitch::class)->isPaused($owner->id));

        // New live AI submissions are rejected cleanly without creating a run.
        $this->actingAs($owner)
            ->post("/conversations/{$conversation->id}/messages", [
                'intent' => 'content',
                'content' => 'Another post while paused',
                'expected_mode' => 'ai',
                'expected_provider' => 'openai',
                'expected_model' => 'fixture-model',
                'expected_settings_version' => $status['settings_version'],
            ])
            ->assertSessionHasErrors('content');

        // Queued AI worker halts cleanly on claim without spending budget or making any HTTP call.
        app(RunPipeline::class)->execute($queuedRun->id, 'CMO');
        $queuedRun->refresh();
        $this->assertSame('failed', $queuedRun->status);
        $this->assertStringContainsString('مفتاح الإيقاف العام', (string) $queuedRun->error);
        $this->assertDatabaseCount('provider_attempts', 0);
        Http::assertNothingSent();

        // Local routes (status) and LinkedIn local disconnect still work while paused.
        $this->actingAs($owner)
            ->post("/conversations/{$conversation->id}/messages", ['intent' => 'status', 'content' => 'ما الحالة؟'])
            ->assertRedirect();
        $this->actingAs($owner)->post('/linkedin/disconnect')->assertRedirect();

        // Resume clears pause and logs audit without auto-restarting failed run.
        $this->actingAs($owner)->post('/safety/kill-switch', ['paused' => false])->assertRedirect();
        $this->assertFalse(app(GlobalKillSwitch::class)->isPaused($owner->id));
        $this->assertSame('failed', $queuedRun->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'kill_switch.enabled', 'outcome' => 'blocked']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'kill_switch.disabled', 'outcome' => 'allowed']);
    }

    public function test_timezone_validation_and_persistence(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post('/safety/timezone', ['timezone' => 'Invalid/Zone'])
            ->assertSessionHasErrors('timezone');

        $this->actingAs($owner)->post('/safety/timezone', ['timezone' => 'Africa/Khartoum'])
            ->assertRedirect();

        $this->assertSame('Africa/Khartoum', app(GlobalKillSwitch::class)->timezone($owner->id));
    }

    public function test_linkedin_identity_never_grants_publishing_or_analytics_capability(): void
    {
        $owner = $this->owner();
        config()->set('linkedin.enabled', true);
        config()->set('linkedin.client_id', 'cid');
        config()->set('linkedin.client_secret', 'csecret');
        config()->set('linkedin.redirect_uri', 'https://agency.example.test/linkedin/callback');
        config()->set('app.url', 'https://agency.example.test');
        config()->set('app.debug', false);

        DB::table('linkedin_connections')->insert([
            'user_id' => $owner->id,
            'identity' => Crypt::encrypt(['sub' => 'member-123', 'name' => 'Founder']),
            'granted_scopes' => json_encode(['openid', 'profile']),
            'access_token' => Crypt::encryptString('fixture-access-token'),
            'expires_at' => now()->addDays(30)->timestamp,
        ]);

        // Even if server flags were flipped on, identity-only scopes cannot publish or read analytics.
        config()->set('linkedin.publish_enabled', true);
        config()->set('linkedin.analytics_enabled', true);

        $capabilities = app(LinkedInCapabilities::class);
        $matrix = collect($capabilities->matrix($owner->id)['items'])->keyBy('key');

        $this->assertSame('supported', $matrix['identity']['status']);
        $this->assertSame('needs_permission', $matrix['publish_text']['status']);
        $this->assertSame('needs_permission', $matrix['analytics_read']['status']);
        $this->assertSame('manual_only', $matrix['comments_reply']['status']);
        $this->assertSame('blocked', $matrix['bulk_automation']['status']);
        $this->assertFalse($capabilities->canPublish($owner->id)['allowed']);
        $this->assertSame('permission_missing', $capabilities->canPublish($owner->id)['code']);
    }

    public function test_audit_log_strips_secrets_and_tokens(): void
    {
        $owner = $this->owner();
        $log = app(AuditLogService::class)->record(
            $owner->id,
            'test.security',
            'blocked',
            'فشل مع Bearer super-secret-jwt و sk-liveSecret123456789',
            'linkedin',
            $owner->id,
            [
                'access_token' => 'must-never-appear',
                'api_key' => 'sk-mustNeverAppear999',
                'oauth_code' => 'code-12345',
                'safe_field' => 'ok-value',
            ],
        );

        $stored = AuditLog::query()->findOrFail($log->id);
        $serialized = json_encode($stored->toArray());
        $this->assertStringNotContainsString('super-secret-jwt', $serialized);
        $this->assertStringNotContainsString('sk-liveSecret123456789', $serialized);
        $this->assertStringNotContainsString('must-never-appear', $serialized);
        $this->assertStringNotContainsString('sk-mustNeverAppear999', $serialized);
        $this->assertStringNotContainsString('code-12345', $serialized);
        $this->assertSame(['safe_field' => 'ok-value'], $stored->context);
    }

    public function test_migration_000007_upgrade_preserves_existing_linkedin_row_without_granting_scopes(): void
    {
        $owner = $this->owner();
        $migration = require database_path('migrations/2026_12_21_000007_create_safety_and_audit_tables.php');
        $migration->down();
        try {
            DB::table('linkedin_connections')->insert([
                'user_id' => $owner->id,
                'identity' => Crypt::encrypt(['sub' => 'legacy-sub', 'name' => 'Legacy Founder']),
                'access_token' => Crypt::encryptString('legacy-token'),
                'expires_at' => now()->addDays(10)->timestamp,
            ]);
            $migration->up();
            $row = DB::table('linkedin_connections')->where('user_id', $owner->id)->first();
            $this->assertNotNull($row);
            $this->assertNull($row->granted_scopes);
            $this->assertFalse(app(LinkedInCapabilities::class)->canPublish($owner->id)['allowed']);
        } finally {
            if (! Schema::hasTable('safety_controls')) {
                $migration->up();
            }
        }
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'fixture-password-123',
        ]);
    }

    private function enableFakeLiveAi(): void
    {
        config()->set('mas_ai.driver', 'ai');
        config()->set('mas_ai.legacy_enabled', true);
        config()->set('mas_ai.provider', 'openai');
        config()->set('mas_ai.model', 'fixture-model');
        config()->set('mas_ai.openai_key', 'sk-fixture-key-12345');
        config()->set('mas_ai.legacy_monthly_request_limit', 10);
        config()->set('mas_ai.legacy_monthly_budget_cents', 100);
        config()->set('mas_ai.legacy_per_request_cents', 10);
    }
}
