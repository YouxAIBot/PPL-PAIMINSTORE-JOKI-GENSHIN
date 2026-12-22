<?php

namespace App\Filament\Admin\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Support\Facades\DB;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Panel Admin Paiminstore';

    protected static string $view = 'filament.admin.pages.dashboard';

    protected static string $layout = 'filament.admin.layouts.shell';

    public function getWidgets(): array
    {
        return [];
    }

    public function getColumns(): int | string | array
    {
        return 1;
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function stats(): array
    {
        $start = now()->startOfWeek();
        $end = now()->endOfWeek();

        $revenue = (float) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [$start, $end])
            ->sum(DB::raw('amount - refunded_amount'));

        return [
            [
                'label' => 'Total Order Minggu Ini',
                'value' => number_format(Order::query()->whereBetween('created_at', [$start, $end])->count(), 0, ',', '.').' Order',
                'tone' => 'blue',
            ],
            [
                'label' => 'Pendapatan Bersih',
                'value' => 'Rp '.number_format($revenue, 0, ',', '.'),
                'tone' => 'green',
            ],
            [
                'label' => 'Order Sedang Dikerjakan',
                'value' => Order::query()->where('status', OrderStatus::InProgress)->count().' Aktif',
                'tone' => 'amber',
            ],
            [
                'label' => 'Menunggu Verifikasi',
                'value' => Payment::query()
                    ->where('status', PaymentStatus::Pending)
                    ->where('method', PaymentMethod::Manual)
                    ->count().' Transfer',
                'tone' => 'red',
            ],
        ];
    }

    public function queue()
    {
        return Order::query()
            ->with(['user', 'package', 'booster', 'gameAccount', 'payments'])
            ->where(function ($query): void {
                $query->whereIn('status', [OrderStatus::Queued, OrderStatus::InProgress])
                    ->orWhereHas('payments', fn ($payments) => $payments
                        ->where('status', PaymentStatus::Pending)
                        ->where('method', PaymentMethod::Manual))
                    ->orWhere(fn ($waiting) => $waiting
                        ->where('status', OrderStatus::PendingPayment)
                        ->where('requires_approval', true)
                        ->whereNull('approved_at'));
            })
            // Pesanan yang menunggu persetujuan selalu paling atas
            ->orderByRaw('case when requires_approval and approved_at is null and status = ? then 0 else 1 end', [OrderStatus::PendingPayment->value])
            ->orderByDesc('queue_priority')
            ->latest()
            ->limit(6)
            ->get();
    }

    public function rowNumber(int $index): string
    {
        return 'A'.str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
    }
}
