<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ProviderMonthlyUsage extends Model
{
    protected $table = 'provider_monthly_usage';

    protected $fillable = ['user_id', 'month', 'attempts', 'reserved_cents'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'reserved_cents' => 'integer'];
    }
}
