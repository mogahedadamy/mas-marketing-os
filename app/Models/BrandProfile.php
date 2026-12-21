<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BrandProfile extends Model
{
    protected $fillable = ['profile_data', 'share_with_ai', 'revision', 'consent_revision'];

    protected $hidden = ['profile_data'];

    protected function casts(): array
    {
        return [
            'profile_data' => 'encrypted:array',
            'share_with_ai' => 'boolean',
            'revision' => 'integer',
            'consent_revision' => 'integer',
        ];
    }
}
