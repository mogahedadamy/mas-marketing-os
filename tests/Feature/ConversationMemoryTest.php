<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\User;
use App\Modules\Memory\ConversationMemory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class ConversationMemoryTest extends TestCase
{
    use DatabaseMigrations;

    private Conversation $chat;
    private ConversationMemory $memory;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'test-password']);
        $this->chat = $owner->conversations()->create(['title' => 'A']);
        $this->memory = app(ConversationMemory::class);
    }

    public function test_private_memory_is_encrypted_replaceable_and_scoped(): void
    {
        $another = $this->chat->user->conversations()->create(['title' => 'B']);
        $note = 'الجمهور المستهدف مطورو البرمجيات';
        $reply = $this->memory->handle($this->chat, 'تذكر أن '.$note);
        $this->assertStringNotContainsString($note, $reply);
        $this->assertSame($note, $this->memory->read($this->chat->fresh()));
        $this->assertNull($this->memory->read($another));
        $this->assertStringNotContainsString($note, $this->memory->handle($this->chat, 'ماذا تتذكر؟'));
        $this->assertStringNotContainsString($note, DB::table('conversation_notes')->value('note'));
        $this->assertArrayNotHasKey('note', ConversationNote::first()->toArray());

        $this->memory->handle($another, 'Remember: keep this');
        $this->memory->handle($this->chat, 'Remember that preference changed');
        $this->assertSame('preference changed', $this->memory->read($this->chat));
        $this->assertDatabaseCount('conversation_notes', 2);
        $this->assertStringNotContainsString('preference changed', $this->memory->handle($this->chat, 'What do you remember?'));
        $this->memory->handle($this->chat, 'انسَ الذاكرة');
        $this->assertNull($this->memory->read($this->chat));
        $this->assertSame('keep this', $this->memory->read($another));
        $this->memory->handle($another, 'forget memory');
        $this->assertDatabaseCount('conversation_notes', 0);
        $this->assertDatabaseCount('messages', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertNothingSent();
    }

    public function test_invalid_input_preserves_the_existing_note(): void
    {
        $this->memory->handle($this->chat, 'تذكر أن الموضوع هو التجارة');
        foreach (['remember', 'تذكر أن', 'remember api_key=example', 'تذكر كلمة المرور هي 123', 'Remember: sk-example-long-test', 'remember '.str_repeat('x', 801)] as $command) {
            $this->assertStringContainsString('لم أغيّر', $this->memory->handle($this->chat, $command));
        }
        foreach (['اكتب منشورًا عن الذاكرة', 'Do not forget memory', 'انس الذاكرة؟'] as $text) {
            $this->assertNull($this->memory->handle($this->chat, $text));
        }
        $this->assertSame('الموضوع هو التجارة', $this->memory->read($this->chat));
        $this->chat->delete();
        $this->assertDatabaseCount('conversation_notes', 0);
    }

    public function test_non_owner_conversation_cannot_use_memory(): void
    {
        $chat = NonOwnerFixture::create('other@example.test')->conversations()->create(['title' => 'unavailable']);
        $this->assertNull($this->memory->read($chat));
        $this->expectException(ModelNotFoundException::class);
        $this->memory->handle($chat, 'remember this');
    }
}
