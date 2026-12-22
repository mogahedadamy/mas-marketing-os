<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class AgentModelRoute extends Model
{
    protected $fillable = [
        'user_id', 'role_key', 'connection_id', 'model', 'is_enabled',
    ];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(AiProviderConnection::class, 'connection_id');
    }
}
