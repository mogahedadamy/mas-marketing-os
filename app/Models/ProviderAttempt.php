<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ProviderAttempt extends Model
{
    protected $fillable = ['user_id', 'pipeline_run_id', 'stage', 'month', 'reserved_cents', 'dispatched_at', 'http_started_at'];

    protected function casts(): array
    {
        return ['reserved_cents' => 'integer', 'dispatched_at' => 'datetime', 'http_started_at' => 'datetime'];
    }
}
