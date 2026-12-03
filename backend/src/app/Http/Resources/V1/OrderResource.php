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
        $expiresAt = $this->status?->value === 'pending_payment'
            ? $this->created_at?->copy()->addHours(24)
            : null;

        return [
            'order_no' => $this->order_no,
            'status' => $this->status?->value,
            'total_amount' => (int) $this->total_amount,
            'package' => $this->package ? [
                'id' => $this->package->id,
                'name' => $this->package->name,
            ] : null,
            'queue_position' => $queuePosition,
            'expires_at' => $expiresAt?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'uid' => $this->gameAccount?->uid,
            'server' => $this->gameAccount?->server?->value,
            'payment' => $latestPayment ? [
                'method' => $latestPayment->method->value,
                'status' => $latestPayment->status->value,
            ] : null,
        ];
    }
}
