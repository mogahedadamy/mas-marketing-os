<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('model', 100)->nullable();
            $table->text('api_key')->nullable();
            $table->unsignedInteger('monthly_request_limit')->default(0);
            $table->unsignedBigInteger('monthly_budget_cents')->default(0);
            $table->unsignedInteger('per_request_cents')->default(0);
            $table->unsignedBigInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::table('pipeline_runs', function (Blueprint $table): void {
            // Old AI work has no fingerprint; it must not be re-routed to a new key.
            $table->string('ai_settings_version', 64)->nullable();
        });
        Schema::create('provider_monthly_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('reserved_cents')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'month']);
        });
        Schema::create('provider_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pipeline_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stage', 30);
            $table->string('month', 7);
            $table->unsignedInteger('reserved_cents');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('http_started_at')->nullable();
            $table->timestamps();
            $table->unique(['pipeline_run_id', 'stage']);
            $table->index(['user_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_attempts');
        Schema::dropIfExists('provider_monthly_usage');
        Schema::table('pipeline_runs', fn (Blueprint $table) => $table->dropColumn('ai_settings_version'));
        Schema::dropIfExists('provider_settings');
    }
};
