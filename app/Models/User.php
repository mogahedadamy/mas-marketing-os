<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    public const OWNER_SLOT = 1;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'owner_slot'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }
}
