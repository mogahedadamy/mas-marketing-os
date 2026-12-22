<?php

namespace Tests\Feature;

use App\Models\Draft;
use App\Models\PostAnalyticsSnapshot;
use App\Models\Publication;
use App\Models\User;
use App\Modules\Analytics\PostAnalyticsService;
use App\Modules\Orchestration\RunPipeline;
use App\Modules\Orchestration\SubmitWork;
use App\Modules\Publishing\PublicationDispatcher;
use App\Modules\Publishing\PublicationWorker;
use App\Modules\Safety\GlobalKillSwitch;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class LinkedInPublishingAndAnalyticsTest extends TestCase
{
    use DatabaseMigrations;

    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_official_linkedin_text_publish_contract_and_no_secret_leak(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], publishEnabled: true);
        $draft = $this->approvedExternalDraft($owner);

        Http::fake([
            'https://api.linkedin.com/rest/posts' => Http::response('', 201, [
                'x-restli-id' => 'urn:li:share:778899001122',
            ]),
        ]);

        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        app(PublicationWorker::class)->execute($pub->id);

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.linkedin.com/rest/posts'
                && $request->hasHeader('Authorization', 'Bearer fixture-linkedin-secret-token')
                && $request->hasHeader('LinkedIn-Version', '202611')
                && $request->hasHeader('X-Restli-Protocol-Version', '2.0.0')
                && $request['author'] === 'urn:li:person:founder-sub-42'
                && $request['commentary'] === 'Official LinkedIn post body'
                && $request['lifecycleState'] === 'PUBLISHED';
        });

        $pub->refresh();
        $this->assertSame('published', $pub->status);
        $this->assertSame('urn:li:share:778899001122', $pub->external_post_id);
        $this->assertSame(201, $pub->http_status);
        $this->assertSame('published', $draft->fresh()->status);

        // No token appears anywhere in publications or audit_logs.
        $dump = json_encode([$pub->toArray(), DB::table('audit_logs')->get()->toArray()]);
        $this->assertStringNotContainsString('fixture-linkedin-secret-token', $dump);
        $this->assertStringNotContainsString('founder-sub-42', $dump);
    }

    public function test_missing_scope_expired_token_or_disconnected_account_blocks_cleanly_without_http(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile'], publishEnabled: true);
        $draft = $this->approvedExternalDraft($owner);

        // Identity-only connection cannot enqueue external publish.
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])
            ->assertSessionHasErrors('draft');
        Http::assertNothingSent();

        // Grant scope to enqueue, then expire token before worker executes.
        DB::table('linkedin_connections')->where('user_id', $owner->id)
            ->update(['granted_scopes' => json_encode(['openid', 'profile', 'w_member_social'])]);

        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        DB::table('linkedin_connections')->where('user_id', $owner->id)
            ->update(['expires_at' => now()->subMinute()->timestamp]);

        app(PublicationWorker::class)->execute($pub->id);
        $this->assertSame('blocked', $pub->fresh()->status);
        $this->assertSame('token_expired', $pub->fresh()->failure_code);
        Http::assertNothingSent();
    }

    public function test_kill_switch_holds_external_publications_and_resume_does_not_auto_burst(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], publishEnabled: true);
        $draft = $this->approvedExternalDraft($owner, '2026-12-21T10:05');

        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();
        $pub = Publication::query()->where('draft_id', $draft->id)->firstOrFail();

        // Activate kill switch before due time -> immediately pauses held external schedule.
        app(GlobalKillSwitch::class)->pause($owner->id, 'إيقاف طارئ');
        $this->assertSame('paused', $pub->fresh()->status);

        // Even after resuming past due time, dispatcher does NOT auto-fire paused items.
        app(GlobalKillSwitch::class)->resume($owner->id);
        Date::setTestNow('2026-12-21T10:06:00+00:00');
        $counts = app(PublicationDispatcher::class)->dispatchDue();
        $this->assertSame(0, $counts['queued']);
        $this->assertSame('paused', $pub->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_http_failure_classification_401_403_429_5xx_redirect_and_timeout(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], publishEnabled: true);

        $step = 0;
        Http::fake([
            'https://api.linkedin.com/rest/posts' => function () use (&$step) {
                $step++;

                return match ($step) {
                    1 => Http::response(['message' => 'Unauthorized'], 401),
                    2 => Http::response(['message' => 'Forbidden'], 403),
                    3 => Http::response([], 429, ['Retry-After' => '180']),
                    4 => Http::response('Upstream error', 503),
                    5 => throw new ConnectionException('timed out'),
                    6 => Http::response('', 302, ['Location' => 'https://evil.example']),
                    default => Http::response('', 500),
                };
            },
        ]);

        // 401 -> terminal failed (unauthorized)
        $pub401 = $this->queuedExternalPublication($owner, 'Post 401');
        app(PublicationWorker::class)->execute($pub401->id);
        $this->assertSame('failed', $pub401->fresh()->status);
        $this->assertSame('unauthorized', $pub401->fresh()->failure_code);

        $this->assertFalse(app(\App\Modules\LinkedIn\LinkedInCapabilities::class)->canPublish($owner->id)['allowed']);
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], true);
        // 403 -> terminal failed (forbidden)
        $pub403 = $this->queuedExternalPublication($owner, 'Post 403');
        app(PublicationWorker::class)->execute($pub403->id);
        $this->assertSame('failed', $pub403->fresh()->status);
        $this->assertSame('forbidden', $pub403->fresh()->failure_code);

        $this->assertFalse(app(\App\Modules\LinkedIn\LinkedInCapabilities::class)->canPublish($owner->id)['allowed']);
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], true);
        // 429 -> scheduled retry respecting Retry-After
        $pub429 = $this->queuedExternalPublication($owner, 'Post 429');
        app(PublicationWorker::class)->execute($pub429->id);
        $this->assertSame('scheduled', $pub429->fresh()->status);
        $this->assertSame('rate_limited', $pub429->fresh()->failure_code);
        $this->assertSame('2026-12-21T10:03:00.000000Z', $pub429->fresh()->next_retry_at->utc()->toISOString());

        // 503 -> uncertain (halt retry to prevent duplicates)
        $pub503 = $this->queuedExternalPublication($owner, 'Post 503');
        app(PublicationWorker::class)->execute($pub503->id);
        $this->assertSame('uncertain', $pub503->fresh()->status);
        $this->assertSame('server_uncertain', $pub503->fresh()->failure_code);

        // ConnectionException / timeout -> uncertain (halt retry)
        $pubTimeout = $this->queuedExternalPublication($owner, 'Post Timeout');
        app(PublicationWorker::class)->execute($pubTimeout->id);
        $this->assertSame('uncertain', $pubTimeout->fresh()->status);
        $this->assertSame('network_uncertain', $pubTimeout->fresh()->failure_code);

        // 302 redirect -> uncertain (refused)
        $pub302 = $this->queuedExternalPublication($owner, 'Post 302');
        app(PublicationWorker::class)->execute($pub302->id);
        $this->assertSame('uncertain', $pub302->fresh()->status);
        $this->assertSame('redirect_refused', $pub302->fresh()->failure_code);
    }

    public function test_claim_expiration_and_late_response_cannot_overwrite_cancelled_or_expired_state(): void
    {
        Date::setTestNow('2026-12-21T10:00:00+00:00');
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], publishEnabled: true);
        $pub = $this->queuedExternalPublication($owner, 'Late response test');

        // Simulate slow HTTP call during which claim expires and dispatcher marks it uncertain.
        Http::fake([
            'https://api.linkedin.com/rest/posts' => function () use ($pub) {
                Date::setTestNow('2026-12-21T10:02:00+00:00');
                app(PublicationDispatcher::class)->dispatchDue();

                return Http::response('', 201, ['x-restli-id' => 'urn:li:share:late-999']);
            },
        ]);

        app(PublicationWorker::class)->execute($pub->id);

        // Late 201 must NOT overwrite the fenced expired/uncertain status!
        $pub->refresh();
        $this->assertSame('uncertain', $pub->status);
        $this->assertSame('claim_expired', $pub->failure_code);
        $this->assertNull($pub->external_post_id);
    }

    public function test_analytics_requires_permission_preserves_nulls_and_labels_fixtures(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], publishEnabled: true, analyticsEnabled: false);
        $pub = $this->queuedExternalPublication($owner, 'Analytics post');

        Http::fake([
            'https://api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:555111']),
        ]);
        app(PublicationWorker::class)->execute($pub->id);
        $this->assertSame('published', $pub->fresh()->status);

        // Sync blocked without analytics_enabled + r_member_postAnalytics.
        $this->actingAs($owner)->post("/publications/{$pub->id}/analytics/sync")
            ->assertSessionHasErrors('analytics');

        // Grant analytics permission and fetch via Fake HTTP; missing metrics remain null, never 0!
        config()->set('linkedin.analytics_enabled', true);
        DB::table('linkedin_connections')->where('user_id', $owner->id)
            ->update(['granted_scopes' => json_encode(['openid', 'profile', 'w_member_social', 'r_member_postAnalytics'])]);

        Http::fake([
            'https://api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=IMPRESSION*' => Http::response(['elements' => [['count' => 420]]], 200),
            'https://api.linkedin.com/rest/memberCreatorPostAnalytics*queryType=REACTION*' => Http::response(['elements' => [['count' => 19]]], 200),
            'https://api.linkedin.com/rest/memberCreatorPostAnalytics*' => Http::response([], 404),
        ]);

        $snapshot = app(PostAnalyticsService::class)->syncPublication($pub->id, $owner->id);
        $this->assertSame('linkedin_api', $snapshot->source);
        $this->assertSame(420, $snapshot->impressions);
        $this->assertSame(19, $snapshot->reactions);
        $this->assertNull($snapshot->members_reached);
        $this->assertNull($snapshot->comments);
        $this->assertNull($snapshot->reshares);

        // Labeled test fixture snapshot stays explicitly marked.
        $fixture = app(PostAnalyticsService::class)->recordLabeledSnapshot($pub->id, $owner->id, ['impressions' => 100], 'test_fixture');
        $this->assertSame('test_fixture', $fixture->source);
        $this->assertNull($fixture->reactions);
        $this->assertDatabaseCount('post_analytics_snapshots', 2);
    }

    public function test_progressive_consent_preserves_identity_then_delivers_once(): void
    {
        Queue::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile'], true, true);
        $this->actingAs($owner);
        $token = ['access_token' => 'fake-token', 'expires_in' => 3600];
        $scope = 'openid profile w_member_social';
        Http::fake([
            'https://www.linkedin.com/oauth/v2/accessToken' => Http::sequence()
                ->push($token)->push($token + ['scope' => $scope])->push($token),
            'https://www.linkedin.com/oauth/v2/introspectToken' => Http::sequence()
                ->push(['active' => true])->push(['active' => true, 'scope' => 'openid,profile,w_member_social']),
            'https://api.linkedin.com/v2/userinfo' => Http::sequence()
                ->push(['sub' => 'founder-sub-42'])->push(['sub' => 'stranger'])->push(['sub' => 'founder-sub-42']),
            'https://api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:789']),
        ]);
        $before = DB::table('linkedin_connections')->value('access_token');
        foreach ([false, false, true] as $success) {
            $url = $this->post('/linkedin/connect', ['purpose' => 'publish'], ['X-Inertia' => 'true'])
                ->assertStatus(409)->headers->get('X-Inertia-Location');
            $this->withCookie(config('session.cookie'), session()->getId());
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            $this->assertSame($scope, $params['scope']);
            $response = $this->get('/linkedin/callback?code=abc&state='.$params['state']);
            if (! $success) {
                $response->assertSessionHasErrors('linkedin');
                $this->assertSame($before, DB::table('linkedin_connections')->value('access_token'));
            } else {
                $response->assertSessionHas('success');
            }
        }
        $pub = $this->queuedExternalPublication($owner, 'أهلاً #API (C++) https://example.org/a_b');
        app(PublicationWorker::class)->execute($pub->id);
        app(PublicationWorker::class)->execute($pub->id);
        Http::assertSentCount(9);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rest/posts') && $r['commentary'] === 'أهلاً \#API \(C++\) https://example.org/a\_b');
        $this->assertSame('urn:li:share:789', $pub->fresh()->external_post_id);
    }

    public function test_private_media_failure_never_downgrades_to_text_and_page_requires_admin(): void
    {
        Queue::fake();
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_organization_social', 'rw_organization_admin'], true);
        config(['linkedin.pages_enabled' => true]);
        $pdf = \Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf', "%PDF-1.4\n%%EOF");
        $this->actingAs($owner)->post('/linkedin/media', ['file' => $pdf])->assertSessionHasNoErrors();
        $id = DB::table('linkedin_media')->value('id');
        $this->get("/linkedin/media/$id")->assertOk();
        $admin = ['elements' => [['organization' => 'urn:li:organization:123', 'role' => 'ADMINISTRATOR', 'state' => 'APPROVED']]];
        Http::fake([
            'https://api.linkedin.com/rest/organizationAcls*' => Http::sequence()->push(['elements' => []])->push($admin)->push($admin)->push($admin),
            'https://api.linkedin.com/rest/documents?action=*' => Http::response(['value' => [
                'document' => 'urn:li:document:doc1', 'uploadUrl' => 'https://www.linkedin.com/dms-uploads/fixture',
            ]]),
            'https://www.linkedin.com/dms-uploads/fixture' => Http::response('', 201),
            'https://api.linkedin.com/rest/documents/*' => Http::sequence()->push(['status' => 'PROCESSING_FAILED'])->push(['status' => 'AVAILABLE']),
            'https://api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:123']),
        ]);
        foreach (['failed', 'failed', 'published'] as $status) {
            $draft = $this->approvedExternalDraft($owner, null, 'صفحة الشركة', [$id], 'linkedin:org:123');
            $this->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertSessionHasNoErrors();
            $pub = Publication::where('draft_id', $draft->id)->firstOrFail();
            app(PublicationWorker::class)->execute($pub->id);
            $this->assertSame($status, $pub->fresh()->status);
        }
        Http::assertSentCount(11);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rest/posts') && $r['author'] === 'urn:li:organization:123'
            && $r['content']['media']['id'] === 'urn:li:document:doc1');
        Http::assertNotSent(fn ($r) => $r->method() === 'PUT' && $r->hasHeader('Authorization'));
    }

    public function test_new_authorization_invalidates_queued_approval_even_with_same_display_name(): void
    {
        Queue::fake();
        Http::fake();
        $owner = $this->owner();
        $this->configureLinkedIn($owner, ['openid', 'profile', 'w_member_social'], true);
        $pub = $this->queuedExternalPublication($owner, 'لا ترسل هذه النسخة لحساب آخر');
        DB::table('linkedin_connections')->where('user_id', $owner->id)->update([
            'identity' => Crypt::encrypt(['sub' => 'different-member', 'name' => 'Founder']),
        ]);
        app(PublicationWorker::class)->execute($pub->id);
        $this->assertSame('approval_mismatch', $pub->fresh()->failure_code);
        Http::assertNothingSent();
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'fixture-password-123',
        ]);
    }

    private function configureLinkedIn(User $owner, array $scopes, bool $publishEnabled = false, bool $analyticsEnabled = false): void
    {
        config()->set('app.url', 'https://agency.example.test');
        config()->set('app.debug', false);
        config()->set('linkedin.enabled', true);
        config()->set('linkedin.publish_enabled', $publishEnabled);
        config()->set('linkedin.analytics_enabled', $analyticsEnabled);
        config()->set('linkedin.api_version', '202611');
        config()->set('linkedin.client_id', 'cid');
        config()->set('linkedin.client_secret', 'csecret');
        config()->set('linkedin.redirect_uri', 'https://agency.example.test/linkedin/callback');

        DB::table('linkedin_connections')->upsert([[
            'user_id' => $owner->id,
            'identity' => Crypt::encrypt(['sub' => 'founder-sub-42', 'name' => 'Founder']),
            'granted_scopes' => json_encode($scopes),
            'access_token' => Crypt::encryptString('fixture-linkedin-secret-token'),
            'expires_at' => now()->addDays(30)->timestamp,
        ]], ['user_id'], ['identity', 'granted_scopes', 'access_token', 'expires_at']);
    }

    private function approvedExternalDraft(User $owner, ?string $scheduledFor = null, string $content = 'Official LinkedIn post body', array $media = [], string $target = 'linkedin:personal'): Draft
    {
        $conversation = $owner->conversations()->create(['title' => 'LinkedIn Post']);
        $run = app(SubmitWork::class)->submit($conversation, 'Write a LinkedIn post');
        app(RunPipeline::class)->execute($run->id);
        $draft = Draft::query()->where('pipeline_run_id', $run->id)->firstOrFail();

        $this->actingAs($owner)->post("/drafts/{$draft->id}/edit", [
            'revision' => $draft->revision,
            'content' => $content,
            'execution_mode' => 'linkedin_api',
            'destination_account_key' => $target,
            'media' => $media,
            'scheduled_for' => $scheduledFor,
            'schedule_timezone' => 'UTC',
        ])->assertRedirect();

        $draft->refresh();
        $this->actingAs($owner)->post("/drafts/{$draft->id}/approve", ['revision' => $draft->revision])->assertRedirect();

        return $draft->fresh();
    }

    private function queuedExternalPublication(User $owner, string $content): Publication
    {
        $draft = $this->approvedExternalDraft($owner, null, $content);
        $this->actingAs($owner)->post("/drafts/{$draft->id}/schedule", ['revision' => $draft->revision])->assertRedirect();

        return Publication::query()->where('draft_id', $draft->id)->firstOrFail();
    }
}
