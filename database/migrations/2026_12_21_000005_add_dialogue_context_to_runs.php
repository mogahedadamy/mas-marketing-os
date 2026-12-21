<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pipeline_runs', function (Blueprint $table): void {
            // NULL preserves legacy content workflows. Dialogue snapshots are encrypted.
            $table->longText('dialogue_context')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pipeline_runs', fn (Blueprint $table) => $table->dropColumn('dialogue_context'));
    }
};
