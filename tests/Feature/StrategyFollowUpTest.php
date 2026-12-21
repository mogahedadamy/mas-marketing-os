<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Intent\StrategyFollowUp;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

final class StrategyFollowUpTest extends TestCase
{
    use DatabaseMigrations;

    public function test_followups_stay_in_one_thread_and_stop_at_latest_plan(): void
    {
        $owner = User::create(['name' => 'Owner', 'email' => 'test@example.test', 'password' => 'fixture-password']);
        $thread = $owner->conversations()->create(['title' => 'A']);
        $other = $owner->conversations()->create(['title' => 'B']);
        $service = app(StrategyFollowUp::class);
        $this->assertNull($service->brief($thread, 'خلّيها للمؤسسين'));
        $this->assertSame('خطة جديدة', $service->brief($thread, 'خطة جديدة'));
        foreach (['أول حملة', 'حملة تقنية', 'خصصها للمطورين'] as $text) {
            $thread->messages()->create(['role' => 'owner', 'intent' => 'strategy', 'source' => 'local', 'content' => $text]);
        }
        $this->assertNull($service->brief($other, 'revise the plan'));
        $this->assertSame("حملة تقنية\nخصصها للمطورين\nعدل الخطة للأسبوع القادم", $service->brief($thread, 'عدل الخطة للأسبوع القادم'));
    }
}
