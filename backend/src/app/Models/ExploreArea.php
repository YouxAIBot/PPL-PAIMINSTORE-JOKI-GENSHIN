<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daerah di dalam satu wilayah, misalnya Starfell Valley di Mondstadt.
 */
class ExploreArea extends Model
{
    protected $fillable = [
        'region_id',
        'name',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(ExploreRegion::class, 'region_id');
    }
}
