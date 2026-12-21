<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CreativeBrief extends Model
{
    protected $fillable = [
        'user_id', 'draft_id', 'format', 'headline', 'visual_direction',
        'slides', 'alt_text', 'image_prompt', 'source',
    ];

    protected function casts(): array
    {
        return ['slides' => 'array'];
    }

    public function draft(): BelongsTo
    {
        return $this->belongsTo(Draft::class);
    }
}
