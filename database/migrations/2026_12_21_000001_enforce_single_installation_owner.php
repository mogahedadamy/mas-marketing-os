<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Never select an arbitrary owner or discard pre-existing data.
        if (DB::table('users')->count() > 1) {
            throw new RuntimeException('Single-owner migration requires at most one existing user. Stop and inspect the backup.');
        }

        Schema::table('users', function (Blueprint $table): void {
            // Existing account and normal inserts occupy the same canonical
            // slot. The DB index also rejects concurrent provisioning.
            $table->unsignedTinyInteger('owner_slot')->default(1)->unique();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['owner_slot']);
            $table->dropColumn('owner_slot');
        });
    }
};
