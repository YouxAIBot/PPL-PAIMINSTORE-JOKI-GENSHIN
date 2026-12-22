<?php

namespace App\Services\Order;

use App\Events\ChatMessageSent;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Order;

/**
 * Pesan chat otomatis untuk alur Joki Explore Map.
 */
class ExploreChat
{
    public function post(Order $order, int $senderId, string $body, string $type = 'text'): Message
    {
        $conversation = Conversation::query()->firstOrCreate(['user_id' => $order->user_id]);
        $conversation = Conversation::query()->whereKey($conversation->id)->lockForUpdate()->firstOrFail();

        $message = $conversation->messages()->create([
            'sender_id' => $senderId,
            'order_id' => $order->id,
            'body' => $body,
            'type' => $type,
        ]);

        $fromUser = $senderId === (int) $order->user_id;
        $conversation->increment($fromUser ? 'admin_unread' : 'user_unread');
        $conversation->update(['last_message_at' => $message->created_at]);

        return $message->load(['conversation', 'order']);
    }

    public function broadcast(Message $message): void
    {
        try {
            broadcast(new ChatMessageSent($message));
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Ringkasan pesanan yang dikirim otomatis atas nama pengguna.
     *
     * @param  list<array{area_name: string, progress: int|null, price: int}>  $items
     */
    public function summary(Order $order, string $mode, array $items): string
    {
        $lines = ['Halo admin, saya pesan '.$order->service_name.' #'.$order->order_no.'.'];
        foreach ($items as $item) {
            $lines[] = $mode === 'area'
                ? "- {$item['area_name']}"
                : "- {$item['area_name']}: progres sekarang {$item['progress']}%, sisa ".(100 - (int) $item['progress']).'% dijoki sampai 100%';
        }
        $lines[] = 'Perkiraan total: Rp '.number_format((int) $order->total_amount, 0, ',', '.');

        return implode("\n", $lines);
    }
}
