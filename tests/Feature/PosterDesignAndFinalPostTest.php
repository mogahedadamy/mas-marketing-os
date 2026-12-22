<?php

namespace Tests\Feature;

use App\Models\AiProviderConnection;
use App\Models\User;
use App\Modules\AI\AiFailure;
use App\Modules\Approval\DraftDecisions;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class PosterDesignAndFinalPostTest extends TestCase
{
    use DatabaseMigrations;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'poster@example.test',
            'password' => 'fixture-password',
        ]);
        $this->actingAs($this->owner);
    }

    public function test_designs_mock_svg_poster_populates_caption_hashtags_and_streams_with_sandbox_csp(): void
    {
        $conversation = $this->owner->conversations()->create(['title' => 'Poster studio']);
        $run = app(SubmitWork::class)->submit($conversation, 'اكتب منشورًا عن هندسة البرمجيات وتطوير المنتجات بالذكاء الاصطناعي');
        app(RunPipeline::class)->execute($run->id);
        $draft = $run->fresh()->draft;

        $this->assertNotEmpty($draft->caption);
        $this->assertNotEmpty($draft->hashtags);

        // Approve first to verify designing a poster resets approval so owner re-approves the final post.
        app(DraftDecisions::class)->approve($draft->id, $this->owner->id, $draft->revision);
        $this->assertSame('approved', $draft->fresh()->status);

        $this->post(route('drafts.design-poster', $draft->id), [
            'dimensions' => '1080x1350',
            'design_type' => 'social_poster',
            'language' => 'ar',
            'design_notes' => 'تصميم عصري هادئ',
        ])->assertSessionHasNoErrors();

        $updated = $draft->fresh();
        $this->assertSame('pending', $updated->status);
        $this->assertNull($updated->approval_hash);
        $this->assertSame('mock_svg', $updated->poster_source);
        $this->assertSame('1080x1350', $updated->poster_dimensions);
        $this->assertSame('image/svg+xml', $updated->poster_mime);

        $stream = $this->get(route('drafts.poster', $updated->id))->assertOk();
        $this->assertSame('image/svg+xml', $stream->headers->get('Content-Type'));
        $this->assertSame('sandbox', $stream->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('<svg', $stream->getContent());
        $this->assertStringContainsString('width="1080" height="1350"', $stream->getContent());

        // Edit caption & hashtags alongside content.
        $this->post(route('drafts.edit', $updated->id), [
            'revision' => $updated->revision,
            'content' => $updated->content,
            'caption' => 'كابشن تسويقي معدّل يدويًا',
            'hashtags' => '#تسويق، #منتجات #MAS',
        ])->assertSessionHasNoErrors();
        $this->assertSame('كابشن تسويقي معدّل يدويًا', $updated->fresh()->caption);
        $this->assertSame(['#تسويق', '#منتجات', '#MAS'], $updated->fresh()->hashtags);

        @unlink(storage_path('app/posters/'.basename($updated->poster_path)));
    }

    public function test_live_poster_generation_uses_routed_token_router_image_model_and_maps_errors(): void
    {
        $conn = AiProviderConnection::query()->create([
            'user_id' => $this->owner->id,
            'label' => 'Token Router Images',
            'provider_type' => 'openai_compatible',
            'base_url' => 'https://api.tokenrouter.example/v1',
            'api_key' => 'tr-image-key-12345',
            'default_model' => 'openai/gpt-image-1',
            'is_active' => true,
            'revision' => 1,
        ]);
        $this->post(route('settings.delegation.save'), [
            'role_key' => 'poster_designer',
            'connection_id' => $conn->id,
            'model' => 'openai/gpt-image-1',
        ])->assertSessionHasNoErrors();

        $conversation = $this->owner->conversations()->create(['title' => 'AI Poster']);
        $run = app(SubmitWork::class)->submit($conversation, 'إطلاق منتج جديد للمطورين');
        app(RunPipeline::class)->execute($run->id);
        $draft = $run->fresh()->draft;

        config(['mas_ai.driver' => 'ai']);

        // 1x1 valid PNG bytes.
        $tinyPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        Http::fake([
            'https://api.tokenrouter.example/v1/images/generations' => Http::sequence()
                ->push(['data' => [['b64_json' => base64_encode($tinyPng)]]], 200)
                ->push(['error' => ['message' => 'no credits']], 402),
        ]);

        $this->post(route('drafts.design-poster', $draft->id), [
            'dimensions' => '1080x1080',
            'design_type' => 'product_launch',
            'language' => 'en',
        ])->assertSessionHasNoErrors();

        $updated = $draft->fresh();
        $this->assertSame('ai_image', $updated->poster_source);
        $this->assertSame('openai/gpt-image-1', $updated->poster_model);
        $this->assertSame('image/png', $updated->poster_mime);
        @unlink(storage_path('app/posters/'.basename($updated->poster_path)));

        // Second call returns 402 → clear Arabic diagnostic flash error without secret leak.
        $this->post(route('drafts.design-poster', $draft->id), [
            'dimensions' => '1080x1080',
            'design_type' => 'product_launch',
            'language' => 'en',
        ])->assertSessionHas('error', AiFailure::CREDITS);
    }
}
