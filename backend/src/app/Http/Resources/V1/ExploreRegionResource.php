<?php

namespace App\Http\Resources\V1;

use App\Services\Order\ExplorePricing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\ExploreRegion
 */
class ExploreRegionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'price_per_area' => (int) $this->price_per_area,
            'price_per_percent' => (int) $this->price_per_percent,
            'max_area_progress' => ExplorePricing::MAX_AREA_PROGRESS,
            'areas' => $this->areas
                ->where('is_active', true)
                ->values()
                ->map(fn ($area): array => ['id' => $area->id, 'name' => $area->name])
                ->all(),
        ];
    }
}
