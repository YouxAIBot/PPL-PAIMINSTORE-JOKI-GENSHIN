<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaderboardReset extends Model
{
    protected $fillable = ['admin_id', 'reset_at'];

    protected function casts(): array
    {
        return ['reset_at' => 'datetime'];
    }
}
