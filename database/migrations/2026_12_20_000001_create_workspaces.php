<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->timestamps();
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->text('content');
            $table->timestamps();
        });

        Schema::create('pipeline_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20)->index();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pipeline_run_id')->constrained()->cascadeOnDelete();
            $table->string('department', 30);
            $table->string('skill_key', 64);
            $table->string('skill_version', 20);
            $table->string('status', 20);
            $table->string('summary', 255);
            $table->timestamps();
            $table->unique(['pipeline_run_id', 'department']);
        });

        Schema::create('drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pipeline_run_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('content');
            $table->unsignedInteger('revision')->default(1);
            $table->string('status', 30)->default('pending');
            $table->string('approval_hash', 64)->nullable();
            $table->unsignedInteger('approved_revision')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mock_publications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('draft_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('approval_hash', 64);
            $table->string('status', 20)->index();
            $table->string('result', 120)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mock_publications');
        Schema::dropIfExists('drafts');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('pipeline_runs');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
