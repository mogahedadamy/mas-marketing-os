<?php

namespace Tests\Feature;

use App\Models\Draft;
use App\Models\Publication;
use App\Models\User;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Operations\SystemReadiness;
use App\Modules\Operations\WorkspaceBackup;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Providers\ProviderManagement;
use App\Modules\Publishing\PublicationDispatcher;
use App\Modules\Publishing\PublicationWorker;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

final class OperationsAndBackupTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Date::setTestNow();
        Cache::forget(SystemReadiness::HEARTBEAT_CACHE_KEY);
        parent::tearDown();
    }

    public function test_health_readiness_doctor_and_scheduler_heartbeat_modes(): void
    {
        $owner = $this->owner();

        // Public /health exposes only minimal status without leaking versions or secrets.
        $health = $this->getJson('/health')->assertOk()->assertExactJson([
            'status' => 'ok',
            'db' => true,
        ]);
        $this->assertStringNotContainsString(PHP_VERSION, $health->getContent());

        // /system/readiness requires authentication.
        $this->get('/system/readiness')->assertRedirect('/login');

        // Before any scheduler tick, hosting_mode reports limited_manual clearly.
        $before = $this->actingAs($owner)->getJson('/system/readiness')->assertOk()->json();
        $this->assertTrue($before['ok']);
        $this->assertSame('limited_manual', $before['hosting_mode']);
        $this->assertFalse($before['scheduler_active']);

        // After scheduler tick, hosting_mode transitions to active_worker.
        $this->artisan('mas:dispatch-publications')->assertSuccessful();
        $after = $this->actingAs($owner)->getJson('/system/readiness')->assertOk()->json();
        $this->assertSame('active_worker', $after['hosting_mode']);
        $this->assertTrue($after['scheduler_active']);
        $this->assertNotNull($after['scheduler_last_tick']);

        // mas:doctor exits 0 on healthy environment.
        $this->artisan('mas:doctor')->assertSuccessful();
    }

    public function test_portable_backup_and_restore_preserves_encrypted_secrets_and_rejects_tampering(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();

        app(BrandMemory::class)->save($owner, [
            'revision' => 0,
            'profile' => 'Founder of Suda Technologies & MAS Smart Solution.',
            'share_with_ai' => false,
        ]);

        app(ProviderManagement::class)->update($owner->id, [
            'expected_revision' => 0,
            'enabled' => false,
            'model' => 'fixture-model',
            'monthly_request_limit' => 25,
            'monthly_budget_cents' => 500,
            'per_request_cents' => 20,
            'key_action' => 'replace',
            'api_key' => 'sk-super-secret-backup-key-999',
        ]);

        app(GlobalKillSwitch::class)->updateTimezone($owner->id, 'Africa/Khartoum');

        $conversation = $owner->conversations()->create(['title' => 'Backup Roundtrip']);
        $run = app(SubmitWork::class)->submit($conversation, 'Create a LinkedIn draft for backup check');
        app(RunPipeline::class)->execute($run->id);
        $draft = Draft::query()->where('pipeline_run_id', $run->id)->firstOrFail();

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => 'Post preserved across backup and restore.',
            'execution_mode' => 'mock',
            'scheduled_for' => '2026-12-21T15:00',
            'schedule_timezone' => 'Africa/Khartoum',
        ])->assertRedirect();
        $draft->refresh();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/approve", ['revision' => $draft->revision])->assertRedirect();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();

        $tmpFile = sys_get_temp_dir().'/mas-backup-test-'.bin2hex(random_bytes(5)).'.json';
        try {
            $this->artisan('mas:backup', ['--output' => $tmpFile])->assertSuccessful();
            $this->assertFileExists($tmpFile);

            // Secrets must NEVER appear in plaintext inside the backup archive.
            $rawBackup = (string) file_get_contents($tmpFile);
            $decodedBackup = json_decode($rawBackup, true, 512, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('sk-super-secret-backup-key-999', $rawBackup);
            $this->assertStringNotContainsString('Founder of Suda Technologies', json_encode($decodedBackup['tables']['brand_profiles']));

            // Restore requires --force flag.
            $this->artisan('mas:restore', ['path' => $tmpFile])->assertFailed();

            // Wipe workspace data completely to simulate fresh host migration.
            DB::table('publications')->delete();
            DB::table('drafts')->delete();
            DB::table('conversations')->delete();
            DB::table('brand_profiles')->delete();
            DB::table('provider_settings')->delete();
            DB::table('safety_controls')->delete();
            DB::table('users')->delete();
            $this->assertDatabaseCount('users', 0);

            // Restore atomically.
            $this->artisan('mas:restore', ['path' => $tmpFile, '--force' => true])->assertSuccessful();

            $restoredOwner = User::query()->where('email', $owner->email)->firstOrFail();
            $this->assertSame('Africa/Khartoum', app(GlobalKillSwitch::class)->timezone($restoredOwner->id));
            $this->assertSame('Founder of Suda Technologies & MAS Smart Solution.', app(BrandMemory::class)->view($restoredOwner)['profile']);
            $this->assertTrue(app(ProviderManagement::class)->view($restoredOwner->id)['has_key']);
            $this->assertDatabaseHas('publications', ['draft_id' => $draft->id, 'status' => 'scheduled']);

            // Tampered checksum must be rejected without touching DB.
            $tampered = json_decode($rawBackup, true, 512, JSON_THROW_ON_ERROR);
            $tampered['tables']['users'][0]['name'] = 'Tampered Name';
            $tamperedFile = $tmpFile.'.tampered';
            file_put_contents($tamperedFile, json_encode($tampered, JSON_THROW_ON_ERROR));
            try {
                $this->expectException(RuntimeException::class);
                app(WorkspaceBackup::class)->restoreFromFile($tamperedFile);
            } finally {
                @unlink($tamperedFile);
            }
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_restore_rejects_multi_owner_archive_per_d014(): void
    {
        $owner = $this->owner();
        $tmpFile = sys_get_temp_dir().'/mas-backup-multi-'.bin2hex(random_bytes(5)).'.json';
        try {
            app(WorkspaceBackup::class)->exportToFile($tmpFile);
            $archive = json_decode((string) file_get_contents($tmpFile), true, 512, JSON_THROW_ON_ERROR);
            $second = $archive['tables']['users'][0];
            $second['id'] = 999;
            $second['email'] = 'second@example.test';
            $archive['tables']['users'][] = $second;
            $archive['meta']['checksum_sha256'] = hash('sha256', json_encode($archive['tables'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            file_put_contents($tmpFile, json_encode($archive, JSON_THROW_ON_ERROR));

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('single-owner');
            app(WorkspaceBackup::class)->restoreFromFile($tmpFile);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_scheduled_operation_executes_after_session_close_and_worker_restart_without_duplicate(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $conversation = $owner->conversations()->create(['title' => 'Offline schedule']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write post');
        app(RunPipeline::class)->execute($run->id);
        $draft = Draft::query()->where('pipeline_run_id', $run->id)->firstOrFail();

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => 'Scheduled while browser closed.',
            'execution_mode' => 'mock',
            'scheduled_for' => '2026-12-21T10:05',
            'schedule_timezone' => 'UTC',
        ])->assertRedirect();
        $draft->refresh();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/approve", ['revision' => $draft->revision])->assertRedirect();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        // Owner logs out / closes browser completely.
        $this->actingAs($owner)->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // Due time arrives -> scheduler dispatches, worker runs twice (simulating restart/redelivery) -> executes once!
        Date::setTestNow('2026-12-21T10:05:30+00:00');
        $counts = app(PublicationDispatcher::class)->dispatchDue();
        $this->assertSame(1, $counts['queued']);

        app(PublicationWorker::class)->execute($pub->id);
        app(PublicationWorker::class)->execute($pub->id);

        $this->assertSame('mock_published', $pub->fresh()->status);
        $this->assertSame(1, $pub->fresh()->attempt_count);
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'fixture-password-123',
        ]);
    }
}
