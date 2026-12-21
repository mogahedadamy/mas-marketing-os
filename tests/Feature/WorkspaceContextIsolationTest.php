<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\BrandMemory\BrandMemory;
use App\Modules\Providers\ProviderManagement;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\NonOwnerFixture;
use Tests\TestCase;

final class WorkspaceContextIsolationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_owner_settings_are_private_and_do_not_enable_live_ai_or_leak_credentials(): void
    {
        $this->withoutVite();
        $owner = $this->owner('first');
        $other = NonOwnerFixture::create('second@example.test');
        $fixtureKey = 'fixture-api-key-never-real';
        $this->post('/settings/brand', [])->assertRedirect('/login');
        $this->post('/settings/provider', [])->assertRedirect('/login');
        $this->actingAs($owner);

        $this->post('/settings/brand', [
            'revision' => 0, 'share_with_ai' => false, 'profile' => 'First owner private brand fixture',
            'companies' => 'First company fixture', 'user_id' => $other->id,
        ])->assertRedirect('/')->assertSessionHasNoErrors();

        $provider = [
            'expected_revision' => 0, 'enabled' => true, 'model' => 'fixture-model',
            'monthly_request_limit' => 8, 'monthly_budget_cents' => 80, 'per_request_cents' => 10,
            'key_action' => 'replace', 'api_key' => $fixtureKey, 'user_id' => $other->id,
        ];
        $this->from('/')->post('/settings/provider', $provider)->assertRedirect('/')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('provider_settings', ['user_id' => $owner->id]);
        $this->assertDatabaseMissing('provider_settings', ['user_id' => $other->id]);
        $this->assertNotSame($fixtureKey, DB::table('provider_settings')->where('user_id', $owner->id)->value('api_key'));

        $page = $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard', false)
            ->where('mode', 'mock')
            ->where('brand.profile', 'First owner private brand fixture')
            ->where('brand.share_with_ai', false)
            ->where('providerSettings.has_key', true)
            ->where('providerSettings.server_allows_live', false)
            ->where('providerSettings.monthly_request_limit', 8)
            ->where('providerSettings.usage.attempts', 0)
            ->missing('providerSettings.api_key')
        );
        $page->assertDontSee($fixtureKey);

        $this->from('/')->post('/settings/provider', [
            ...$provider, 'monthly_request_limit' => -1,
        ])->assertRedirect('/')->assertSessionHasErrors('monthly_request_limit');
        $this->assertNull(session()->getOldInput('api_key'));

        $brand = app(BrandMemory::class)->view($other);
        $providerView = app(ProviderManagement::class)->view($other->id);
        $this->assertSame('', $brand['profile']);
        $this->assertSame(0, $brand['revision']);
        $this->assertFalse($providerView['has_key']);
        $this->assertSame(0, $providerView['usage']['attempts']);
        $this->assertArrayNotHasKey('api_key', $providerView);
        $this->actingAs($other)->get('/')->assertRedirect('/login')
            ->assertDontSee('First owner private brand fixture')->assertDontSee($fixtureKey);
        $this->assertGuest();
        $this->assertDatabaseCount('provider_attempts', 0);
        Http::assertNothingSent();
    }

    private function owner(string $name): User
    {
        return User::query()->create([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'fixture-owner-password',
        ]);
    }
}
