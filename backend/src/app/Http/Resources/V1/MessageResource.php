<?php

namespace App\Http\Resources\V1;

use App\Services\Storage\PublicUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Message
 */
class MessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'sender' => $this->sender_id === $this->conversation->user_id ? 'user' : 'admin',
            'type' => $this->type ?? 'text',
            'order_no' => $this->order?->order_no,
            'order' => $this->order ? [
                'order_no' => $this->order->order_no,
                'status' => $this->order->apiStatus(),
                'total_amount' => (int) $this->order->total_amount,
            ] : null,
            'attachment_url' => PublicUrl::for($this->attachment_url, $request),
            'created_at' => $this->created_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
        ];
    }
}
