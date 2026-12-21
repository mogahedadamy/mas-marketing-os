<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostAnalyticsSnapshot extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'publication_id',
        'platform',
        'external_post_id',
        'source',
        'permission_state',
        'impressions',
        'members_reached',
        'reactions',
        'comments',
        'reshares',
        'saves',
        'fetched_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'publication_id' => 'integer',
            'impressions' => 'integer',
            'members_reached' => 'integer',
            'reactions' => 'integer',
            'comments' => 'integer',
            'reshares' => 'integer',
            'saves' => 'integer',
            'fetched_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }
}
