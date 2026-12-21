<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

final class SingleOwnerMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_upgrade_preserves_existing_owner_identity_and_relationships(): void
    {
        $migration = require database_path('migrations/2026_12_21_000001_enforce_single_installation_owner.php');
        $migration->down();
        try {
            $owner = User::query()->create([
                'name' => 'Existing owner', 'email' => 'existing@example.test', 'password' => 'valid-owner-password',
            ]);
            $conversation = $owner->conversations()->create(['title' => 'Existing conversation']);
            $migration->up();
            $this->assertDatabaseHas('users', ['id' => $owner->id, 'email' => $owner->email, 'owner_slot' => 1]);
            $this->assertDatabaseHas('conversations', ['id' => $conversation->id, 'user_id' => $owner->id]);
            $this->assertDatabaseCount('users', 1);
        } finally {
            if (! Schema::hasColumn('users', 'owner_slot')) {
                $migration->up();
            }
        }
    }

    public function test_upgrade_refuses_ambiguous_legacy_accounts_without_changes(): void
    {
        $migration = require database_path('migrations/2026_12_21_000001_enforce_single_installation_owner.php');
        $migration->down();
        $first = User::query()->create([
            'name' => 'First legacy account', 'email' => 'first@example.test', 'password' => 'valid-owner-password',
        ]);
        $second = User::query()->create([
            'name' => 'Second legacy account', 'email' => 'second@example.test', 'password' => 'valid-owner-password',
        ]);
        try {
            try {
                $migration->up();
                $this->fail('Ambiguous legacy data must stop migration without choosing a canonical owner.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('at most one existing user', $exception->getMessage());
                $this->assertFalse(Schema::hasColumn('users', 'owner_slot'));
                $this->assertDatabaseCount('users', 2);
                $this->assertDatabaseHas('users', ['id' => $first->id, 'email' => $first->email]);
                $this->assertDatabaseHas('users', ['id' => $second->id, 'email' => $second->email]);
            }
        } finally {
            // Remove only this test's synthetic record so DatabaseMigrations
            // can roll back the restored schema as usual.
            DB::table('users')->where('id', $second->id)->delete();
            if (! Schema::hasColumn('users', 'owner_slot')) {
                $migration->up();
            }
        }
    }
}
