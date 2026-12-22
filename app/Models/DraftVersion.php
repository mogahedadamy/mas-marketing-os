<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DraftVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'draft_id',
        'revision',
        'attachments', 'content',
        'content_hash',
        'destination_platform',
        'destination_account_key',
        'execution_mode',
        'scheduled_for',
        'schedule_timezone',
        'change_note',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'draft_id' => 'integer',
            'revision' => 'integer',
            'scheduled_for' => 'datetime',
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(Draft::class);
    }
}
