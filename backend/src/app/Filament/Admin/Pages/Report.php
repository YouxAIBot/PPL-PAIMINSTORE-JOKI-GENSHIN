<?php

namespace App\Filament\Admin\Pages;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class Report extends Page
{
    protected static ?string $title = 'Laporan Keuangan Mingguan';

    protected static ?string $slug = 'laporan-keuangan';

    protected static ?string $navigationLabel = 'Laporan Keuangan Mingguan';

    public static function routes(Panel $panel): void
    {
        parent::routes($panel);

        Route::get(static::getRoutePath().'/export', fn () => static::xlsxResponse())
            ->name('laporan-keuangan.export');

        Route::get(static::getRoutePath().'/pdf', fn () => view('filament.admin.pages.report-print', [
            'payments' => static::paymentsForThisWeek(),
            'revenue' => static::revenueForThisWeek(),
            'start' => now()->startOfWeek(),
            'end' => now()->endOfWeek(),
        ]))->name('laporan-keuangan.pdf');
    }

    protected static string $view = 'filament.admin.pages.report';

    protected static string $layout = 'filament.admin.layouts.shell';

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public static function paymentsForThisWeek(): Collection
    {
        return Payment::query()
            ->with(['order.user', 'order.package'])
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->latest('paid_at')
            ->get();
    }

    public static function revenueForThisWeek(): float
    {
        return (float) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereBetween('paid_at', [now()->startOfWeek(), now()->endOfWeek()])
            ->sum(DB::raw('amount - refunded_amount'));
    }

    public function payments(): Collection
    {
        return static::paymentsForThisWeek();
    }

    public function revenue(): float
    {
        return static::revenueForThisWeek();
    }

    public static function xlsxResponse(): void
    {
        $rows = static::paymentsForThisWeek();
        $revenue = static::revenueForThisWeek();

        $writer = new Writer();
        $writer->openToBrowser('laporan-paiminstore-'.now()->format('Y-m-d').'.xlsx');
        $writer->addRow(Row::fromValues(['Laporan Keuangan Mingguan Paiminstore']));
        $writer->addRow(Row::fromValues(['Periode', now()->startOfWeek()->translatedFormat('d M Y').' - '.now()->endOfWeek()->translatedFormat('d M Y')]));
        $writer->addRow(Row::fromValues(['Total Transaksi Lunas', $rows->count()]));
        $writer->addRow(Row::fromValues(['Pendapatan Bersih', $revenue]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['No. Order', 'Pengguna', 'Paket', 'Nominal', 'Dibayar']));

        foreach ($rows as $payment) {
            $writer->addRow(Row::fromValues([
                $payment->order?->order_no,
                $payment->order?->user?->name,
                $payment->order?->package?->name,
                (float) $payment->amount,
                $payment->paid_at?->format('Y-m-d H:i'),
            ]));
        }

        $writer->close();
    }
}
