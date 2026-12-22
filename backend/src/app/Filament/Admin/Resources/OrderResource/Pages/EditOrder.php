<?php

namespace App\Filament\Admin\Resources\OrderResource\Pages;

use App\Filament\Admin\Concerns\HasAdminShellLayout;
use App\Enums\OrderStatus;
use App\Filament\Admin\Resources\OrderResource;
use App\Models\Order;
use App\Notifications\OrderStatusNotification;
use App\Services\Audit\ActivityLogger;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditOrder extends EditRecord
{
    use HasAdminShellLayout;

    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->modalDescription('Data akun game dan rincian pesanan ikut terhapus dan tidak bisa dikembalikan. Isi chat tetap ada.'),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Order $record */
        $oldStatus = $record->status;
        $newStatus = OrderStatus::from($data['status']);

        if ($oldStatus !== $newStatus) {
            if ($newStatus === OrderStatus::InProgress) {
                $data['started_at'] ??= now();
            }

            if ($newStatus === OrderStatus::Completed) {
                $data['completed_at'] ??= now();
                $record->gameAccount?->update(['purge_at' => now()->addDays(7)]);
            }
        }

        $record->update($data);

        if ($oldStatus !== $newStatus) {
            app(ActivityLogger::class)->record(
                actorId: auth()->id(),
                action: 'order.status.changed',
                entityType: 'order',
                entityId: (int) $record->getKey(),
                meta: [
                    'from' => $oldStatus->value,
                    'to' => $newStatus->value,
                ],
                ip: request()->ip(),
            );

            $record->user?->notify(new OrderStatusNotification(
                $this->statusTitle($newStatus),
                'Pesanan #'.$record->order_no.' '.$this->statusBody($newStatus),
                $record->order_no,
            ));
        }

        return $record;
    }

    private function statusTitle(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::InProgress => 'Pesanan mulai dikerjakan',
            OrderStatus::Completed => 'Pesanan selesai',
            OrderStatus::Cancelled => 'Pesanan dibatalkan',
            default => 'Status pesanan diperbarui',
        };
    }

    private function statusBody(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::InProgress => 'sedang dikerjakan oleh booster.',
            OrderStatus::Completed => 'sudah selesai. Terima kasih!',
            OrderStatus::Cancelled => 'dibatalkan.',
            default => 'telah diperbarui.',
        };
    }
}
