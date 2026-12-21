<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drafts', function (Blueprint $table): void {
            $table->string('destination_platform', 32)->default('linkedin')->after('status');
            $table->string('destination_account_key', 120)->default('mock:linkedin')->after('destination_platform');
            $table->string('destination_account_label', 160)->default('LinkedIn · محاكاة محلية')->after('destination_account_key');
            $table->string('execution_mode', 24)->default('mock')->after('destination_account_label');
            $table->timestamp('scheduled_for')->nullable()->after('execution_mode');
            $table->string('schedule_timezone', 64)->default('UTC')->after('scheduled_for');
        });

        Schema::create('draft_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->text('content');
            $table->string('content_hash', 64);
            $table->string('destination_platform', 32)->default('linkedin');
            $table->string('destination_account_key', 120)->default('mock:linkedin');
            $table->string('execution_mode', 24)->default('mock');
            $table->timestamp('scheduled_for')->nullable();
            $table->string('schedule_timezone', 64)->default('UTC');
            $table->string('change_note', 160)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['draft_id', 'revision']);
        });

        Schema::create('publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('draft_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('approval_hash', 64);
            $table->string('idempotency_key', 64)->unique();
            $table->string('platform', 32)->default('linkedin');
            $table->string('destination_account_key', 120);
            $table->string('destination_account_label', 160);
            $table->string('execution_mode', 24)->index();
            $table->string('status', 32)->index();
            $table->timestamp('scheduled_for')->nullable()->index();
            $table->string('schedule_timezone', 64)->default('UTC');
            $table->timestamp('next_retry_at')->nullable()->index();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->string('claim_token', 64)->nullable();
            $table->timestamp('claim_expires_at')->nullable();
            $table->string('external_post_id', 160)->nullable();
            $table->string('external_post_url', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('failure_code', 48)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('post_analytics_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 32)->default('linkedin');
            $table->string('external_post_id', 160)->index();
            $table->string('source', 32);
            $table->string('permission_state', 32);
            $table->unsignedInteger('impressions')->nullable();
            $table->unsignedInteger('members_reached')->nullable();
            $table->unsignedInteger('reactions')->nullable();
            $table->unsignedInteger('comments')->nullable();
            $table->unsignedInteger('reshares')->nullable();
            $table->unsignedInteger('saves')->nullable();
            $table->timestamp('fetched_at');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_analytics_snapshots');
        Schema::dropIfExists('publications');
        Schema::dropIfExists('draft_versions');
        Schema::table('drafts', function (Blueprint $table): void {
            $table->dropColumn([
                'destination_platform',
                'destination_account_key',
                'destination_account_label',
                'execution_mode',
                'scheduled_for',
                'schedule_timezone',
            ]);
        });
    }
};
