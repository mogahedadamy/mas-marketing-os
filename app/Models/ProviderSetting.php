<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ProviderSetting extends Model
{
    protected $fillable = [
        'user_id', 'enabled', 'provider', 'model', 'api_key', 'monthly_request_limit',
        'monthly_budget_cents', 'per_request_cents', 'revision',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean', 'api_key' => 'encrypted',
            'monthly_request_limit' => 'integer', 'monthly_budget_cents' => 'integer',
            'per_request_cents' => 'integer', 'revision' => 'integer',
        ];
    }
}
