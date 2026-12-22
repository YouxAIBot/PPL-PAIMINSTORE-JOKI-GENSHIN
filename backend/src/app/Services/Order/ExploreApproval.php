<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Notifications\OrderStatusNotification;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin menyetujui atau menolak order Joki Explore Map sebelum pengguna membayar.
 */
class ExploreApproval
{
    public function __construct(
        private readonly ExploreChat $chat,
        private readonly ActivityLogger $logger,
    ) {
    }

    public function approve(Order $order, int $total, int $adminId, ?string $note = null): Order
    {
        if ($total < 1000) {
            throw ValidationException::withMessages(['total' => 'Total minimal Rp 1.000']);
        }

        [$order, $message] = DB::transaction(function () use ($order, $total, $adminId, $note): array {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->awaitingAdmin()) {
                throw ValidationException::withMessages(['order' => 'Pesanan tidak sedang menunggu persetujuan']);
            }

            $locked->update([
                'approved_at' => now(),
                'total_amount' => $total,
                'price_snapshot' => $total,
            ]);

            $body = 'Pesanan #'.$locked->order_no.' disetujui. Total Rp '
                .number_format($total, 0, ',', '.').'. Silakan bayar dalam 24 jam.';
            if ($note !== null && trim($note) !== '') {
                $body .= "\nCatatan admin: ".trim($note);
            }
            $message = $this->chat->post($locked, $adminId, $body, 'payment_request');

            $this->logger->record(
                actorId: $adminId,
                action: 'order.explore.approved',
                entityType: 'order',
                entityId: (int) $locked->getKey(),
                meta: ['order_no' => $locked->order_no, 'total' => $total],
                ip: request()?->ip(),
            );

            return [$locked->fresh(), $message];
        });

        $this->chat->broadcast($message);
        $order->user?->notify(new OrderStatusNotification(
            'Pesanan disetujui',
            'Pesanan #'.$order->order_no.' disetujui admin. Silakan lanjut bayar.',
            $order->order_no,
        ));

        return $order;
    }

    public function reject(Order $order, string $reason, int $adminId): Order
    {
        [$order, $message] = DB::transaction(function () use ($order, $reason, $adminId): array {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $locked->awaitingAdmin()) {
                throw ValidationException::withMessages(['order' => 'Pesanan tidak sedang menunggu persetujuan']);
            }

            $locked->update([
                'status' => OrderStatus::Cancelled,
                'cancel_reason' => $reason,
            ]);

            $message = $this->chat->post(
                $locked,
                $adminId,
                'Maaf, pesanan #'.$locked->order_no.' tidak dapat diproses. Alasan: '.$reason,
            );

            $this->logger->record(
                actorId: $adminId,
                action: 'order.explore.rejected',
                entityType: 'order',
                entityId: (int) $locked->getKey(),
                meta: ['order_no' => $locked->order_no],
                ip: request()?->ip(),
            );

            return [$locked->fresh(), $message];
        });

        $this->chat->broadcast($message);
        $order->user?->notify(new OrderStatusNotification(
            'Pesanan ditolak',
            'Pesanan #'.$order->order_no.' ditolak admin. Cek chat untuk alasannya.',
            $order->order_no,
        ));

        return $order;
    }
}
