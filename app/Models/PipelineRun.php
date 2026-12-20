<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PipelineRun extends Model
{
    protected $fillable = [
        'message_id', 'status', 'error', 'ai_mode', 'ai_provider', 'ai_model',
        'claim_token', 'claim_expires_at',
    ];

    protected function casts(): array
    {
        return ['claim_expires_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function draft(): HasOne
    {
        return $this->hasOne(Draft::class);
    }
}
