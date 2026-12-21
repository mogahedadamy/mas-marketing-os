<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 64);
            $table->string('name', 120);
            $table->string('tagline', 200)->nullable();
            $table->boolean('is_default')->default(false);
            $table->text('profile_data');
            $table->json('editorial_mix')->nullable();
            $table->boolean('share_with_ai')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('consent_revision')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'slug']);
        });

        Schema::create('platform_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained('brands')->nullOnDelete();
            $table->string('platform', 32);
            $table->string('account_key', 120);
            $table->string('label', 120);
            $table->string('handle', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['user_id', 'platform', 'account_key']);
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->foreignId('brand_id')->nullable()->after('user_id')->constrained('brands')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::dropIfExists('platform_accounts');
        Schema::dropIfExists('brands');
    }
};
