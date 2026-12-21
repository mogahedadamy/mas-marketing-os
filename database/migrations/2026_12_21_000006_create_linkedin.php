<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linkedin_connections', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('state_digest', 64)->nullable();
            $table->unsignedBigInteger('state_until')->nullable();
            $table->text('identity')->nullable();
            $table->text('access_token')->nullable();
            $table->unsignedBigInteger('expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linkedin_connections');
    }
};
