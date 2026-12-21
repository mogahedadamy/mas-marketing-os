<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creative_briefs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('draft_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('format', 32)->default('single_visual');
            $table->string('headline', 200);
            $table->text('visual_direction');
            $table->json('slides')->nullable();
            $table->string('alt_text', 500);
            $table->text('image_prompt')->nullable();
            $table->string('source', 24)->default('local');
            $table->timestamps();
        });

        Schema::create('community_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 32)->default('linkedin');
            $table->string('brand_slug', 64)->nullable();
            $table->string('author_label', 120);
            $table->text('comment_text');
            $table->string('classification', 32);
            $table->string('priority', 16)->default('normal');
            $table->text('suggested_reply')->nullable();
            $table->string('status', 24)->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('copied_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_items');
        Schema::dropIfExists('creative_briefs');
    }
};
