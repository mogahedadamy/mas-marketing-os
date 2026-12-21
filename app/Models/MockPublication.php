<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MockPublication extends Model
{
    protected $fillable = [
        'revision', 'approval_hash', 'status', 'result', 'error', 'completed_at',
    ];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'completed_at' => 'datetime'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(Draft::class);
    }
}
