<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class OwnerAccessTest extends TestCase
{
    use DatabaseMigrations;

    public function test_workspace_requires_authentication_and_no_public_registration_exists(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->post('/conversations', ['title' => 'Private'])->assertRedirect('/login');
        $this->post('/drafts/1/mock-publish')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
    }

    public function test_owner_can_sign_in_and_sign_out_but_credentials_are_required(): void
    {
        $owner = User::query()->create([
            'name' => 'Owner',
            'email' => 'owner@example.test',
            'password' => 'valid-owner-password',
        ]);
        $this->assertTrue(Hash::check('valid-owner-password', $owner->password));

        $this->from('/login')->post('/login', [
            'email' => $owner->email,
            'password' => 'wrong',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'valid-owner-password',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($owner);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_private_workspace_history_is_encrypted_and_cleared_on_logout(): void
    {
        $owner = User::query()->create([
            'name' => 'History owner',
            'email' => 'history@example.test',
            'password' => 'valid-owner-password',
        ]);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'valid-owner-password',
        ])->assertRedirect('/');

        $manifest = public_path('build/manifest.json');
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => is_file($manifest) ? hash_file('xxh128', $manifest) : ''];
        $page = $this->get('/', $headers);
        $page->assertOk()->assertJsonPath('encryptHistory', true)->assertJsonPath('clearHistory', true);
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control', ''));

        $this->post('/logout')->assertRedirect('/login');
        $login = $this->get('/login', $headers);
        $login->assertOk()->assertJsonPath('clearHistory', true)->assertJsonPath('props.auth.user', null);
        $this->assertStringContainsString('no-store', $login->headers->get('Cache-Control', ''));
        $this->get('/')->assertRedirect('/login');
    }

    public function test_owner_provisioning_requires_an_interactively_entered_matching_password(): void
    {
        $this->artisan('mas:owner-create', ['email' => 'owner@example.test'])
            ->expectsQuestion('Password (12–72 bytes)', 'valid-owner-password')
            ->expectsQuestion('Confirm password', 'mismatched-password')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);

        $this->artisan('mas:owner-create', ['email' => 'owner@example.test'])
            ->expectsQuestion('Password (12–72 bytes)', 'valid-owner-password')
            ->expectsQuestion('Confirm password', 'valid-owner-password')
            ->assertExitCode(0);

        $owner = User::query()->firstOrFail();
        $this->assertTrue(Hash::check('valid-owner-password', $owner->password));

        $this->artisan('mas:owner-create', ['email' => 'owner@example.test'])
            ->assertExitCode(1);
        $this->assertDatabaseCount('users', 1);
    }
}
