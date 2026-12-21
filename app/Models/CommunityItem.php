<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CommunityItem extends Model
{
    protected $fillable = [
        'user_id', 'platform', 'brand_slug', 'author_label', 'comment_text',
        'classification', 'priority', 'suggested_reply', 'status',
        'approved_at', 'copied_at',
    ];

    protected $hidden = ['comment_text', 'suggested_reply'];

    protected function casts(): array
    {
        return [
            'comment_text' => 'encrypted',
            'suggested_reply' => 'encrypted',
            'approved_at' => 'datetime',
            'copied_at' => 'datetime',
        ];
    }
}
