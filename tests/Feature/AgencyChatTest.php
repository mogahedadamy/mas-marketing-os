<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class AgencyChatTest extends TestCase
{
    use DatabaseMigrations;

    public function test_private_memory_and_plan_followups_are_local_and_thread_scoped(): void
    {
        $this->withoutVite();
        Http::fake();
        config(['mas_ai.driver' => 'ai']);
        $owner = User::create(['name' => 'Owner', 'email' => 'test@example.test', 'password' => 'fixture-password']);
        $this->actingAs($owner);
        $a = $owner->conversations()->create(['title' => 'A']);
        $b = $owner->conversations()->create(['title' => 'B']);
        $send = function ($thread, $text) {
            $this->post("/conversations/{$thread->id}/messages", ['content' => $text])
                ->assertRedirect()->assertSessionHasNoErrors();

            return $thread->messages()->latest('id')->firstOrFail()->content;
        };

        $send($a, 'تذكر أن جمهوري أصحاب المتاجر private-brief');
        $this->get('/?conversation='.$a->id)->assertSee('private-brief');
        $this->get('/?conversation='.$b->id)->assertDontSee('private-brief');
        $first = $send($a, 'عايز حملة لزيادة المبيعات على Instagram');
        $this->assertStringContainsString('أصحاب المتاجر', $first);
        $this->assertStringContainsString('لم أجد خطة', $send($b, 'خليها للمطورين'));
        $next = $send($a, 'خليها للمطورين');
        foreach (['تطوير البرمجيات', 'Instagram', 'طلبات العرض الجادة'] as $phrase) {
            $this->assertStringContainsString($phrase, $next);
        }
        $send($a, 'عدل الخطة وانشرها');
        $send($a, 'امسح الذاكرة');
        $this->get('/?conversation='.$a->id)->assertDontSee('private-brief');
        $this->assertDatabaseCount('campaign_assignments', 8);
        $this->assertDatabaseCount('conversation_notes', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('provider_attempts', 0);
        Http::assertNothingSent();
    }
}
