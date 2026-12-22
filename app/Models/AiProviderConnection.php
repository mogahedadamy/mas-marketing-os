<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class AiProviderConnection extends Model
{
    protected $fillable = [
        'user_id', 'label', 'provider_type', 'base_url', 'api_key',
        'default_model', 'discovered_models', 'is_active', 'revision',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'discovered_models' => 'array',
            'is_active' => 'boolean',
            'revision' => 'integer',
        ];
    }

    public function routes(): HasMany
    {
        return $this->hasMany(AgentModelRoute::class, 'connection_id');
    }
}
