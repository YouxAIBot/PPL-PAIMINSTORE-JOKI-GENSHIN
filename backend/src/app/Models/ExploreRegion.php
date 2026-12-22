<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Wilayah Joki Explore Map beserta harga per daerah dan per persen.
 */
class ExploreRegion extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'price_per_area',
        'price_per_percent',
        'sort',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_per_area' => 'decimal:2',
            'price_per_percent' => 'decimal:2',
            'sort' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function areas(): HasMany
    {
        return $this->hasMany(ExploreArea::class, 'region_id')->orderBy('sort')->orderBy('id');
    }
}
