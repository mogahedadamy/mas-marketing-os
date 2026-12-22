<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linkedin_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('mime', 40);
            $table->unsignedInteger('bytes');
            $table->char('digest', 64);
            $table->unique(['user_id', 'digest']);
        });
        foreach (['drafts', 'draft_versions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->json('attachments')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['drafts', 'draft_versions'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('attachments'));
        }
        Schema::dropIfExists('linkedin_media');
    }
};
