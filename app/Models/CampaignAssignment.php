<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CampaignAssignment extends Model
{
    protected $fillable = ['message_id', 'position', 'department', 'skill_key', 'skill_version', 'output'];

    protected $hidden = ['output'];

    protected function casts(): array
    {
        return ['output' => 'encrypted:array'];
    }
}
