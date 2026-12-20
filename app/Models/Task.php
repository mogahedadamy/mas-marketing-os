<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    protected $fillable = ['department', 'skill_key', 'skill_version', 'status', 'summary'];
}
