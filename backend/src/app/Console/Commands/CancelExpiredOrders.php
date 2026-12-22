<?php

namespace App\Console\Commands;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Notifications\OrderStatusNotification;
use App\Services\Audit\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CancelExpiredOrders extends Command
{
    protected $signature = 'orders:cancel-expired';

    protected $description = 'Batalkan order yang belum dibayar lebih dari 24 jam';

    public function handle(ActivityLogger $activityLogger): int
    {
        $cutoff = now()->subHours(24);
        $cancelled = 0;

        Order::query()
            ->where('status', OrderStatus::PendingPayment)
            ->whereNull('paid_at')
            ->where(function ($query) use ($cutoff): void {
                $query->where(function ($query) use ($cutoff): void {
                    $query->where('requires_approval', false)->where('created_at', '<=', $cutoff);
                })->orWhere(function ($query) use ($cutoff): void {
                    $query->where('requires_approval', true)->where('approved_at', '<=', $cutoff);
                });
            })
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($activityLogger, &$cancelled): void {
                foreach ($orders as $order) {
                    $notifyUser = DB::transaction(function () use ($order, $activityLogger): bool {
                        $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

                        if (! $locked || $locked->status !== OrderStatus::PendingPayment || $locked->paid_at !== null) {
                            return false;
                        }

                        if ($locked->awaitingAdmin()) {
                            return false;
                        }

                        $deadline = $locked->paymentDeadline();
                        if ($deadline === null || $deadline->isFuture()) {
                            return false;
                        }

                        $locked->update([
                            'status' => OrderStatus::Cancelled,
                            'cancel_reason' => 'Pembayaran tidak diselesaikan dalam 24 jam',
                        ]);

                        $locked->payments()
                            ->where('status', PaymentStatus::Pending)
                            ->update(['status' => PaymentStatus::Failed]);

                        $activityLogger->record(
                            actorId: null,
                            action: 'order.cancelled.expired',
                            entityType: 'order',
                            entityId: (int) $locked->getKey(),
                            meta: ['order_no' => $locked->order_no],
                            ip: null,
                        );

                        return true;
                    });

                    if (! $notifyUser) {
                        continue;
                    }

                    $cancelled++;
                    $order->user?->notify(new OrderStatusNotification(
                        'Pesanan dibatalkan',
                        'Pesanan #'.$order->order_no.' dibatalkan karena pembayaran tidak diselesaikan dalam 24 jam.',
                        $order->order_no,
                    ));
                }
            });

        $this->info("Order dibatalkan: {$cancelled}");

        return self::SUCCESS;
    }
}
