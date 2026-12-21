<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\PipelineRun;
use App\Models\User;
use App\Modules\Intent\IntentRouter;
use App\Modules\Intent\MessageIntent;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class IntentRoutingTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;
    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'intent-owner@example.test', 'password' => 'fixture-password']);
        $this->conversation = $this->owner->conversations()->create(['title' => 'Owned conversation']);
        $this->actingAs($this->owner);
        Http::fake();
    }

    public static function routedMessages(): array
    {
        return [
            'Arabic content' => ['اكتب منشوراً عن بناء المنتجات', 'auto', 'content'],
            'existing content request' => ['خطط لمحتوى تقني', 'auto', 'content'],
            'short legacy plan' => ['خطة', 'auto', 'content'],
            'English content' => ['Write a LinkedIn post about engineering', 'auto', 'content'],
            'Arabic strategy' => ['أريد خطة تسويقية', 'auto', 'strategy'],
            'English strategy' => ['Create a marketing strategy', 'auto', 'strategy'],
            'Arabic status' => ['ما حالة المنشور؟', 'auto', 'status'],
            'English status' => ['draft status', 'auto', 'status'],
            'Arabic advice' => ['ما رأيك في المحتوى؟', 'auto', 'advice'],
            'English advice' => ['How can I improve my professional profile?', 'auto', 'advice'],
            'Arabic information question' => ['ما هو المحتوى؟', 'auto', 'advice'],
            'Arabic yes no question' => ['هل المحتوى مناسب؟', 'auto', 'advice'],
            'English information question' => ['What is a post?', 'auto', 'advice'],
            'English explanation' => ['Explain content', 'auto', 'advice'],
            'mere mention not a content request' => ['The previous post was good', 'auto', 'clarify'],
            'ambiguous' => ['السلام عليكم', 'auto', 'clarify'],
            'ambiguous English' => ['Hello!', 'auto', 'clarify'],
            'negated content' => ['لا تكتب منشوراً', 'auto', 'clarify'],
            'negated explicit' => ["Don't write content", 'content', 'clarify'],
            'negated desire' => ["I don't want a post", 'auto', 'clarify'],
            'Sudanese negation' => ['ماداير منشور', 'content', 'clarify'],
            'mixed writing and status' => ['اكتب منشوراً واعرض تقرير الحالة', 'auto', 'clarify'],
            'mixed explicit content' => ['اكتب منشوراً واعرض تقرير الحالة', 'content', 'clarify'],
            'mixed local routes' => ['أريد تقريراً واستراتيجية', 'auto', 'clarify'],
            'explicit content' => ['بناء منتج جديد', 'content', 'content'],
            'explicit strategy' => ['خطط', 'strategy', 'strategy'],
            'explicit status' => ['أرني الوضع', 'status', 'status'],
            'explicit advice' => ['سؤال', 'advice', 'advice'],
            'publish' => ['انشر المنشور على حسابي', 'auto', 'unsupported'],
            'publish explicit' => ['انشره الآن', 'content', 'unsupported'],
            'send DM explicit' => ['Send a DM', 'content', 'unsupported'],
            'social scheduling' => ['Schedule a post', 'content', 'unsupported'],
            'delete post' => ['احذف المنشور', 'auto', 'unsupported'],
            'link account' => ['اربط حسابي', 'strategy', 'unsupported'],
            'negated publish safety' => ['لا تنشر، اكتب منشوراً', 'content', 'unsupported'],
        ];
    }

    #[DataProvider('routedMessages')]
    public function test_conservative_bilingual_routes(string $text, string $choice, string $expected): void
    {
        $this->assertSame($expected, app(IntentRouter::class)->resolve($text, MessageIntent::from($choice))->value);
    }

    public function test_automatic_content_routes_existing_approval_pipeline(): void
    {
        $this->post($this->url(), ['content' => 'اكتب منشوراً عن الهندسة'])->assertRedirect();
        $this->assertDatabaseCount('pipeline_runs', 1);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseHas('messages', ['role' => 'owner', 'intent' => 'content', 'source' => 'pipeline']);
        $this->assertDatabaseCount('mock_publications', 0);
        $this->assertDatabaseCount('drafts', 0);
        Http::assertNothingSent();
    }

    public function test_local_routes_work_even_with_incomplete_ai_configuration_and_never_create_jobs(): void
    {
        config(['mas_ai.driver' => 'ai', 'mas_ai.provider' => null, 'mas_ai.model' => null, 'mas_ai.openai_key' => null]);

        $cases = [
            ['أريد استراتيجية', 'auto', 'strategy'],
            ['How can I improve?', 'auto', 'advice'],
            ['السلام عليكم', null, 'clarify'],
            ['لا تكتب منشوراً', 'content', 'clarify'],
            ['Publish this post', 'content', 'unsupported'],
            ['اكتب منشوراً واعرض حالة العمل', 'auto', 'clarify'],
            ['النتائج', 'status', 'status'],
        ];
        foreach ($cases as [$message, $choice, $outcome]) {
            $payload = ['content' => $message];
            if ($choice !== null) {
                $payload['intent'] = $choice;
            }
            $this->post($this->url(), $payload)->assertRedirect();
            $pair = $this->conversation->messages()->latest('id')->take(2)->get();
            $this->assertSame(['cmo', 'owner'], $pair->pluck('role')->all());
            $this->assertSame([$outcome, $outcome], $pair->pluck('intent')->all());
            $this->assertSame(['local', 'local'], $pair->pluck('source')->all());
        }

        $this->assertDatabaseCount('messages', count($cases) * 2);
        $this->assertDatabaseCount('pipeline_runs', 0);
        $this->assertDatabaseCount('tasks', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('drafts', 0);
        $this->assertDatabaseCount('mock_publications', 0);
        Http::assertNothingSent();
        $this->get('/?conversation='.$this->conversation->id)->assertInertia(fn (Assert $page) => $page
            ->where('activeConversation.messages.0.intent', 'strategy')
            ->where('activeConversation.messages.0.source', 'local')
            ->etc());
    }

    public function test_status_counts_owner_workspace_not_other_owner_or_social_claims(): void
    {
        $other = NonOwnerFixture::create('other-intent@example.test');
        $otherConversation = $other->conversations()->create(['title' => 'Other private workspace']);
        $ownerOtherConversation = $this->owner->conversations()->create(['title' => 'Owner second conversation']);

        $this->createRun($otherConversation, 'queued');
        $this->createRun($otherConversation, 'completed')->draft()->create(['content' => 'Other private draft', 'status' => 'pending']);
        $this->createRun($otherConversation, 'completed')->draft()->create(['content' => 'Another private draft', 'status' => 'mock_published']);
        $this->createRun($ownerOtherConversation, 'queued');
        $this->createRun($ownerOtherConversation, 'failed');
        $this->createRun($this->conversation, 'completed')->draft()->create(['content' => 'Own draft', 'status' => 'pending']);

        $this->post($this->url(), ['content' => 'أرني حالة المهام', 'intent' => 'status'])->assertRedirect();
        $reply = $this->conversation->messages()->latest('id')->firstOrFail();
        $this->assertSame('local', $reply->source);
        $this->assertStringContainsString('مهام المحتوى المنتظرة: 1', $reply->content);
        $this->assertStringContainsString('المكتملة: 1', $reply->content);
        $this->assertStringContainsString('المتعذرة: 1', $reply->content);
        $this->assertStringContainsString('مسودات تنتظر قرارك: 1', $reply->content);
        $this->assertStringContainsString('نشر تجريبي مكتمل: 0', $reply->content);
        $this->assertStringContainsString('لا توجد إحصاءات وصول أو تفاعل فعلية', $reply->content);
        $this->assertStringNotContainsString('Other private', $reply->content);
        $this->assertDatabaseCount('pipeline_runs', 6);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_invalid_intent_and_cross_owner_request_do_not_mutate_state(): void
    {
        $this->post($this->url(), ['content' => 'Help me', 'intent' => 'publish'])->assertSessionHasErrors('intent');
        $this->post($this->url(), ['content' => 'Help me', 'intent' => ['content']])->assertSessionHasErrors('intent');

        $other = NonOwnerFixture::create('unauthorized-intent@example.test');
        $private = $other->conversations()->create(['title' => 'Private fixture']);
        $this->post('/conversations/'.$private->id.'/messages', ['content' => 'status', 'intent' => 'status'])->assertNotFound();
        $this->actingAs($other)->post($this->url(), ['content' => 'status', 'intent' => 'status'])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('pipeline_runs', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    private function url(): string
    {
        return '/conversations/'.$this->conversation->id.'/messages';
    }

    private function createRun(Conversation $conversation, string $status): PipelineRun
    {
        $ownerMessage = $conversation->messages()->create(['role' => 'owner', 'content' => 'fixture content']);

        return $conversation->pipelineRuns()->create(['message_id' => $ownerMessage->id, 'status' => $status]);
    }
}
