<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ConversationNote extends Model
{
    protected $fillable = ['conversation_id', 'note'];

    protected $hidden = ['note'];

    protected function casts(): array
    {
        return ['note' => 'encrypted'];
    }
}
