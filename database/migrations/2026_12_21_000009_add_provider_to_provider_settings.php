<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_settings', function (Blueprint $table): void {
            $table->string('provider', 32)->default('openai')->after('enabled');
        });
    }

    public function down(): void
    {
        Schema::table('provider_settings', function (Blueprint $table): void {
            $table->dropColumn('provider');
        });
    }
};
