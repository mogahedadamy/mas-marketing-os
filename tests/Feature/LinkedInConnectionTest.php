<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\LinkedIn\LinkedInConnection;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LinkedInConnectionTest extends TestCase
{
    use DatabaseMigrations;

    private const TOKEN = 'https://www.linkedin.com/oauth/v2/accessToken';
    private const INFO = 'https://api.linkedin.com/v2/userinfo';
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://mas.example.test',
            'linkedin.enabled' => true, 'linkedin.client_id' => 'fixture-id',
            'linkedin.client_secret' => 'fixture-secret',
            'linkedin.redirect_uri' => 'https://mas.example.test/linkedin/callback',
        ]);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'li@example.test', 'password' => 'fixture-password']);
    }

    public function test_guest_and_disabled_provider_never_connect_or_store_the_callback_query(): void
    {
        Http::fake();
        $this->post('/linkedin/connect')->assertRedirect('/login');
        $this->post('/linkedin/disconnect')->assertRedirect('/login');
        $this->get('/linkedin/callback?code=guest-fixture')->assertRedirect('/login')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString('guest-fixture', serialize(session()->all()));
        config(['linkedin.enabled' => false]);
        $this->actingAs($this->owner)->post('/linkedin/connect')->assertSessionHasErrors('linkedin');
        config(['linkedin.enabled' => true, 'linkedin.redirect_uri' => 'https://evil.example.test/linkedin/callback']);
        $this->post('/linkedin/connect')->assertSessionHasErrors('linkedin');
        $this->assertDatabaseCount('linkedin_connections', 0);
        Http::assertNothingSent();
    }

    public function test_identity_exchange_encryption_expiry_disconnection_and_replay(): void
    {
        Http::fake([
            self::TOKEN => Http::response(['access_token' => 'fixture-access', 'expires_in' => 3600]),
            self::INFO => Http::response(['sub' => 'fixture-sub', 'name' => 'Test Member', 'email' => 'hidden@example.test']),
        ]);
        $state = $this->start();
        $this->get('/linkedin/callback?state='.$state.'&code=fixture-code')->assertSessionHas('success');
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => $r->url() === self::TOKEN && $r->method() === 'POST'
            && $r['code'] === 'fixture-code' && $r['client_secret'] === 'fixture-secret'
            && $r['redirect_uri'] === config('linkedin.redirect_uri'));
        Http::assertSent(fn ($r) => $r->url() === self::INFO && $r->hasHeader('Authorization', 'Bearer fixture-access'));
        $record = DB::table('linkedin_connections')->first();
        $this->assertSame('fixture-access', Crypt::decryptString($record->access_token));
        $view = app(LinkedInConnection::class)->view($this->owner->id);
        $this->assertTrue($view['connected']);
        $this->assertSame('Test Member', $view['name']);
        foreach (['fixture-access', 'fixture-code', 'fixture-secret', 'fixture-sub', 'hidden@example.test', $state] as $value) {
            $this->assertStringNotContainsString($value, serialize([$record, $view, session()->all()]));
        }
        $this->get('/linkedin/callback?state='.$state.'&code=fixture-code')->assertSessionHasErrors('linkedin');
        Http::assertSentCount(2);
        $this->travel(61)->minutes();
        $this->assertTrue(app(LinkedInConnection::class)->view($this->owner->id)['expired']);
        $this->post('/linkedin/disconnect')->assertSessionHas('success');
        $this->assertDatabaseCount('linkedin_connections', 0);
    }

    public function test_state_is_session_bound_expires_and_denial_consumes_it(): void
    {
        Http::fake();
        $state = $this->start();
        $service = app(LinkedInConnection::class);
        $this->assertFalse($service->finish($this->owner->id, 'different-session', ['state' => $state, 'code' => 'test-code']));
        $this->get('/linkedin/callback?state='.$state.'&error=access_denied')->assertSessionHasErrors('linkedin');
        $this->get('/linkedin/callback?state='.$state.'&code=fixture-code')->assertSessionHasErrors('linkedin');
        $state = $this->start();
        $this->travel(11)->minutes();
        $this->get('/linkedin/callback?state='.$state.'&code=fixture-code')->assertSessionHasErrors('linkedin');
        Http::assertNothingSent();
    }

    public function test_redirect_is_refused_and_late_response_cannot_restore_disconnected_account(): void
    {
        $service = app(LinkedInConnection::class);
        Http::fake([
            self::TOKEN => Http::sequence()
                ->push(['access_token' => 'fixture-access', 'expires_in' => 3600], 307, ['Location' => 'https://other.example.test'])
                ->push(['access_token' => 'fixture-access', 'expires_in' => 3600]),
            self::INFO => function () use ($service) {
                $service->disconnect($this->owner->id);

                return Http::response(['sub' => 'fixture-sub', 'name' => 'Test Member']);
            },
        ]);
        $this->get('/linkedin/callback?state='.$this->start().'&code=fixture-code')->assertSessionHasErrors('linkedin');
        Http::assertSentCount(1);
        $this->get('/linkedin/callback?state='.$this->start().'&code=fixture-code')->assertSessionHasErrors('linkedin');
        Http::assertSentCount(3);
        $this->assertDatabaseCount('linkedin_connections', 0);
    }

    private function start(): string
    {
        $response = $this->actingAs($this->owner)->post('/linkedin/connect', [], ['X-Inertia' => 'true'])
            ->assertStatus(409);
        $this->withCookie(config('session.cookie'), session()->getId());
        $url = $response->headers->get('X-Inertia-Location');
        $this->assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization?', $url);
        $this->assertStringNotContainsString('fixture-secret', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $parameters);
        $this->assertSame('openid profile', $parameters['scope']);
        $this->assertSame(64, strlen($parameters['state']));

        return $parameters['state'];
    }
}
