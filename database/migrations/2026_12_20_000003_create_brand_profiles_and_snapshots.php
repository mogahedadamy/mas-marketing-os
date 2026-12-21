<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            // Eloquent encrypted:array; no raw memory text in SQL bindings.
            $table->text('profile_data');
            $table->boolean('share_with_ai')->default(false);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedInteger('consent_revision')->default(1);
            $table->timestamps();
        });

        Schema::table('pipeline_runs', function (Blueprint $table): void {
            $table->text('brand_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_runs', function (Blueprint $table): void {
            $table->dropColumn('brand_snapshot');
        });

        Schema::dropIfExists('brand_profiles');
    }
};
