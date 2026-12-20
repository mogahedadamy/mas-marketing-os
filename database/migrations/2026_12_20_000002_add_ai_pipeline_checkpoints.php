<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pipeline_runs', function (Blueprint $table): void {
            $table->string('ai_mode', 10)->default('mock');
            $table->string('ai_provider', 30)->nullable();
            $table->string('ai_model', 100)->nullable();
            $table->uuid('claim_token')->nullable();
            $table->timestamp('claim_expires_at')->nullable();
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->json('output')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('output');
        });
        Schema::table('pipeline_runs', function (Blueprint $table): void {
            $table->dropColumn(['ai_mode', 'ai_provider', 'ai_model', 'claim_token', 'claim_expires_at']);
        });
    }
};
