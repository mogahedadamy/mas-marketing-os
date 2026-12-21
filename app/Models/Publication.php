<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publication extends Model
{
    protected $fillable = [
        'user_id',
        'draft_id',
        'revision',
        'approval_hash',
        'idempotency_key',
        'platform',
        'destination_account_key',
        'destination_account_label',
        'execution_mode',
        'status',
        'scheduled_for',
        'schedule_timezone',
        'next_retry_at',
        'attempt_count',
        'max_attempts',
        'claim_token',
        'claim_expires_at',
        'external_post_id',
        'external_post_url',
        'http_status',
        'failure_code',
        'error_message',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'draft_id' => 'integer',
            'revision' => 'integer',
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'http_status' => 'integer',
            'scheduled_for' => 'datetime',
            'next_retry_at' => 'datetime',
            'claim_expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(Draft::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function analyticsSnapshots(): HasMany
    {
        return $this->hasMany(PostAnalyticsSnapshot::class);
    }
}
