<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            // All historical messages belong to the content pipeline; the
            // new local router writes its resolved intent and source explicitly.
            $table->string('intent', 20)->default('content');
            $table->string('source', 20)->default('pipeline');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropColumn(['intent', 'source']);
        });
    }
};
