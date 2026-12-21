<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Task extends Model
{
    protected $fillable = ['department', 'skill_key', 'skill_version', 'status', 'summary', 'output'];

    protected function casts(): array
    {
        return ['output' => 'array'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PipelineRun::class, 'pipeline_run_id');
    }
}
