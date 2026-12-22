<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('linkedin_connections', function (Blueprint $table) {
            $table->string('requested_scopes')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('health_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('linkedin_connections', fn (Blueprint $table) => $table->dropColumn(['requested_scopes', 'verified_at', 'health_reason']));
    }
};
