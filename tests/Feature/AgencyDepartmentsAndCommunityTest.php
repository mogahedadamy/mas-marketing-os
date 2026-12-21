<?php

namespace Tests\Feature;

use App\Models\CommunityItem;
use App\Models\CreativeBrief;
use App\Models\User;
use App\Modules\Agency\CommunityTriageService;
use App\Modules\Agency\DepartmentCatalog;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class AgencyDepartmentsAndCommunityTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'agency-specialist@example.test',
            'password' => 'fixture-password',
        ]);
        $this->actingAs($this->owner);
    }

    public function test_department_catalog_exposes_seven_departments_with_no_external_permissions(): void
    {
        $departments = DepartmentCatalog::all();
        $this->assertCount(7, $departments);
        foreach ($departments as $department) {
            $this->assertSame('none', $department['external_permissions']);
            $this->assertNotEmpty($department['skills']);
        }
    }

    public function test_generates_single_visual_and_carousel_creative_briefs_and_audits(): void
    {
        $conversation = $this->owner->conversations()->create(['title' => 'Brief test']);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب منشورًا تقنيًا عن معمارية Laravel');
        app(RunPipeline::class)->execute($run->id);
        $draft = $run->fresh()->draft;
        $this->assertNotNull($draft);

        $this->post(route('drafts.creative-brief', $draft->id), ['format' => 'single_visual'])
            ->assertSessionHasNoErrors();
        $brief = CreativeBrief::query()->where('draft_id', $draft->id)->firstOrFail();
        $this->assertSame('single_visual', $brief->format);
        $this->assertNull($brief->slides);
        $this->assertNotEmpty($brief->alt_text);

        $this->post(route('drafts.creative-brief', $draft->id), ['format' => 'carousel'])
            ->assertSessionHasNoErrors();
        $updated = CreativeBrief::query()->where('draft_id', $draft->id)->firstOrFail();
        $this->assertSame($brief->id, $updated->id);
        $this->assertSame('carousel', $updated->format);
        $this->assertCount(4, $updated->slides);

        $this->assertDatabaseHas('audit_logs', ['event' => 'creative_brief.generated', 'user_id' => $this->owner->id]);

        // Unowned draft is rejected with 404.
        $this->post(route('drafts.creative-brief', 99999), ['format' => 'single_visual'])->assertNotFound();
    }

    public function test_community_triage_classifies_encrypts_and_enforces_approval_before_copy(): void
    {
        $leadComment = 'كم سعر الاشتراك؟ نريد عرض توضيحي وتواصل لشراكة';
        $this->post(route('community.store'), [
            'platform' => 'linkedin',
            'author_label' => 'مدير متجر',
            'comment_text' => $leadComment,
        ])->assertSessionHasNoErrors();

        $lead = CommunityItem::query()->firstOrFail();
        $this->assertSame('lead', $lead->classification);
        $this->assertSame('high', $lead->priority);
        $this->assertSame('pending', $lead->status);

        // Raw database columns must store ciphertext, never plaintext.
        $raw = DB::table('community_items')->where('id', $lead->id)->first();
        $this->assertStringNotContainsString($leadComment, (string) $raw->comment_text);
        $this->assertStringNotContainsString('أهلًا بك', (string) $raw->suggested_reply);

        // Copy before approval must fail validation.
        $this->post(route('community.copy', $lead->id))->assertSessionHasErrors('status');

        $this->post(route('community.approve', $lead->id))->assertSessionHasNoErrors();
        $this->assertSame('approved', $lead->fresh()->status);

        $this->post(route('community.copy', $lead->id))->assertSessionHasNoErrors();
        $this->assertSame('copied', $lead->fresh()->status);

        $service = app(CommunityTriageService::class);
        $tech = $service->create($this->owner->id, ['platform' => 'x', 'comment_text' => 'كيف حللت مشكلة Laravel API error؟']);
        $this->assertSame('technical_question', $tech->classification);

        $sensitive = $service->create($this->owner->id, ['platform' => 'linkedin', 'comment_text' => 'هذه شكوى ومخالفة قانونية']);
        $this->assertSame('sensitive', $sensitive->classification);
        $this->assertSame('high', $sensitive->priority);
        $this->assertStringContainsString(CommunityTriageService::SENSITIVE_WARNING, (string) $sensitive->suggested_reply);

        $feedback = $service->create($this->owner->id, ['platform' => 'instagram', 'comment_text' => 'طرح رائع ومفيد جدًا']);
        $this->assertSame('feedback', $feedback->classification);

        $this->post(route('community.dismiss', $feedback->id))->assertSessionHasNoErrors();
        $this->assertSame('dismissed', $feedback->fresh()->status);

        $this->assertDatabaseHas('audit_logs', ['event' => 'community.item_logged']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community.reply_approved']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community.reply_copied']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'community.item_dismissed']);
    }
}
