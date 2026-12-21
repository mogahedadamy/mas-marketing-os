<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('department', 30);
            $table->string('skill_key', 64);
            $table->string('skill_version', 20);
            $table->text('output');
            $table->timestamps();
            $table->unique(['message_id', 'department']);
            $table->unique(['message_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_assignments');
    }
};
