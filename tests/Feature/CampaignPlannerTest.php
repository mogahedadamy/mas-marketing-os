<?php

namespace Tests\Feature;

use App\Models\CampaignAssignment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Modules\Campaign\CampaignPlanner;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CampaignPlannerTest extends TestCase
{
    use DatabaseMigrations;

    private Conversation $conversation;
    private CampaignPlanner $planner;

    protected function setUp(): void
    {
        parent::setUp();
        $owner = User::create(['name' => 'Owner', 'email' => 'campaign@example.test', 'password' => 'fixture-password']);
        $this->conversation = $owner->conversations()->create(['title' => 'Plan']);
        $this->planner = app(CampaignPlanner::class);
        Http::fake();
    }

    public function test_department_handoff_is_local_pinned_and_replay_safe(): void
    {
        $message = $this->brief('خطة لزيادة مبيعات حساباتي لأصحاب المتاجر');
        $reply = $this->planner->plan($this->conversation, $message, $message->content);
        $rows = CampaignAssignment::orderBy('position')->get();
        $this->assertSame(['strategy', 'audience', 'editorial', 'measurement'], $rows->pluck('department')->all());
        foreach ($rows as $row) {
            $this->assertSame('campaign-'.$row->department, $row->skill_key);
            $this->assertSame('1.0.0', $row->skill_version);
            $this->assertStringContainsString($row->output['text'], $reply);
            $this->assertStringNotContainsString($row->output['text'], $row->getRawOriginal('output'));
        }
        $this->assertStringContainsString('فرق المخزون', $reply);
        $this->assertStringContainsString('طلبات العرض الجادة', $reply);
        $this->assertSame($reply, $this->planner->plan($this->conversation, $message, 'Different strategy'));
        $this->assertDatabaseCount('campaign_assignments', 4);
        foreach (['jobs', 'tasks', 'pipeline_runs', 'drafts', 'mock_publications', 'provider_attempts'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        Http::assertNothingSent();
    }

    public function test_english_objective_channel_and_audience_change_the_plan(): void
    {
        $message = $this->brief('Instagram engagement strategy for software developers');
        $reply = $this->planner->plan($this->conversation, $message, $message->content);
        foreach (['Instagram', 'تطوير البرمجيات', 'سلسلة شرائح', 'عدد التعليقات'] as $term) {
            $this->assertStringContainsString($term, $reply);
        }
        $message->delete();
        $this->assertDatabaseCount('campaign_assignments', 0);
    }

    public function test_latest_specific_refinements_win_without_erasing_unmentioned_fields(): void
    {
        $message = $this->brief('خليها للمطورين');
        $brief = "متاجر Instagram مبيعات private-note\nخليها للمطورين\nFacebook";
        $reply = $this->planner->plan($this->conversation, $message, $brief);
        $this->assertStringContainsString('Facebook', $reply);
        $this->assertStringContainsString('تطوير البرمجيات', $reply);
        $this->assertStringContainsString('طلبات العرض الجادة', $reply);
        $this->assertStringNotContainsString('متاجر', $reply);
        $this->assertStringNotContainsString('private-note', $reply);
    }

    public function test_cannot_attach_an_assignment_to_another_conversation(): void
    {
        $other = $this->conversation->user->conversations()->create(['title' => 'Other']);
        $this->expectException(DomainException::class);
        $this->planner->plan($other, $this->brief('strategy'), 'strategy');
    }

    public function test_no_orphans_after_outer_message_transaction_rollback(): void
    {
        DB::beginTransaction();
        try {
            $this->planner->plan($this->conversation, $this->brief('strategy'), 'strategy');
            $this->assertDatabaseCount('campaign_assignments', 4);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('campaign_assignments', 0);
    }

    private function brief(string $text): Message
    {
        return $this->conversation->messages()->create([
            'role' => 'owner', 'intent' => 'strategy', 'source' => 'local', 'content' => $text,
        ]);
    }
}
