<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Deliberately insert an inaccessible row to verify defense-in-depth. This
 * simulates data imported or modified by a privileged database operator;
 * neither application provisioning nor authentication permits this account.
 */
final class NonOwnerFixture
{
    public const PASSWORD = 'non-owner-fixture-password';

    public static function create(string $email, string $name = 'Non-owner fixture'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'owner_slot' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }
}
