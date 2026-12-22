<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_provider_connections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('label', 120);
            $table->string('provider_type', 32);
            $table->string('base_url', 255)->nullable();
            $table->text('api_key');
            $table->string('default_model', 100)->nullable();
            $table->json('discovered_models')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('agent_model_routes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role_key', 32);
            $table->foreignId('connection_id')->nullable()->constrained('ai_provider_connections')->nullOnDelete();
            $table->string('model', 100)->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'role_key']);
        });

        Schema::table('drafts', function (Blueprint $table): void {
            $table->text('caption')->nullable()->after('content');
            $table->json('hashtags')->nullable()->after('caption');
            $table->string('poster_path', 255)->nullable()->after('hashtags');
            $table->string('poster_mime', 40)->nullable()->after('poster_path');
            $table->string('poster_dimensions', 24)->nullable()->after('poster_mime');
            $table->string('poster_design_type', 32)->nullable()->after('poster_dimensions');
            $table->string('poster_language', 16)->nullable()->after('poster_design_type');
            $table->string('poster_source', 32)->nullable()->after('poster_language');
            $table->string('poster_model', 100)->nullable()->after('poster_source');
        });
    }

    public function down(): void
    {
        Schema::table('drafts', function (Blueprint $table): void {
            $table->dropColumn([
                'caption', 'hashtags', 'poster_path', 'poster_mime',
                'poster_dimensions', 'poster_design_type', 'poster_language',
                'poster_source', 'poster_model',
            ]);
        });

        Schema::dropIfExists('agent_model_routes');
        Schema::dropIfExists('ai_provider_connections');
    }
};
