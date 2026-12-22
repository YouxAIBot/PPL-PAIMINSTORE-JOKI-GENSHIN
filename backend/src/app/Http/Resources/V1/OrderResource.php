<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $queuePosition = null;
        if ($this->status?->value === 'queued') {
            $queuePosition = $this->newQuery()
                ->where('status', 'queued')
                ->where(function ($query): void {
                    $query->where('queue_priority', '>', $this->queue_priority)
                        ->orWhere(function ($query): void {
                            $query->where('queue_priority', $this->queue_priority)
                                ->where('paid_at', '<', $this->paid_at);
                        });
                })->count() + 1;
        }

        $latestPayment = $this->latestPayment;
        $expiresAt = $this->paymentDeadline();

        return [
            'order_no' => $this->order_no,
            'status' => $this->apiStatus(),
            'total_amount' => (int) $this->total_amount,
            'package' => [
                'id' => $this->package_id,
                'name' => $this->display_name,
            ],
            'explore' => $this->region_id === null ? null : [
                'mode' => $this->explore_mode,
                'items' => $this->whenLoaded('exploreItems', fn () => $this->exploreItems->map(fn ($item): array => [
                    'area' => $item->area_name,
                    'progress' => $item->progress === null ? null : (int) $item->progress,
                    'price' => (int) $item->price,
                ])->all(), []),
            ],
            'queue_position' => $queuePosition,
            'expires_at' => $expiresAt?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'uid' => $this->gameAccount?->uid,
            'server' => $this->gameAccount?->server?->value,
            'review' => $this->whenLoaded('review', fn (): ?array => $this->review ? [
                'rating' => $this->review->rating,
                'comment' => $this->review->comment,
            ] : null, null),
            'payment' => $latestPayment ? [
                'method' => $latestPayment->method->value,
                'status' => $latestPayment->status->value,
            ] : null,
        ];
    }
}
