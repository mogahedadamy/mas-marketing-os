<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Brand extends Model
{
    protected $fillable = [
        'user_id', 'slug', 'name', 'tagline', 'is_default',
        'profile_data', 'editorial_mix', 'share_with_ai', 'revision', 'consent_revision',
    ];

    protected $hidden = ['profile_data'];

    protected function casts(): array
    {
        return [
            'profile_data' => 'encrypted:array',
            'editorial_mix' => 'array',
            'is_default' => 'boolean',
            'share_with_ai' => 'boolean',
            'revision' => 'integer',
            'consent_revision' => 'integer',
        ];
    }

    public function platformAccounts(): HasMany
    {
        return $this->hasMany(PlatformAccount::class);
    }
}
