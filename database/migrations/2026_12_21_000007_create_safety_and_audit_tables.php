<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_controls', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('external_operations_paused')->default(false);
            $table->string('paused_reason', 240)->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('resumed_at')->nullable();
            $table->string('timezone', 64)->default('UTC');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event', 64)->index();
            $table->string('subject_type', 40)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('outcome', 32)->index();
            $table->string('summary', 255);
            $table->json('context')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::table('linkedin_connections', function (Blueprint $table): void {
            $table->text('granted_scopes')->nullable()->after('identity');
        });
    }

    public function down(): void
    {
        Schema::table('linkedin_connections', function (Blueprint $table): void {
            $table->dropColumn('granted_scopes');
        });
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('safety_controls');
    }
};
