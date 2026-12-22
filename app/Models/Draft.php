<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Draft extends Model
{
    protected $fillable = [
        'attachments', 'content', 'caption', 'hashtags', 'poster_path', 'poster_mime', 'poster_dimensions',
        'poster_design_type', 'poster_language', 'poster_source', 'poster_model',
        'revision', 'status', 'destination_platform', 'destination_account_key',
        'destination_account_label', 'execution_mode', 'scheduled_for', 'schedule_timezone',
        'approval_hash', 'approved_revision', 'approved_by', 'approved_at', 'rejected_by', 'rejected_at',
    ];

    protected function casts(): array
    {
        return [
            'attachments' => 'array',
            'hashtags' => 'array',
            'revision' => 'integer',
            'approved_revision' => 'integer',
            'scheduled_for' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PipelineRun::class, 'pipeline_run_id');
    }

    public function publication(): HasOne
    {
        return $this->hasOne(MockPublication::class);
    }

    public function publications(): HasMany
    {
        return $this->hasMany(Publication::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DraftVersion::class)->orderByDesc('revision');
    }

    public function creativeBrief(): HasOne
    {
        return $this->hasOne(CreativeBrief::class);
    }
}
