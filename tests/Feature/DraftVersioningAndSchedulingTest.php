<?php

namespace Tests\Feature;

use App\Jobs\ExecutePublication;
use App\Models\Draft;
use App\Models\Publication;
use App\Models\User;
use App\Modules\Approval\ApprovalFingerprint;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Publishing\PublicationDispatcher;
use App\Modules\Publishing\PublicationWorker;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DraftVersioningAndSchedulingTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_editing_content_destination_or_schedule_invalidates_approval_and_cancels_pending_schedule(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $draft = $this->createApprovedDraft($owner, '2026-12-21T15:00', 'Africa/Khartoum');

        // Schedule the approved draft (15:00 Africa/Khartoum = 13:00 UTC).
        $this->actingAs($owner)
            ->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])
            ->assertRedirect();

        $publication = Publication::query()->where('draft_id', $draft->id)->firstOrFail();
        $this->assertSame('scheduled', $publication->status);
        $this->assertSame('2026-12-21T13:00:00.000000Z', $publication->scheduled_for->utc()->toISOString());

        // Stale revision edit is rejected server-side.
        $this->actingAs($owner)
            ->post("/drafts/{$draft->id}/edit", [
                'revision' => $draft->revision - 1,
                'content' => 'Stale attempt',
            ])
            ->assertSessionHasErrors('revision');

        // Editing content creates a new revision, invalidates approval, and cancels the pending schedule.
        $oldRevision = $draft->revision;
        $this->actingAs($owner)
            ->post("/drafts/{$draft->id}/edit", [
                'revision' => $oldRevision,
                'content' => 'Updated founder post content after review.',
                'execution_mode' => 'mock',
                'scheduled_for' => '2026-12-21T16:00',
                'schedule_timezone' => 'Africa/Khartoum',
            ])
            ->assertRedirect();

        $draft->refresh();
        $publication->refresh();
        $this->assertSame($oldRevision + 1, $draft->revision);
        $this->assertSame('pending', $draft->status);
        $this->assertNull($draft->approval_hash);
        $this->assertSame('cancelled', $publication->status);
        $this->assertSame('approval_invalidated', $publication->failure_code);
        $this->assertDatabaseCount('draft_versions', 3);

        // Attempting to schedule unapproved revision fails server-side.
        $this->actingAs($owner)
            ->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])
            ->assertSessionHasErrors('draft');

        // Even if a stale worker tries to run the old cancelled publication, nothing executes.
        app(PublicationWorker::class)->execute($publication->id);
        $this->assertSame('cancelled', $publication->fresh()->status);
    }

    public function test_future_schedule_never_executes_early_and_missed_window_does_not_auto_burst(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $draft = $this->createApprovedDraft($owner, '2026-12-21T11:00', 'UTC');

        $this->actingAs($owner)
            ->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])
            ->assertRedirect();

        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        // Worker invoked 30 minutes early must NOT execute.
        Date::setTestNow('2026-12-21T10:30:00+00:00');
        app(PublicationWorker::class)->execute($pub->id);
        $this->assertSame('scheduled', $pub->fresh()->status);
        $this->assertSame(0, $pub->fresh()->attempt_count);

        // Dispatcher after prolonged downtime (40 minutes late > 15m grace window) marks missed, never auto-bursts!
        Date::setTestNow('2026-12-21T11:40:00+00:00');
        $counts = app(PublicationDispatcher::class)->dispatchDue();
        $this->assertSame(1, $counts['missed']);
        $this->assertSame(0, $counts['queued']);
        $this->assertSame('missed', $pub->fresh()->status);
        $this->assertSame('missed_window', $pub->fresh()->failure_code);
        Queue::assertNotPushed(ExecutePublication::class);
    }

    public function test_idempotent_schedule_reschedule_cancel_during_kill_switch_and_manual_copy(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $draft = $this->createApprovedDraft($owner, '2026-12-21T12:00', 'UTC');

        // Duplicate schedule posts produce a single publication via deterministic idempotency key.
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $this->assertDatabaseCount('publications', 1);

        $pub = Publication::query()->firstOrFail();

        // Cancel remains available even while GlobalKillSwitch is active.
        app(GlobalKillSwitch::class)->pause($owner->id, 'صيانة');
        $this->actingAs($owner)->post("/publications/{$pub->id}/cancel")->assertRedirect();
        $this->assertSame('cancelled', $pub->fresh()->status);
        $this->assertNotNull($pub->fresh()->cancelled_at);

        // Rescheduling a fresh scheduled item invalidates approval and requires new approval.
        app(GlobalKillSwitch::class)->resume($owner->id);
        $draft2 = $this->createApprovedDraft($owner, '2026-12-21T14:00', 'UTC');
        $this->actingAs($owner)->post("/drafts/{$draft2->id}/schedule", ['revision' => $draft2->revision])->assertRedirect();
        $pub2 = Publication::query()->where('draft_id', $draft2->id)->firstOrFail();

        $this->actingAs($owner)->post("/publications/{$pub2->id}/reschedule", [
            'scheduled_for' => '2026-12-21T16:30',
            'schedule_timezone' => 'UTC',
        ])->assertRedirect();

        $this->assertSame('cancelled', $pub2->fresh()->status);
        $this->assertSame('pending', $draft2->fresh()->status);
        $this->assertNull($draft2->fresh()->approval_hash);

        // Manual copy records audit without claiming external publication.
        $this->actingAs($owner)
            ->post("/drafts/{$draft2->id}/manual-copy", ['revision' => $draft2->fresh()->revision])
            ->assertRedirect();
        $this->assertSame('pending', $draft2->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'publication.manual_copied', 'outcome' => 'manual']);
    }

    public function test_invalid_or_past_schedule_datetime_is_rejected(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        $owner = $this->owner();
        $draft = $this->createDraft($owner);

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => $draft->content,
            'scheduled_for' => '2026-12-21T09:00',
            'schedule_timezone' => 'UTC',
        ])->assertSessionHasErrors('scheduled_for');

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => $draft->content,
            'scheduled_for' => 'not-a-date',
            'schedule_timezone' => 'UTC',
        ])->assertSessionHasErrors('scheduled_for');
    }

    public function test_migration_000008_upgrade_preserves_legacy_mock_approval_without_external_permission(): void
    {
        $owner = $this->owner();
        $migration = require database_path('migrations/2026_12_21_000008_create_publishing_and_analytics_tables.php');
        $media = require database_path('migrations/2026_12_22_120001_li03_media.php');
        $media->down();
        $migration->down();
        try {
            $draft = $this->createDraft($owner);
            $legacyHash = app(ApprovalFingerprint::class)->legacyMockHash($draft, $owner->id);
            $draft->update([
                'status' => 'approved',
                'approval_hash' => $legacyHash,
                'approved_revision' => $draft->revision,
                'approved_by' => $owner->id,
                'approved_at' => now(),
            ]);

            $migration->up();
            $upgraded = Draft::query()->findOrFail($draft->id);
            $this->assertSame('mock', $upgraded->execution_mode);
            $this->assertSame('mock:linkedin', $upgraded->destination_account_key);
            $this->assertTrue(app(ApprovalFingerprint::class)->isValid($upgraded, $owner->id));

            // Switching to external mode immediately invalidates the legacy hash.
            $upgraded->execution_mode = 'linkedin_api';
            $this->assertFalse(app(ApprovalFingerprint::class)->isValid($upgraded, $owner->id));
        } finally {
            if (! Schema::hasTable('publications')) {
                $migration->up();
            }
            $media->up();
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

    private function createDraft(User $owner): Draft
    {
        $conversation = $owner->conversations()->create(['title' => 'LI-02 Draft']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write a LinkedIn founder post');
        app(RunPipeline::class)->execute($run->id);

        return Draft::query()->where('pipeline_run_id', $run->id)->firstOrFail();
    }

    private function createApprovedDraft(User $owner, ?string $scheduledFor, string $timezone): Draft
    {
        $draft = $this->createDraft($owner);
        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => 'Founder post ready for approval.',
            'execution_mode' => 'mock',
            'scheduled_for' => $scheduledFor,
            'schedule_timezone' => $timezone,
        ])->assertRedirect();

        $draft->refresh();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/approve", ['revision' => $draft->revision])->assertRedirect();

        return $draft->fresh();
    }
}
