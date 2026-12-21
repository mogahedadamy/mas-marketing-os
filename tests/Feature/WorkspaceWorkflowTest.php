<?php

namespace Tests\Feature;

use App\Jobs\ProcessPipeline;
use App\Jobs\PublishMock;
use App\Models\Conversation;
use App\Models\Draft;
use App\Models\MockPublication;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\Orchestration\RunPipeline;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class WorkspaceWorkflowTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        // The actual database queue is intentional: the tests exercise durable
        // enqueue and worker delivery rather than just Queue::fake().
        config(['queue.default' => 'database']);
        $this->withoutVite();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'valid-owner-password',
        ]);
        $this->actingAs($this->owner);
    }

    public function test_message_enqueues_work_and_duplicate_pipeline_delivery_is_harmless(): void
    {
        $conversation = $this->createConversation();
        $this->post("/conversations/{$conversation->id}/messages", ['content' => 'خطط لمحتوى تقني'])
            ->assertRedirect("/?conversation={$conversation->id}");

        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertSame(3, $conversation->tasks()->where('tasks.status', 'queued')->count());
        $this->assertDatabaseHas('tasks', [
            'department' => 'CMO', 'skill_key' => 'cmo-planner', 'skill_version' => '1.0.0',
        ]);
        $this->assertDatabaseHas('tasks', [
            'department' => 'Writer', 'skill_key' => 'content-writer', 'skill_version' => '1.0.0',
        ]);
        $this->assertDatabaseHas('tasks', [
            'department' => 'Reviewer', 'skill_key' => 'content-reviewer', 'skill_version' => '1.0.0',
        ]);

        $this->workOnce();

        $this->assertSame(3, $conversation->tasks()->where('tasks.status', 'completed')->count());
        $this->assertDatabaseCount('drafts', 1);
        $this->assertDatabaseCount('messages', 2);

        ProcessPipeline::dispatch(PipelineRun::query()->firstOrFail()->id);
        $this->workOnce();

        $this->assertDatabaseCount('drafts', 1);
        $this->assertDatabaseCount('messages', 2);
        $this->get("/?conversation={$conversation->id}")->assertInertia(
            fn (Assert $page) => $page->component('Dashboard', false)
                ->where('mode', 'mock')
                ->where('activeConversation.id', $conversation->id)
                ->where('activeConversation.drafts.0.status', 'pending')
                ->has('activeConversation.tasks', 3)
                ->has('activeConversation.messages', 2)
        );
    }

    public function test_mock_publication_requires_approval_and_is_idempotent(): void
    {
        $draft = $this->createDraft();
        $id = $draft->id;

        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertSessionHasErrors('draft');
        $this->assertDatabaseCount('mock_publications', 0);
        $this->assertDatabaseCount('jobs', 0);

        $this->post("/drafts/{$id}/approve", ['revision' => 1])->assertRedirect();
        $this->assertSame('approved', $draft->fresh()->status);
        $this->assertSame(1, $draft->fresh()->approved_revision);

        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertRedirect();
        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertRedirect();
        $this->assertDatabaseCount('mock_publications', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame('publishing', $draft->fresh()->status);

        $this->workOnce();
        $publication = MockPublication::query()->firstOrFail();
        $this->assertSame("mock:{$publication->id}", $publication->result);
        $this->assertSame('mock_published', $draft->fresh()->status);

        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertRedirect();
        $this->assertDatabaseCount('jobs', 0);
        PublishMock::dispatch($publication->id);
        $this->workOnce();

        $this->assertDatabaseCount('mock_publications', 1);
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_approval_and_mock_publication_reject_missing_or_stale_revisions(): void
    {
        $draft = $this->createDraft();
        $id = $draft->id;

        foreach (['approve', 'reject', 'mock-publish'] as $action) {
            $this->post("/drafts/{$id}/{$action}")->assertSessionHasErrors('revision');
            $this->post("/drafts/{$id}/{$action}", ['revision' => 2])->assertSessionHasErrors('revision');
        }
        $this->assertSame('pending', $draft->fresh()->status);
        $this->assertDatabaseCount('mock_publications', 0);

        $this->post("/drafts/{$id}/approve", ['revision' => 1])->assertRedirect();
        $this->post("/drafts/{$id}/approve", ['revision' => 2])->assertSessionHasErrors('revision');
        $this->post("/drafts/{$id}/mock-publish", ['revision' => 2])->assertSessionHasErrors('revision');
        $this->assertSame('approved', $draft->fresh()->status);
        $this->assertDatabaseCount('mock_publications', 0);
    }

    public function test_rejected_draft_cannot_be_approved_or_mock_published(): void
    {
        $draft = $this->createDraft();
        $id = $draft->id;

        $this->post("/drafts/{$id}/reject", ['revision' => 1])->assertRedirect();
        $this->post("/drafts/{$id}/approve", ['revision' => 1])->assertSessionHasErrors('draft');
        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertSessionHasErrors('draft');
        $this->assertSame('rejected', $draft->fresh()->status);
        $this->assertDatabaseCount('mock_publications', 0);
    }

    public function test_worker_blocks_changed_content_even_after_approval_and_enqueue(): void
    {
        $draft = $this->createDraft();
        $id = $draft->id;

        $this->post("/drafts/{$id}/approve", ['revision' => 1])->assertRedirect();
        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertRedirect();

        // Simulate corruption/admin mutation: the public UI has no edit route.
        $draft->fresh()->update(['content' => 'غير معتمد']);
        $this->workOnce();

        $this->assertDatabaseHas('mock_publications', [
            'draft_id' => $id,
            'status' => 'blocked',
            'result' => null,
        ]);
        $this->assertSame('publish_failed', $draft->fresh()->status);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_owner_cannot_read_or_modify_another_owners_conversation_or_draft(): void
    {
        $draft = $this->createDraft();
        $conversationId = $draft->run->conversation_id;

        $otherOwner = NonOwnerFixture::create('other@example.test');
        // Simulate an unauthorized record already present in the DB while
        // keeping the one canonical owner signed in.
        DB::table('conversations')->where('id', $conversationId)->update(['user_id' => $otherOwner->id]);
        $this->get('/')->assertInertia(
            fn (Assert $page) => $page->component('Dashboard', false)
                ->where('activeConversation', null)->has('conversations', 0)
        );
        $this->get("/?conversation={$conversationId}")->assertNotFound();
        $this->post("/conversations/{$conversationId}/messages", ['content' => 'Unauthorized'])->assertNotFound();
        $this->post("/drafts/{$draft->id}/approve", ['revision' => 1])->assertNotFound();
        $this->post("/drafts/{$draft->id}/reject", ['revision' => 1])->assertNotFound();
        $this->post("/drafts/{$draft->id}/mock-publish", ['revision' => 1])->assertNotFound();
        $this->assertSame('pending', $draft->fresh()->status);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_explicit_recovery_restores_committed_pipeline_without_duplicate_effects(): void
    {
        $conversation = $this->createConversation();
        $this->post("/conversations/{$conversation->id}/messages", ['content' => 'خطة محتوى'])
            ->assertRedirect();

        // Simulate a process interruption before queue delivery.
        DB::table('jobs')->delete();
        PipelineRun::query()->update(['updated_at' => now()->subMinutes(10)]);

        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->workOnce();
        $this->assertDatabaseCount('drafts', 1);
    }

    public function test_recovery_restores_mock_publication_without_reapproval_or_duplicates(): void
    {
        $draft = $this->createDraft();
        $id = $draft->id;
        $this->post("/drafts/{$id}/approve", ['revision' => 1])->assertRedirect();
        $this->post("/drafts/{$id}/mock-publish", ['revision' => 1])->assertRedirect();

        $approvalHash = $draft->fresh()->approval_hash;
        DB::table('jobs')->delete();
        MockPublication::query()->update(['updated_at' => now()->subMinutes(10)]);

        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->artisan('mas:recover-pending')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->workOnce();
        $this->assertDatabaseCount('mock_publications', 1);
        $this->assertSame('mock_published', $draft->fresh()->status);
        $this->assertSame($approvalHash, $draft->fresh()->approval_hash);
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_pipeline_rejects_unrecognized_pinned_skill_before_creating_a_draft(): void
    {
        $conversation = $this->createConversation();
        $this->post("/conversations/{$conversation->id}/messages", ['content' => 'خطة'])
            ->assertRedirect();
        $run = PipelineRun::query()->firstOrFail();
        $run->tasks()->where('department', 'Writer')->update(['skill_version' => '9.0.0']);

        try {
            app(RunPipeline::class)->execute($run->id);
            $this->fail('An unknown pinned skill version must be rejected.');
        } catch (DomainException) {
            $this->assertDatabaseCount('drafts', 0);
            $this->assertDatabaseCount('messages', 1);
            $this->assertSame(3, $run->tasks()->where('status', 'queued')->count());
        }
    }

    public function test_validation_rejects_empty_and_oversized_messages_without_jobs(): void
    {
        $conversation = $this->createConversation();

        $this->post("/conversations/{$conversation->id}/messages", ['content' => '   '])
            ->assertSessionHasErrors('content');
        $this->post("/conversations/{$conversation->id}/messages", ['content' => str_repeat('x', 4001)])
            ->assertSessionHasErrors('content');
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('messages', 0);
    }

    private function createConversation(): Conversation
    {
        $this->post('/conversations', ['title' => 'Test conversation'])->assertRedirect();

        return $this->owner->conversations()->firstOrFail();
    }

    private function createDraft(): Draft
    {
        $conversation = $this->createConversation();
        $this->post("/conversations/{$conversation->id}/messages", ['content' => 'محتوى تقني'])
            ->assertRedirect();
        $this->workOnce();

        return Draft::query()->firstOrFail();
    }

    private function workOnce(): void
    {
        $this->assertSame(0, Artisan::call('queue:work', [
            '--once' => true,
            '--queue' => 'default',
            '--tries' => 1,
            '--sleep' => 0,
        ]));
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }
}
