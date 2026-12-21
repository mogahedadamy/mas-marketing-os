<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyControl extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'external_operations_paused',
        'paused_reason',
        'paused_at',
        'resumed_at',
        'timezone',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'external_operations_paused' => 'boolean',
            'paused_at' => 'datetime',
            'resumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
